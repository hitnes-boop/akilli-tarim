<?php
// Konuma göre ürün önerisi: parselin iklimi (Open-Meteo arşivi) + toprak ölçümü + tahmini gelir
declare(strict_types=1);
require_once __DIR__ . '/hava.php';
require_once __DIR__ . '/olcum.php';

const IKLIM_ANAHTAR = 'iklim-aylik-5yil';
// Güzün ekilip yazın hasat edilen ürünler: Ekim–Haziran yağışından yararlanır
const GUZLUK = ['Buğday', 'Arpa', 'Yulaf', 'Çavdar', 'Kanola'];
const SU_CEZASI = 50;   // yağışın tamamı eksik olsaydı düşülecek puan
const AYLAR = ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];

// ['sicaklik' => 12 aylık ortalama °C, 'aylik_yagis' => 12 aylık mm, 'yagis' => yıllık mm]; bir kez çekilir, önbellekte kalır
function iklim_al(array $parsel): ?array
{
    $anahtar = [':k' => hava_kaynak_id(), ':p' => (int) $parsel['parsel_id'], ':a' => IKLIM_ANAHTAR];
    $st = db()->prepare('SELECT ham_json FROM ONBELLEK WHERE kaynak_id = :k AND parsel_id = :p AND anahtar = :a');
    $st->execute($anahtar);
    if ($j = json_decode((string) $st->fetchColumn(), true)) return $j;

    $m = parsel_merkezi((string) $parsel['sinir_geojson']);
    if (!$m) return null;
    $son = (int) date('Y') - 1;
    $url = 'https://archive-api.open-meteo.com/v1/archive?' . http_build_query([
        'latitude' => round($m[0], 4), 'longitude' => round($m[1], 4),
        'start_date' => ($son - 4) . '-01-01', 'end_date' => $son . '-12-31',
        'daily' => 'temperature_2m_mean,precipitation_sum', 'timezone' => 'auto',
    ]);
    $ham = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 12]]));
    $d = $ham !== false ? (json_decode($ham, true)['daily'] ?? null) : null;
    if (empty($d['time'])) return null;

    $t = array_fill(0, 12, []);
    $yagis = array_fill(0, 12, 0.0);
    foreach ($d['time'] as $i => $gun) {
        if (($d['temperature_2m_mean'][$i] ?? null) !== null) $t[(int) substr($gun, 5, 2) - 1][] = $d['temperature_2m_mean'][$i];
        $yagis[(int) substr($gun, 5, 2) - 1] += (float) ($d['precipitation_sum'][$i] ?? 0) / 5;
    }
    if (in_array([], $t, true)) return null;
    $iklim = ['sicaklik' => array_map(fn($a) => round(array_sum($a) / count($a), 1), $t), 'aylik_yagis' => array_map(fn($y) => round($y, 1), $yagis), 'yagis' => round(array_sum($yagis))];
    db()->prepare('INSERT OR REPLACE INTO ONBELLEK (kaynak_id, parsel_id, anahtar, ham_json, cekilme_zamani) VALUES (:k, :p, :a, :j, :z)')
        ->execute($anahtar + [':j' => json_encode($iklim), ':z' => date('Y-m-d H:i:s')]);
    return $iklim;
}

// [ceza, açıklamalar]: yetişme dönemindeki sıcaklık + o dönemde yağışın karşılamadığı su ihtiyacı
function iklim_puanla(array $u, array $iklim, bool $sulu = false): array
{
    $n = max(3, min(8, (int) ceil($u['gun_min'] / 30)));
    $en = null;
    for ($b = 0; $b < 12; $b++) {
        $p = [];
        for ($i = 0; $i < $n; $i++) $p[] = $iklim['sicaklik'][($b + $i) % 12];
        $ort = array_sum($p) / $n;
        if (min($p) < $u['sic_min'] || max($p) > $u['sic_max']) continue;
        $uzaklik = max(0, $u['sic_opt_min'] - $ort, $ort - $u['sic_opt_max']);
        if ($en === null || $uzaklik < $en[0]) $en = [$uzaklik, $b, $ort];
    }
    $ceza = 0;
    if ($en === null) {
        $ceza = 60;
        $not = ['sıcaklık bu ürün için uygun değil'];
    } else {
        $ceza = $en[0] > 0 ? 20 : 0;
        $not = ['sıcaklık ' . ($ceza ? 'sınırda' : 'uygun') . ' (' . AYLAR[$en[1]] . '–' . AYLAR[($en[1] + $n - 1) % 12]
              . ', ort. ' . ondalik($en[2], 0) . ' °C)'];
    }
    $guzluk = in_array($u['ad'], GUZLUK, true);
    if ($guzluk) {
        $aylar = [9, 10, 11, 0, 1, 2, 3, 4, 5];
    } else {
        $aylar = $en === null ? [] : array_map(fn($i) => ($en[1] + $i) % 12, range(0, $n - 1));
    }
    $su = array_sum(array_map(fn($a) => $iklim['aylik_yagis'][$a], $aylar));
    $acik = max(0, 1 - $su / $u['yagis_opt_min']);
    if ($en !== null && $acik > 0.1) {
        $metin = ($guzluk ? 'güzlük; Ekim–Haziran' : 'yetişme döneminde') . ' yağış ' . ondalik($su, 0) . ' mm, ihtiyaç ' . ondalik((float) $u['yagis_opt_min'], 0) . ' mm';
        if ($sulu) {
            $not[] = $metin . ' (sulamayla karşılanır)';
        } else {
            $ceza += (int) round($acik * SU_CEZASI);
            $not[] = $metin . ($acik > 0.5 ? ', sulama şart' : ', sulama verimi artırır');
        }
    }
    return [$ceza, $not];
}

// Resmî olmayan değerler ekranda işaretlenir
function veri_turu(string $kaynak): string
{
    if (str_starts_with($kaynak, 'TAHMİNİ')) return ' <span class="chip e">tahmini</span>';
    return str_starts_with($kaynak, 'Haber/piyasa') ? ' <span class="chip w">piyasa haberi</span>' : '';
}

function oneri_karti(array $parsel): void
{
    $pid = (int) $parsel['parsel_id'];
    $olcum = toprak_gecmisi($pid)[0] ?? null;
    $iklim = iklim_al($parsel);
    $sulu = ($_GET['sulama'] ?? '') === '1';
    echo '<div class="card"><h2>Bu tarlaya ne ekilmeli? Tüm ürünlerin karşılaştırması</h2>';
    if (!$iklim) echo '<div class="note w">Konumun iklim verisi alınamadı (internet gerekli). Sayfayı yenileyin.</div>';
    if (!$olcum) echo '<div class="note w">Toprak ölçümü yok; sıralama yalnızca iklime göre. Yukarıdan ölçüm girin ya da tahmini pH getirin.</div>';
    if (!$iklim && !$olcum) { echo '</div>'; return; }

    $il = trim((string) ($parsel['il'] ?? ''));
    $vs = db()->prepare("SELECT v.verim_kg_da, v.il, v.yil, k.ad AS kaynak FROM VERIM v JOIN KAYNAK k ON k.kaynak_id = v.kaynak_id WHERE v.urun_id = :u AND v.il IN (:il, 'Türkiye') ORDER BY v.il = 'Türkiye', v.yil DESC LIMIT 1");
    $fs = db()->prepare('SELECT f.fiyat_tl_ton, k.ad AS kaynak FROM FIYAT f JOIN KAYNAK k ON k.kaynak_id = f.kaynak_id WHERE f.urun_id = :u ORDER BY f.tarih DESC, f.fiyat_id DESC LIMIT 1');
    $liste = [];
    foreach (db()->query('SELECT u.*, i.sic_opt_min, i.sic_opt_max, i.sic_min, i.sic_max, i.yagis_opt_min, i.yagis_min, i.gun_min
                            FROM URUN u LEFT JOIN URUN_IKLIM i ON i.urun_id = u.urun_id')->fetchAll() as $u) {
        [$puan, $not] = $olcum ? urun_puanla($u, $olcum) : [100, []];
        if ($iklim && $u['gun_min'] !== null) {
            [$ceza, $iklimNot] = iklim_puanla($u, $iklim, $sulu);
            $puan = max(0, $puan - $ceza);
            $not = array_merge($iklimNot, $not);
        }
        $vs->execute([':u' => $u['urun_id'], ':il' => $il]);
        $v = $vs->fetch();
        $fs->execute([':u' => $u['urun_id']]);
        $fr = $fs->fetch();
        $f = $fr ? (float) $fr['fiyat_tl_ton'] : null;
        $gelir = $v && $f ? (float) $parsel['alan_da'] * $v['verim_kg_da'] * $f / 1000 : null;
        $liste[] = ['ad' => $u['ad'], 'puan' => $puan, 'not' => $not, 'verim' => $v, 'gelir' => $gelir, 'fiyat' => $f,
                    'vtur' => veri_turu($v['kaynak'] ?? ''), 'ftur' => veri_turu($fr['kaynak'] ?? '')];
    }
    // önce uygunluk, eşitlikte tahmini gelir
    usort($liste, fn($a, $b) => [$b['puan'], $b['gelir'] ?? -1, $a['ad']] <=> [$a['puan'], $a['gelir'] ?? -1, $b['ad']]);

    if ($iklim) echo '<div class="sm" style="margin-bottom:8px">Parsel konumu: yıllık yağış ' . sayi((float) $iklim['yagis'], 0)
        . ' mm, aylık ortalama sıcaklık ' . sayi((float) min($iklim['sicaklik']), 0) . ' ile ' . sayi((float) max($iklim['sicaklik']), 0) . ' °C (son 5 yıl).</div>';
    $sec = fn(bool $s, string $etiket): string => '<a class="btn' . ($sulu === $s ? '' : ' g') . '" href="' . basename($_SERVER['SCRIPT_NAME']) . '?id=' . $pid . ($s ? '&sulama=1' : '') . '">' . $etiket . '</a> ';
    echo '<div style="margin-bottom:10px">' . $sec(false, 'Susuz (yağışa dayalı)') . $sec(true, 'Sulayabiliyorum') . '</div>';
    echo '<table><tr><th>Ürün</th><th class="num">Uygunluk</th><th class="num">Verim (kg/dönüm)</th><th class="num">Fiyat (TL/ton)</th><th class="num">Tahmini gelir</th><th>Gerekçe</th></tr>';
    foreach ($liste as $s) {
        $verim = $s['verim']
            ? sayi((float) $s['verim']['verim_kg_da'], 0) . '<div class="sm">' . h($s['verim']['il']) . ' ' . (int) $s['verim']['yil'] . '</div>'
            : '<span class="sm">veri yok</span>';
        $gelir = $s['gelir'] !== null ? '<b>' . sayi($s['gelir'], 0) . ' TL</b>' : '<span class="sm">' . ($s['verim'] ? 'fiyat yok' : 'veri yok') . '</span>';
        echo '<tr><td><b>' . h($s['ad']) . '</b></td><td class="num"><span class="chip' . ($s['puan'] >= 80 ? '' : ($s['puan'] >= 50 ? ' w' : ' e')) . '">%' . $s['puan'] . '</span></td>'
           . '<td class="num">' . $verim . $s['vtur'] . '</td><td class="num">' . ($s['fiyat'] ? sayi($s['fiyat'], 0) . $s['ftur'] : '<span class="sm">yok</span>') . '</td><td class="num">' . $gelir . '</td><td class="sm">' . h(implode('; ', $s['not'])) . '</td></tr>';
    }
    echo '</table><div class="sm" style="margin-top:8px">Gelir = alan × ortalama verim × son kayıtlı fiyat; giderler düşülmemiştir ve garanti değildir. '
       . 'Verim, ilinize ait kayıt yoksa Türkiye ortalamasıdır. "Piyasa haberi" resmî olmayan, "tahmini" kaynağı olmayan yaklaşık değerdir. Kaynaklar: Open-Meteo, FAO ECOCROP, FAO ve TEPGE verim verisi.</div>';
    echo '<div style="margin-top:8px"><a class="btn" href="ekim.php?id=' . $pid . '">Ekim planla →</a></div></div>';
}
