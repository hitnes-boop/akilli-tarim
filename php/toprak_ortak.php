<?php
// SoilGrids toprak analizi (pH, kil, kum, silt, organik karbon); servis yanıt vermezse parselin son başarılı değeri kullanılır.
declare(strict_types=1);
require_once __DIR__ . '/hava.php';     // parsel_merkezi()

const TOPRAK_ANAHTAR = 'soilgrids-ph';   // eski ad korunur; JSON artık ph, kil, kum, silt, soc içerir

// SoilGrids yanıtından 0–30 cm kalınlık ağırlıklı ortalamalar: ['ph','kil','kum','silt' (%), 'soc' (g/kg)]
function soilgrids_ayristir(array $j): array
{
    $cik = ['ph' => null, 'kil' => null, 'kum' => null, 'silt' => null, 'soc' => null];
    $ad = ['phh2o' => 'ph', 'clay' => 'kil', 'sand' => 'kum', 'silt' => 'silt', 'soc' => 'soc'];
    foreach ($j['properties']['layers'] ?? [] as $kat) {
        $anahtar = $ad[$kat['name'] ?? ''] ?? null;
        if (!$anahtar) continue;
        $t = 0.0; $c = 0;
        foreach ($kat['depths'] ?? [] as $d) {
            if (($d['values']['mean'] ?? null) === null) continue;
            $kal = $d['range']['bottom_depth'] - $d['range']['top_depth'];
            $t += $d['values']['mean'] * $kal; $c += $kal;
        }
        // SoilGrids değerleri d_factor ile çarpılmış verilir (pH ×10, kil/kum/silt g/kg ×10, soc dg/kg ×10)
        if ($c > 0) $cik[$anahtar] = round($t / $c / ($kat['unit_measure']['d_factor'] ?? 10), 1);
    }
    return $cik;
}

// Döner: ph, kil, kum, silt, soc ve 'kaynak' => 'canli'|'onbellek'|'yok'|'bos', 'zaman'
function soilgrids_toprak(array $parsel, int $deneme = 2, int $zamanasimi = 10): array
{
    $kid = (int) db()->query("SELECT kaynak_id FROM KAYNAK WHERE tur = 'Toprak' ORDER BY kaynak_id LIMIT 1")->fetchColumn();
    $bos = ['ph' => null, 'kil' => null, 'kum' => null, 'silt' => null, 'soc' => null, 'zaman' => null];
    $m = parsel_merkezi((string) $parsel['sinir_geojson']);
    $ham = false;
    if (servis_kapali('toprak')) $m = null;
    if ($m) {
        $url = 'https://rest.isric.org/soilgrids/v2.0/properties/query?lat=' . round($m[0], 4) . '&lon=' . round($m[1], 4)
             . '&property=phh2o&property=clay&property=sand&property=silt&property=soc&depth=0-5cm&depth=5-15cm&depth=15-30cm&value=mean';
        for ($i = 0; $i < $deneme && $ham === false; $i++) {
            if ($i > 0) sleep(1);
            $ham = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => $zamanasimi]]));
        }
    }
    $j = $ham !== false ? json_decode($ham, true) : null;
    if (is_array($j) && isset($j['properties']['layers'])) {
        servis_durumu('toprak', true);
        $s = soilgrids_ayristir($j);
        db()->prepare("UPDATE KAYNAK SET durum = 'Çalışıyor', son_basari = ? WHERE kaynak_id = ?")->execute([date('Y-m-d'), $kid]);
        if ($s['ph'] === null && $s['kil'] === null) return ['kaynak' => 'bos'] + $bos;   // ör. yerleşim alanı
        db()->prepare('INSERT OR REPLACE INTO ONBELLEK (kaynak_id, parsel_id, anahtar, ham_json, cekilme_zamani) VALUES (?, ?, ?, ?, ?)')
            ->execute([$kid, $parsel['parsel_id'], TOPRAK_ANAHTAR, json_encode($s), date('Y-m-d H:i:s')]);
        return ['kaynak' => 'canli', 'zaman' => date('Y-m-d H:i:s')] + $s;
    }
    db()->prepare("UPDATE KAYNAK SET durum = 'Erişilemiyor' WHERE kaynak_id = ?")->execute([$kid]);
    if ($m) servis_durumu('toprak', false);
    $o = soilgrids_onbellek((int) $parsel['parsel_id']);
    return $o ? ['kaynak' => 'onbellek'] + $o : ['kaynak' => 'yok'] + $bos;
}

// Yalnızca önbellekteki son başarılı sonuç (ağ çağrısı yapmaz)
function soilgrids_onbellek(int $pid): ?array
{
    $kid = (int) db()->query("SELECT kaynak_id FROM KAYNAK WHERE tur = 'Toprak' ORDER BY kaynak_id LIMIT 1")->fetchColumn();
    $st = db()->prepare('SELECT ham_json, cekilme_zamani FROM ONBELLEK WHERE kaynak_id = ? AND parsel_id = ? AND anahtar = ?');
    $st->execute([$kid, $pid, TOPRAK_ANAHTAR]);
    $r = $st->fetch();
    if (!$r) return null;
    $j = json_decode((string) $r['ham_json'], true);
    if (!is_array($j)) return null;
    return ['ph' => $j['ph'] ?? null, 'kil' => $j['kil'] ?? null, 'kum' => $j['kum'] ?? null, 'silt' => $j['silt'] ?? null,
            'soc' => $j['soc'] ?? null, 'zaman' => $r['cekilme_zamani']];
}

// Eski kullanım: yalnızca pH
function soilgrids_ph(array $parsel, int $deneme = 2, int $zamanasimi = 10): array
{
    $s = soilgrids_toprak($parsel, $deneme, $zamanasimi);
    return ['ph' => $s['ph'], 'kaynak' => $s['kaynak'] === 'onbellek' && $s['ph'] === null ? 'yok' : $s['kaynak'], 'zaman' => $s['zaman']];
}

// USDA bünye sınıfı (kil, kum, silt: %)
function toprak_bunye(?float $kil, ?float $kum, ?float $silt): ?string
{
    if ($kil === null || $kum === null || $silt === null) return null;
    if ($kil >= 40 && $silt >= 40) return 'Siltli kil';
    if ($kil >= 40 && $kum >= 45) return 'Kumlu kil';
    if ($kil >= 40) return 'Kil';
    if ($kil >= 35 && $kum >= 45) return 'Kumlu kil';
    if ($kil >= 27 && $kum <= 20) return 'Siltli killi tın';
    if ($kil >= 27) return $kum > 45 ? 'Kumlu killi tın' : 'Killi tın';
    if ($silt >= 80 && $kil < 12) return 'Silt';
    if ($silt >= 50 && ($kil >= 12 || $silt < 80)) return 'Siltli tın';
    if ($kil >= 7 && $kil < 20 && $kum > 52) return 'Kumlu tın';
    if ($silt < 50 && $kil < 7 && $silt < 50 && $kum > 52) return $kum >= 85 ? 'Kum' : 'Tınlı kum';
    return 'Tın';
}
