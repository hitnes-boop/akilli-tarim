<?php
// Konuma göre ürün önerisi: parselin iklimi (Open-Meteo arşivi) + toprak ölçümü + tahmini gelir
declare(strict_types=1);
require_once __DIR__ . '/hava.php';
require_once __DIR__ . '/olcum.php';

const IKLIM_ANAHTAR = 'iklim-aylik-5yil';
// Güzün ekilip yazın hasat edilen ürünler: Ekim–Haziran yağışından yararlanır
const GUZLUK = ['Buğday', 'Arpa', 'Yulaf', 'Çavdar', 'Kanola'];
const SU_CEZASI = 50;   // yağışın tamamı eksik olsaydı düşülecek puan
// Ürün–toprak bünyesi uyumsuzluğu (genel agronomi bilgisi; laboratuvar tahlilinin yerini tutmaz)
const BUNYE_CEZASI = 20;
const BUNYE_KOTU = [
    'Buğday' => ['Kum', 'Tınlı kum'], 'Arpa' => ['Kum', 'Tınlı kum'], 'Yulaf' => ['Kum', 'Tınlı kum'], 'Çavdar' => ['Kum'],
    'Kanola' => ['Kum', 'Tınlı kum', 'Kil'], 'Mısır' => ['Kum', 'Tınlı kum'], 'Pamuk' => ['Kum', 'Tınlı kum'],
    'Ayçiçeği' => ['Kum', 'Kil', 'Siltli kil'], 'Soya' => ['Kum', 'Kil'], 'Şeker pancarı' => ['Kum', 'Tınlı kum', 'Kil'],
    'Patates' => ['Kil', 'Siltli kil', 'Kumlu kil'], 'Soğan' => ['Kil', 'Siltli kil', 'Kumlu kil'],
    'Kuru fasulye' => ['Kum', 'Kil', 'Siltli kil', 'Kumlu kil'], 'Domates' => ['Kum', 'Kil'],
    'Yonca' => ['Kum', 'Kil', 'Siltli kil'], 'Çeltik' => ['Kum', 'Tınlı kum', 'Kumlu tın'],
];
const AYLAR = ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];

// ['sicaklik' => 12 aylık ortalama °C, 'aylik_yagis' => 12 aylık mm, 'yagis' => yıllık mm]; bir kez çekilir, önbellekte kalır
function iklim_al(array $parsel): ?array
{
    $anahtar = [':k' => hava_kaynak_id(), ':p' => (int) $parsel['parsel_id'], ':a' => IKLIM_ANAHTAR];
    $st = db()->prepare('SELECT ham_json FROM ONBELLEK WHERE kaynak_id = :k AND parsel_id = :p AND anahtar = :a');
    $st->execute($anahtar);
    if ($j = json_decode((string) $st->fetchColumn(), true)) return $j;

    $m = parsel_merkezi((string) $parsel['sinir_geojson']);
    if (!$m || servis_kapali('iklim')) return null;
    $son = (int) date('Y') - 1;
    $url = 'https://archive-api.open-meteo.com/v1/archive?' . http_build_query([
        'latitude' => round($m[0], 4), 'longitude' => round($m[1], 4),
        'start_date' => ($son - 4) . '-01-01', 'end_date' => $son . '-12-31',
        'daily' => 'temperature_2m_mean,precipitation_sum', 'timezone' => 'auto',
    ]);
    $ham = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 12]]));
    $d = $ham !== false ? (json_decode($ham, true)['daily'] ?? null) : null;
    servis_durumu('iklim', !empty($d['time']));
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

// Bu parselde daha önce ekilmiş ürünler: ürün adına göre gerçek hasat verimi ve gerçekleşen kâr
function oneri_parsel_gecmisi(int $pid): array
{
    $st = db()->prepare("SELECT u.ad AS urun, e.sezon_yil, h.miktar_kg, k.gerceklesen_kar_tl FROM EKIM e JOIN URUN u ON u.urun_id = e.urun_id
                          LEFT JOIN HASAT h ON h.ekim_id = e.ekim_id LEFT JOIN v_ekim_kar k ON k.ekim_id = e.ekim_id
                          WHERE e.parsel_id = ? ORDER BY e.sezon_yil DESC");
    $st->execute([$pid]);
    $gecmis = [];
    foreach ($st->fetchAll() as $r) $gecmis[$r['urun']][] = $r;
    return $gecmis;
}

// Bütün ürünleri puanlar ve puana göre sıralar.
// Her eleman: ad, puan, not (gerekçeler), model (tahmini verim aralığı), veri_var, bolge (ilin ya da Türkiye'nin verimi)
function oneri_urunleri_puanla(array $parsel, ?array $olcum, ?array $iklim, bool $sulu, ?string $bunye): array
{
    $bolge_verimi = db()->prepare("SELECT v.verim_kg_da, v.il, v.yil, k.ad AS kaynak FROM VERIM v JOIN KAYNAK k ON k.kaynak_id = v.kaynak_id
                                    WHERE v.urun_id = :u AND v.il IN (:il, 'Türkiye') ORDER BY v.il = 'Türkiye', v.yil DESC LIMIT 1");
    $turkiye_verimi = db()->prepare("SELECT verim_kg_da FROM VERIM WHERE urun_id = ? AND il = 'Türkiye' ORDER BY yil DESC LIMIT 1");
    $il_adi = trim((string) ($parsel['il'] ?? ''));

    $liste = [];
    foreach (db()->query('SELECT u.*, i.sic_opt_min, i.sic_opt_max, i.sic_min, i.sic_max, i.yagis_opt_min, i.yagis_min, i.gun_min
                            FROM URUN u LEFT JOIN URUN_IKLIM i ON i.urun_id = u.urun_id')->fetchAll() as $u) {
        // 1) toprak puanı  2) iklim cezası  3) bünye cezası
        [$puan, $not] = $olcum ? urun_puanla($u, $olcum) : [100, []];
        if ($iklim && $u['gun_min'] !== null) {
            [$ceza, $iklim_notu] = iklim_puanla($u, $iklim, $sulu);
            $puan = max(0, $puan - $ceza);
            $not = array_merge($iklim_notu, $not);
        }
        if ($bunye && isset(BUNYE_KOTU[$u['ad']])) {
            if (in_array($bunye, BUNYE_KOTU[$u['ad']], true)) {
                $puan = max(0, $puan - BUNYE_CEZASI);
                $not[] = 'toprak bünyesi (' . mb_strtolower($bunye) . ') uygun değil: −' . BUNYE_CEZASI . ' puan';
            } else {
                $not[] = 'bünye uygun (' . mb_strtolower($bunye) . ')';
            }
        }

        $bolge_verimi->execute([':u' => $u['urun_id'], ':il' => $il_adi]);
        $bolge = $bolge_verimi->fetch() ?: null;

        // Yedek model: Türkiye ortalama veriminin iklim/toprak uygunluğuyla ölçeklenmiş aralığı (yapay zekâ değildir)
        $turkiye_verimi->execute([$u['urun_id']]);
        $taban = $turkiye_verimi->fetchColumn();
        $model = $taban !== false && $puan >= 30
            ? ['min' => (float) $taban * $puan / 100 * 0.75, 'max' => (float) $taban * min(1.0, $puan / 100 + 0.1)]
            : null;
        $liste[] = ['ad' => $u['ad'], 'puan' => $puan, 'not' => $not, 'model' => $model, 'veri_var' => $taban !== false, 'bolge' => $bolge];
    }
    usort($liste, fn($a, $b) => [$b['puan'], $a['ad']] <=> [$a['puan'], $b['ad']]);
    return $liste;
}

// SoilGrids bünye ve organik karbon notu ile iklim özeti (kartın üst bilgisi)
function oneri_ust_bilgi(?array $sg, ?string $bunye, ?array $iklim, bool $olcum_var): void
{
    if ($sg && ($bunye || $sg['soc'] !== null)) {
        echo '<div class="note" style="margin-bottom:8px"><b>Toprak analizi (SoilGrids, 0–30 cm):</b> '
           . ($bunye ? h($bunye) . ' bünye (kil %' . sayi((float) $sg['kil'], 0) . ', kum %' . sayi((float) $sg['kum'], 0) . ', silt %' . sayi((float) $sg['silt'], 0) . ')' : '')
           . ($sg['soc'] !== null ? ($bunye ? ', ' : '') . 'organik karbon ' . sayi((float) $sg['soc'], 1) . ' g/kg' . ((float) $sg['soc'] < 10 ? ' (düşük; organik gübre ve anız bırakma önerilir)' : '') : '')
           . '. Sıralama bu analize göre yapıldı.</div>';
    } elseif (!$olcum_var) {
        echo '<div class="note w">Toprak analizi henüz alınmadı; yukarıdaki toprak formu açılınca otomatik getirilir.</div>';
    }
    if ($iklim) {
        echo '<div class="sm" style="margin-bottom:8px">Parsel konumu: yıllık yağış ' . sayi((float) $iklim['yagis'], 0)
           . ' mm, aylık ortalama sıcaklık ' . sayi((float) min($iklim['sicaklik']), 0) . ' ile ' . sayi((float) max($iklim['sicaklik']), 0) . ' °C (son 5 yıl).</div>';
    }
}

// "Susuz" ve "Sulayabiliyorum" düğmeleri (seçili olan yeşil) ve yapay zekâ tahmin düğmesi
function oneri_dugmeler(int $pid, bool $sulu, ?array $iklim, ?array $yz): void
{
    $secim = fn(bool $s, string $etiket): string => '<a class="btn' . ($sulu === $s ? '' : ' g') . '" href="' . basename($_SERVER['SCRIPT_NAME']) . '?id=' . $pid . ($s ? '&sulama=1' : '') . '">' . $etiket . '</a> ';
    echo '<div style="margin-bottom:10px">' . $secim(false, 'Susuz (yağışa dayalı)') . $secim(true, 'Sulayabiliyorum') . '</div>';

    $anahtar_var = yz_anahtar() !== null;
    echo '<div style="margin-bottom:10px"><button class="btn" id="yz-dugme" type="button" style="cursor:pointer"' . ($iklim && $anahtar_var ? '' : ' disabled') . '>'
       . ($yz ? 'Yapay zekâ tahminini yenile' : 'Yapay zekâ ile verim tahmini al') . '</button> <span class="sm" id="yz-not">'
       . ($yz ? 'Son tahmin: ' . h(tarih_tr(substr($yz['zaman'], 0, 10))) : ($anahtar_var ? 'Bu parsel için henüz tahmin alınmadı; şimdilik tahmini model gösteriliyor.' : 'Yapay zekâ henüz etkin değil; tahmini model gösteriliyor.')) . '</span></div>';
}

// "Gerçek veri" hücresi: parselin geçmiş ekimleri ve bölgenin verimi
function oneri_gercek_veri_hucresi(array $s, array $gecmis, float $alan): string
{
    $g = '';
    if (!empty($gecmis[$s['ad']])) {
        foreach ($gecmis[$s['ad']] as $r) {
            $g .= '<div><b>' . (int) $r['sezon_yil'] . ':</b> ';
            if ($r['miktar_kg'] !== null && $alan > 0) {
                $g .= sayi((float) $r['miktar_kg'] / $alan, 0) . ' kg/dönüm';
                if ($r['gerceklesen_kar_tl'] !== null) $g .= ', ' . ((float) $r['gerceklesen_kar_tl'] >= 0 ? 'kâr ' : 'zarar ') . sayi(abs((float) $r['gerceklesen_kar_tl']), 0) . ' TL';
            } else {
                $g .= 'ekildi, hasat girilmedi';
            }
            $g .= '</div>';
        }
    } else {
        $g = '<span class="sm">Bu parselde ekilmedi</span>';
    }
    $b = $s['bolge'];
    $g .= $b
        ? '<div class="sm">' . h($b['il']) . ' ' . (int) $b['yil'] . ': <b>' . sayi((float) $b['verim_kg_da'], 0) . '</b> kg/dönüm<br>' . (preg_match('/TAHMİN|Haber/u', $b['kaynak']) ? veri_turu($b['kaynak']) : h($b['kaynak'])) . '</div>'
        : '<div class="sm">Kayıtlı verim verisi yok</div>';
    return $g;
}

// "12–34 kg/dönüm, parsel: 1,2–3,4 ton" metni (yapay zekâ ve tahmini model aynı biçimi kullanır)
function oneri_aralik_metni(float $min, float $max, float $alan): string
{
    return '<b>' . sayi($min, 0) . '–' . sayi($max, 0) . '</b> kg/dönüm<div class="sm">parsel: ' . sayi($min * $alan / 1000, 1) . '–' . sayi($max * $alan / 1000, 1) . ' ton</div>';
}

// "Tahmini verim" hücresi: önce yapay zekâ aralığı, yoksa tahmini model, o da yoksa neden yok
function oneri_tahmin_hucresi(array $s, ?array $yz, float $alan): string
{
    $t = $yz['urunler'][$s['ad']] ?? null;
    if ($t) {
        $hucre = $t['max'] <= 0 ? '<span class="sm">Önerilmez</span>' : oneri_aralik_metni($t['min'], $t['max'], $alan);
        return $hucre . ' <span class="chip' . ($t['guven'] === 'yüksek' ? '' : ($t['guven'] === 'orta' ? ' w' : ' e')) . '">güven: ' . h($t['guven']) . '</span>'
             . ($t['not'] !== '' ? '<div class="sm">' . h($t['not']) . '</div>' : '');
    }
    if ($s['model']) {
        return oneri_aralik_metni($s['model']['min'], $s['model']['max'], $alan) . ' <span class="chip w">tahmini model</span>';
    }
    return '<span class="sm">' . ($s['veri_var'] ? 'Önerilmez (uygunluk düşük)' : 'Veri yok') . '</span>';
}

// Yapay zekâ düğmesine basılınca yz_tahmin.php'ye istek gönderen küçük JavaScript
function oneri_yz_betigi(int $pid, bool $sulu): string
{
    return '<script>(function(){var d=document.getElementById("yz-dugme"),n=document.getElementById("yz-not");d.onclick=function(){d.disabled=true;n.textContent="Yapay zekâ tahmini hazırlanıyor (yarım dakika sürebilir)…";'
         . 'var f=new URLSearchParams({csrf:"' . ($_SESSION['csrf'] ?? '') . '",parsel_id:"' . $pid . '",sulama:"' . ($sulu ? '1' : '0') . '"});'
         . 'fetch("yz_tahmin.php",{method:"POST",body:f}).then(function(r){return r.json()}).then(function(j){if(j.ok)location.reload();else{n.textContent=j.hata;d.disabled=false}})'
         . '.catch(function(){n.textContent="Tahmin alınamadı.";d.disabled=false})};'
         . '})();</script>';
}

function oneri_karti(array $parsel): void
{
    $pid = (int) $parsel['parsel_id'];
    $olcum = toprak_gecmisi($pid)[0] ?? null;
    $iklim = iklim_al($parsel);
    $sulu = ($_GET['sulama'] ?? '') === '1';
    echo '<div class="card"><h2>Bu tarlaya ne ekilmeli? Tüm ürünlerin karşılaştırması</h2>';
    if (!$iklim) echo '<div class="note w">Konumun iklim verisi alınamadı (internet gerekli). Sayfayı yenileyin.</div>';
    if (!$olcum) echo '<div class="note w">Toprak ölçümü henüz kaydedilmedi; pH puana katılmıyor. Ölçüm girin ya da tahmini pH getirin.</div>';
    if (!$iklim && !$olcum) { echo '</div>'; return; }

    $alan = (float) $parsel['alan_da'];
    $gecmis = oneri_parsel_gecmisi($pid);
    // Toprak analizi (SoilGrids, önbellekten): bünye ve organik karbon
    $sg = soilgrids_onbellek($pid);
    $bunye = $sg ? toprak_bunye($sg['kil'] !== null ? (float) $sg['kil'] : null, $sg['kum'] !== null ? (float) $sg['kum'] : null, $sg['silt'] !== null ? (float) $sg['silt'] : null) : null;
    $liste = oneri_urunleri_puanla($parsel, $olcum, $iklim, $sulu, $bunye);
    $yz = yz_onbellek($pid, $sulu);

    oneri_ust_bilgi($sg, $bunye, $iklim, $olcum !== null);
    oneri_dugmeler($pid, $sulu, $iklim, $yz);

    echo '<table><tr><th>Ürün</th><th class="num">Uygunluk</th><th>Gerçek veri (parsel geçmişi ve bölge)</th><th>Tahmini verim</th><th>Gerekçe</th></tr>';
    foreach ($liste as $s) {
        echo '<tr><td><b>' . h($s['ad']) . '</b></td><td class="num"><span class="chip' . ($s['puan'] >= 80 ? '' : ($s['puan'] >= 50 ? ' w' : ' e')) . '">%' . $s['puan'] . '</span><div class="bar puan"><i style="width:' . (int) $s['puan'] . '%"></i></div></td>'
           . '<td>' . oneri_gercek_veri_hucresi($s, $gecmis, $alan) . '</td><td>' . oneri_tahmin_hucresi($s, $yz, $alan) . '</td><td class="sm">' . h(implode('; ', $s['not'])) . '</td></tr>';
    }
    echo '</table><div class="sm" style="margin-top:8px">Bu parselde ekilmemiş ürünler için verim, fiyat, gelir ve kâr/zarar gösterilmez; çünkü parselin gerçek verisi yoktur. '
       . '"Tahmini model": Türkiye ortalama veriminin, parselin iklim ve toprak uygunluğuyla küçültülmüş aralığıdır; yapay zekâ değildir. Yapay zekâ tahmini (Gemini) etkinse onun aralığı gösterilir. İkisi de yaklaşık değerdir, garanti değildir. '
       . 'Uygunluk puanı Open-Meteo iklim verisi ve FAO ECOCROP isteklerine dayanır.</div>';
    echo oneri_yz_betigi($pid, $sulu);
    echo '<div style="margin-top:8px"><a class="btn" href="ekim.php?id=' . $pid . '">Ekim planla →</a></div></div>';
}

require_once __DIR__ . '/yz_ortak.php';   // oneri_karti için YZ önbelleği
require_once __DIR__ . '/toprak_ortak.php';   // oneri_karti için toprak analizi önbelleği
