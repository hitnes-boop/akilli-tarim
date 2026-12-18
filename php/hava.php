<?php
// Hava tahmini (Open-Meteo) ve önbellek; don uyarısı
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';

const HAVA_ANAHTAR = 'tahmin-7gun';

function hava_kaynak_id(): int
{
    return kaynak_id('Hava');
}

// Önbellekteki son tahmin: ['gunler' => [...], 'zaman' => '...'] ya da null
function hava_oku(int $parsel_id): ?array
{
    $st = db()->prepare('SELECT ham_json, cekilme_zamani FROM ONBELLEK WHERE kaynak_id = :k AND parsel_id = :p AND anahtar = :a');
    $st->execute([':k' => hava_kaynak_id(), ':p' => $parsel_id, ':a' => HAVA_ANAHTAR]);
    $r = $st->fetch();
    $j = $r ? json_decode($r['ham_json'], true) : null;
    return isset($j['gunler']) && is_array($j['gunler']) ? ['gunler' => $j['gunler'], 'anlik' => $j['anlik'] ?? null, 'zaman' => $r['cekilme_zamani']] : null;
}

// Parsel sınırının köşe ortalaması [enlem, boylam]
function parsel_merkezi(string $geojson): ?array
{
    $g = json_decode($geojson, true);
    if (($g['type'] ?? '') === 'Feature') $g = $g['geometry'] ?? null;
    $h = $g['coordinates'][0] ?? null;
    if (!is_array($h) || !$h) return null;
    return [array_sum(array_column($h, 1)) / count($h), array_sum(array_column($h, 0)) / count($h)];
}

// Open-Meteo'dan çekip önbelleğe yazar. Başarısızsa eski veri kalır.
function hava_guncelle(array $parsel): bool
{
    $m = parsel_merkezi((string) $parsel['sinir_geojson']);
    $kid = hava_kaynak_id();
    $durum = db()->prepare('UPDATE KAYNAK SET durum = :d, son_basari = COALESCE(:s, son_basari) WHERE kaynak_id = :k');
    if (!$m) return false;
    $url = 'https://api.open-meteo.com/v1/forecast?' . http_build_query([
        'latitude' => round($m[0], 4), 'longitude' => round($m[1], 4),
        'daily' => 'temperature_2m_min,temperature_2m_max,precipitation_sum,et0_fao_evapotranspiration,weather_code,wind_speed_10m_max,precipitation_probability_max',
        'current' => 'temperature_2m,soil_temperature_6cm,wind_speed_10m',
        'timezone' => 'auto', 'forecast_days' => 7,
    ]);
    $ham = servis_kapali('hava') ? false : @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 6]]));
    $cevap = $ham !== false ? json_decode($ham, true) : null;
    $d = $cevap['daily'] ?? null;
    if (!servis_kapali('hava')) servis_durumu('hava', is_array($d));
    if (!is_array($d) || empty($d['time'])) {
        $durum->execute([':d' => 'Önbellekte', ':s' => null, ':k' => $kid]);
        return false;
    }
    $gunler = [];
    foreach ($d['time'] as $i => $t) {
        $gunler[] = ['tarih' => $t, 'min' => $d['temperature_2m_min'][$i] ?? null,
                     'maks' => $d['temperature_2m_max'][$i] ?? null, 'yagis' => $d['precipitation_sum'][$i] ?? null, 'et0' => $d['et0_fao_evapotranspiration'][$i] ?? null,
                     'kod' => $d['weather_code'][$i] ?? null, 'ruzgar' => $d['wind_speed_10m_max'][$i] ?? null, 'olasilik' => $d['precipitation_probability_max'][$i] ?? null];
    }
    $st = db()->prepare('INSERT OR REPLACE INTO ONBELLEK (kaynak_id, parsel_id, anahtar, ham_json, cekilme_zamani) VALUES (:k, :p, :a, :j, :z)');
    $st->execute([':k' => $kid, ':p' => $parsel['parsel_id'], ':a' => HAVA_ANAHTAR,
                  ':j' => json_encode(['gunler' => $gunler, 'anlik' => $cevap['current'] ?? null]), ':z' => date('Y-m-d H:i:s')]);
    $durum->execute([':d' => 'Çalışıyor', ':s' => date('Y-m-d'), ':k' => $kid]);
    return true;
}

// İlk don günü (en düşük sıcaklık ≤ 0); geçmiş günler sayılmaz
function don_gunu(?array $hava): ?array
{
    foreach ($hava['gunler'] ?? [] as $g) {
        if ($g['min'] !== null && $g['min'] <= 0 && $g['tarih'] >= date('Y-m-d')) return $g;
    }
    return null;
}

// WMO hava kodu → simge
function hava_simge(?int $kod): string
{
    return match (true) {
        $kod === null => '🌡️', $kod === 0 => '☀️', $kod <= 3 => '⛅', $kod <= 48 => '🌫️', $kod <= 67 => '🌧️',
        $kod <= 77 => '❄️', $kod <= 82 => '🌦️', $kod <= 86 => '🌨️', default => '⛈️',
    };
}

// Genel ilaçlama kuralı: rüzgâr 15 km/sa altı, yağış yok, sıcaklık 8–30 °C. Rüzgâr verisi yoksa null.
function ilaclama_uygun(array $g): ?bool
{
    if (!isset($g['ruzgar'], $g['maks'])) return null;
    return $g['ruzgar'] <= 15 && (float) $g['yagis'] < 1 && (int) ($g['olasilik'] ?? 0) < 40 && $g['maks'] >= 8 && $g['maks'] <= 30;
}

// Yedi günün yan yana kartları (ana sayfa ve hava kartı)
function hava_gun_seridi(array $gunler): void
{
    $adlar = ['Paz', 'Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt'];
    echo '<div class="gunler">';
    foreach ($gunler as $g) {
        $t = date_create($g['tarih']);
        $don = $g['min'] !== null && $g['min'] <= 0;
        $uygun = ilaclama_uygun($g);
        echo '<div class="gun' . ($don ? ' don' : '') . '"><b>' . $adlar[(int) $t->format('w')] . '</b><small>' . $t->format('d.m') . '</small>'
           . '<span class="simge">' . hava_simge(isset($g['kod']) ? (int) $g['kod'] : null) . '</span>'
           . '<span class="derece">' . ($g['maks'] === null ? '—' : (int) round((float) $g['maks'])) . '° <i>' . ($g['min'] === null ? '—' : (int) round((float) $g['min'])) . '°</i></span>'
           . '<small>💧 ' . sayi((float) $g['yagis'], 0) . ' mm</small>'
           . (isset($g['ruzgar']) ? '<small>💨 ' . (int) round((float) $g['ruzgar']) . ' km/sa</small>' : '')
           . ($don ? '<span class="chip e">Don</span>' : '')
           . ($uygun === null ? '' : '<span class="chip' . ($uygun ? '' : ' w') . '">' . ($uygun ? 'İlaçlama uygun' : 'İlaçlama yok') . '</span>')
           . '</div>';
    }
    echo '</div>';
}

function hava_kartlari(array $parsel): void
{
    $pid = (int) $parsel['parsel_id'];
    $hava = hava_oku($pid);
    $tarih = fn(string $s, string $b = 'd.m'): string => date_create($s)->format($b);
    $n = fn($v): string => $v === null ? '—' : number_format((float) $v, 0, ',', '.');

    echo '<div class="card"><h2>Hava (7 gün)</h2>';
    if (!$hava) {
        echo '<div class="bos">Bu parsel için henüz hava verisi çekilmedi.</div>';
    } else {
        echo '<div class="sm" style="margin-bottom:8px">Open-Meteo · çekilme: ' . h($tarih($hava['zaman'], 'd.m.Y H:i')) . '</div>';
        $a = $hava['anlik'];
        if ($a) {
            echo '<div class="anlik"><div><small>Şu an hava</small><b>' . sayi((float) ($a['temperature_2m'] ?? 0)) . ' °C</b></div>'
               . '<div><small>Toprak (6 cm)</small><b>' . sayi((float) ($a['soil_temperature_6cm'] ?? 0)) . ' °C</b></div>'
               . '<div><small>Rüzgâr</small><b>' . sayi((float) ($a['wind_speed_10m'] ?? 0), 0) . ' km/sa</b></div></div>';
        }
        hava_gun_seridi($hava['gunler']);
        echo '<div class="sm">İlaçlama etiketi genel kurala göredir (rüzgâr ≤ 15 km/sa, yağış yok, 8–30 °C); ilaç etiketini de okuyun.</div>';
    }
    // Haftalık su dengesi: referans bitki su tüketimi (ET0, FAO-56) − yağış. 1 mm × 1 dönüm = 1 m³
    $et0 = array_filter(array_column($hava['gunler'] ?? [], 'et0'), fn($v) => $v !== null);
    if ($et0) {
        $yagis = (float) array_sum(array_column($hava['gunler'], 'yagis'));
        $acik = max(0, array_sum($et0) - $yagis);
        echo '<div class="note' . ($acik > 0 ? ' w' : ' ok') . '" style="margin-top:8px"><b>Haftalık sulama ihtiyacı:</b> ' . ($acik > 0 ? 'yaklaşık ' . $n($acik) . ' mm' : '')
           . ($acik > 0 ? ' (bu parsel için ' . $n($acik * (float) $parsel['alan_da']) . ' m³ su)' : 'yok, yağış yeterli')
           . '.<div class="sm">Referans su tüketimi ' . $n(array_sum($et0)) . ' mm, yağış ' . $n($yagis) . ' mm. Ürünün gelişme dönemine göre gerçek ihtiyaç farklı olur.</div></div>';
    }
    echo '<form method="post" action="hava_guncelle.php" style="margin-top:10px"><input type="hidden" name="parsel_id" value="' . $pid . '">'
       . '<button class="btn s" type="submit">Havayı güncelle</button></form>';
    if (($_GET['hava'] ?? '') === 'tamam') echo '<div class="note ok" style="margin-top:8px">Hava verisi güncellendi.</div>';
    if (($_GET['hava'] ?? '') === 'hata') echo '<div class="note w" style="margin-top:8px">Open-Meteo’ya ulaşılamadı; son çekilen veri gösteriliyor.</div>';
    echo '</div><div class="card"><h2>Veri durumu</h2><table><tr><th>Kaynak</th><th>Durum</th><th>Son başarı</th></tr>';
    foreach (db()->query("SELECT ad, durum, son_basari FROM KAYNAK WHERE tur IN ('Uydu','Hava','Toprak') ORDER BY kaynak_id")->fetchAll() as $k) {
        $sinif = $k['durum'] === 'Çalışıyor' ? '' : ($k['durum'] === 'Önbellekte' ? ' w' : ' e');
        echo '<tr><td>' . h($k['ad']) . '</td><td><span class="chip' . $sinif . '">' . h($k['durum']) . '</span></td><td>'
           . ($k['son_basari'] ? h($tarih($k['son_basari'], 'd.m.Y')) : '—') . '</td></tr>';
    }
    echo '</table>';
    $don = don_gunu($hava);
    if ($don) echo '<div class="note e" style="margin-top:10px">Don riski: ' . h($tarih($don['tarih'], 'd.m.Y')) . ', ' . $n($don['min']) . ' °C.</div>';
    echo '</div>';
}
