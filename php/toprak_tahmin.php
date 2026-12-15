<?php
// Toprak formunu doldurmak için tahmini değerler (GET: parsel_id). Kaydetmez, JSON döner.
// pH: SoilGrids (0–30 cm). Nem: Open-Meteo son 30 günün 0–7 cm toprak nemi ortalaması.
declare(strict_types=1);
require_once __DIR__ . '/toprak_ortak.php';

$k = rol_gerekli('Çiftçi');
header('Content-Type: application/json; charset=utf-8');

$pid = filter_var($_GET['parsel_id'] ?? null, FILTER_VALIDATE_INT);
$st = db()->prepare('SELECT * FROM PARSEL WHERE parsel_id = :p AND kullanici_id = :k');
$st->execute([':p' => is_int($pid) ? $pid : 0, ':k' => $k['id']]);
$parsel = $st->fetch();
$m = $parsel ? parsel_merkezi((string) $parsel['sinir_geojson']) : null;
if (!$m) { echo json_encode(['hata' => 'Parsel konumu bulunamadı.']); exit; }

$al = function (string $url, int $deneme): ?array {
    for ($i = 0; $i < $deneme; $i++) {
        $ham = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 5]]));
        if ($ham !== false && ($j = json_decode($ham, true))) return $j;
    }
    return null;
};
$cikti = ['ph' => null, 'nem' => null, 'notlar' => []];

// pH ve bünye (SoilGrids)
$once = soilgrids_onbellek((int) $parsel['parsel_id']);
$r = soilgrids_toprak($parsel, 1, 5);
$cikti['ph'] = $r['ph'];
$cikti['yeni'] = $r['kaynak'] === 'canli' && $r['kil'] !== null && ($once === null || $once['kil'] === null);
if ($r['kaynak'] === 'onbellek') $cikti['notlar'][] = 'pH: SoilGrids şu an yanıt vermiyor; bu parselin ' . date('d.m.Y', strtotime((string) $r['zaman'])) . ' tarihli son SoilGrids değeri kullanıldı.';
elseif ($cikti['ph'] === null) $cikti['notlar'][] = 'pH: SoilGrids şu an yanıt vermiyor, elle girin.';

// Nem
$pid = (int) $parsel['parsel_id'];
$st = db()->prepare("SELECT ham_json FROM ONBELLEK WHERE kaynak_id = ? AND parsel_id = ? AND anahtar = 'toprak-nem'");
$st->execute([hava_kaynak_id(), $pid]);
$onceki = json_decode((string) $st->fetchColumn(), true);
if ($onceki && $onceki['gun'] === date('Y-m-d')) $j = null;
elseif (servis_kapali('nem')) $j = null;
else {
    $j = $al('https://archive-api.open-meteo.com/v1/archive?latitude=' . round($m[0], 4) . '&longitude=' . round($m[1], 4)
           . '&start_date=' . date('Y-m-d', strtotime('-35 days')) . '&end_date=' . date('Y-m-d', strtotime('-5 days'))
           . '&hourly=soil_moisture_0_to_7cm', 1);
    servis_durumu('nem', $j !== null);
}
$v = array_filter($j['hourly']['soil_moisture_0_to_7cm'] ?? [], fn($x) => $x !== null);
if ($v) {
    $cikti['nem'] = (int) round(array_sum($v) / count($v) * 100);
    db()->prepare("INSERT OR REPLACE INTO ONBELLEK (kaynak_id, parsel_id, anahtar, ham_json, cekilme_zamani) VALUES (?, ?, 'toprak-nem', ?, ?)")
        ->execute([hava_kaynak_id(), $pid, json_encode(['gun' => date('Y-m-d'), 'nem' => $cikti['nem']]), date('Y-m-d H:i:s')]);
} elseif ($onceki) $cikti['nem'] = $onceki['nem'];
else $cikti['notlar'][] = 'Nem: Open-Meteo şu an yanıt vermiyor, elle girin.';

$cikti['notlar'][] = 'Tuz ve fosfor uydudan tahmin edilemez; tahlil sonucuna göre seçin.';
echo json_encode($cikti, JSON_UNESCAPED_UNICODE);
