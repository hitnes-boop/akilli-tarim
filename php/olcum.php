<?php
// NDVI (uydu) ve toprak kartları: NDVI_OLCUM, TOPRAK_OLCUM, URUN tablolarından beslenir
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';
require_once __DIR__ . '/toprak_rapor.php';

const SEVIYE = ['Düşük' => 1, 'Orta' => 2, 'Yüksek' => 3];
// Ürün puanı ceza ağırlıkları (kaynak: FAO BEFS RA kataloğu kullanımı)
const CEZA = ['ph' => 30, 'nem' => 25, 'tuz' => 25, 'fosfor' => 15];

function tarih_tr(?string $iso): string
{
    $t = $iso ? date_create($iso) : false;
    return $t ? $t->format('d.m.Y') : '—';
}

function ondalik(?float $v, int $n = 2): string
{
    return $v === null ? '—' : number_format($v, $n, ',', '.');
}

/* ------------------------------------------------------------------ NDVI */

function ndvi_seri(int $parsel_id): array
{
    $st = db()->prepare(
        'SELECT n.goruntu_tarihi, n.ort_ndvi, n.bulut_orani, k.ad AS kaynak
           FROM NDVI_OLCUM n JOIN KAYNAK k ON k.kaynak_id = n.kaynak_id
          WHERE n.parsel_id = :p ORDER BY n.goruntu_tarihi'
    );
    $st->execute([':p' => $parsel_id]);
    return $st->fetchAll();
}

// [renk, açıklama]
function ndvi_sinifi(float $v): array
{
    return match (true) {
        $v < 0.2 => ['#D98A3A', 'Çıplak toprak / çok seyrek bitki örtüsü'],
        $v < 0.4 => ['#E3C24B', 'Seyrek bitki örtüsü'],
        $v < 0.6 => ['#B7C95A', 'Orta yoğunlukta bitki örtüsü'],
        default  => ['#7DB35A', 'Yoğun bitki örtüsü'],
    };
}

function ndvi_kartlari(array $parsel): void
{
    $seri = ndvi_seri((int) $parsel['parsel_id']);
    echo '<div class="row" style="grid-template-columns:1.1fr 1fr">';
    if (!$seri) {
        echo '<div class="card"><h2>Bitki örtüsü (NDVI)</h2><div class="note w">Bu parsel için henüz uydu (NDVI) verisi yok.</div></div></div>';
        return;
    }
    $son = end($seri);
    [$renk, $aciklama] = ndvi_sinifi((float) $son['ort_ndvi']);

    echo '<div class="card"><h2>Bitki örtüsü (NDVI)</h2>'
       . '<div style="display:flex;gap:12px;align-items:center">'
       . '<div style="width:96px;height:96px;border-radius:10px;background:' . $renk . ';display:flex;align-items:center;justify-content:center;'
       . 'font:bold 26px Georgia;color:#12281E">' . ondalik((float) $son['ort_ndvi']) . '</div>'
       . '<div><b>' . h($aciklama) . '</b><div class="sm" style="margin-top:4px">Son görüntü ' . h(tarih_tr($son['goruntu_tarihi']))
       . ' · bulut %' . ondalik((float) $son['bulut_orani']) . '</div>'
       . '<div class="sm">Parsel ortalaması; hücre bazlı değer saklanmıyor.</div></div></div>'
       . '<div class="sm" style="margin-top:8px">Kaynak: ' . h($son['kaynak']) . '</div></div>';

    echo '<div class="card"><h2>NDVI zaman serisi</h2>';
    grafik_ciz('ndviGrafik', ['type' => 'line', 'data' => [
        'labels' => array_map(fn($r) => date_create($r['goruntu_tarihi'])->format('d.m'), $seri),
        'datasets' => [['label' => 'NDVI', 'data' => array_map(fn($r) => (float) $r['ort_ndvi'], $seri),
                        'borderColor' => '#2F6B45', 'backgroundColor' => '#E3A93B', 'pointRadius' => 4, 'tension' => 0.2]],
    ], 'options' => ['scales' => ['y' => ['suggestedMin' => 0, 'suggestedMax' => 0.5]], 'plugins' => ['legend' => ['display' => false]]]], 200);
    echo '<div class="sm">' . count($seri) . ' görüntü · Kaynak: ' . h($son['kaynak']) . '</div></div></div>';
}

/* ---------------------------------------------------------------- TOPRAK */

function toprak_gecmisi(int $parsel_id): array
{
    $st = db()->prepare(
        'SELECT * FROM TOPRAK_OLCUM WHERE parsel_id = :p ORDER BY olcum_tarihi DESC, olcum_id DESC'
    );
    $st->execute([':p' => $parsel_id]);
    return $st->fetchAll();
}

// Her ürün için [puan, [gerekçeler]]; ölçümde olmayan değer ceza dışı bırakılır
function urun_puanla(array $urun, array $olcum): array
{
    $puan = 100;
    $not = [];
    $ph = $olcum['ph'] !== null ? (float) $olcum['ph'] : null;
    $aralik = fn($a, $b) => ondalik($a === null ? null : (float) $a, 1) . '–' . ondalik($b === null ? null : (float) $b, 1);

    if ($ph !== null && $urun['ph_min'] !== null && $urun['ph_max'] !== null) {
        if ($ph < $urun['ph_min'] || $ph > $urun['ph_max']) {
            $puan -= CEZA['ph'];
            $not[] = 'pH ' . ondalik($ph, 1) . ' aralık dışı (' . $aralik($urun['ph_min'], $urun['ph_max']) . '): −' . CEZA['ph'] . ' puan';
        } else {
            $not[] = 'pH aralıkta (' . $aralik($urun['ph_min'], $urun['ph_max']) . ')';
        }
    }
    if ($olcum['nem'] !== null && ($urun['nem_min'] !== null || $urun['nem_max'] !== null)) {
        $nem = (float) $olcum['nem'];
        if (($urun['nem_min'] !== null && $nem < $urun['nem_min']) || ($urun['nem_max'] !== null && $nem > $urun['nem_max'])) {
            $puan -= CEZA['nem'];
            $not[] = 'nem aralık dışı: −' . CEZA['nem'] . ' puan';
        }
    }
    if ($olcum['tuz'] !== null && $urun['tuz_max'] !== null) {
        if (SEVIYE[$olcum['tuz']] > SEVIYE[$urun['tuz_max']]) {
            $puan -= CEZA['tuz'];
            $not[] = 'tuzluluk sınırın üstünde: −' . CEZA['tuz'] . ' puan';
        } else {
            $not[] = 'tuzluluk sınır içinde';
        }
    }
    if ($olcum['fosfor'] !== null && $urun['fosfor_min'] !== null) {
        if (SEVIYE[$olcum['fosfor']] < SEVIYE[$urun['fosfor_min']]) {
            $puan -= CEZA['fosfor'];
            $not[] = 'fosfor yetersiz: −' . CEZA['fosfor'] . ' puan';
        }
    }
    return [max(0, $puan), $not];
}

// Analiz raporu dosyasından ölçüm: yükleme formu ve onay öncesi önizleme
function rapor_yukleme(int $pid): void
{
    $rapor = $_SESSION['rapor'] ?? null;
    if ($rapor && $rapor['parsel_id'] !== $pid) $rapor = null;
    $gizli = '<input type="hidden" name="parsel_id" value="' . $pid . '">';

    echo '<h2 id="rapor" style="margin-top:14px">Analiz raporunu dosyadan yükle</h2>'
       . '<form class="f" method="post" action="toprak_yukle.php" enctype="multipart/form-data">' . $gizli
       . '<input type="hidden" name="islem" value="oku">'
       . '<div class="sm"><a href="toprak_ornek.csv" download>Örnek dosyayı indirin</a>, laboratuvar raporundaki değerleri yazıp CSV olarak kaydedin.</div>'
       . '<div><label for="dosya">Dosya (CSV)</label><input class="in" type="file" id="dosya" name="dosya" accept=".csv,text/csv" required style="width:100%"></div>'
       . '<button class="btn g" type="submit" style="cursor:pointer">Dosyayı oku</button></form>';

    $durum = $_GET['rapor'] ?? '';
    if ($durum === 'tamam') echo '<div class="note ok" style="margin-top:6px">Rapordaki ölçüm kaydedildi.</div>';
    if ($durum === 'var')   echo '<div class="note w" style="margin-top:6px">Bu rapor zaten kayıtlı; ikinci kez eklenmedi.</div>';
    if (!$rapor) return;

    if ($rapor['hatalar']) {
        echo '<div class="note e" role="alert" style="margin-top:6px">Dosya kaydedilemez.<br>' . implode('<br>', array_map('h', $rapor['hatalar'])) . '</div>';
        return;
    }
    echo '<div class="note w" style="margin-top:8px"><b>Önizleme</b> · henüz kaydedilmedi</div>'
       . '<table><tr><th>Parametre</th><th>Dosyadaki değer</th><th>Kaydedilecek</th></tr>';
    foreach ($rapor['satirlar'] as [$ad, $deger, $islem]) {
        echo '<tr><td>' . h($ad) . '</td><td>' . h($deger) . '</td><td>' . h($islem) . '</td></tr>';
    }
    echo '</table><div class="sm">Sınır değerleri: ' . h(RAPOR_KAYNAK) . '</div>'
       . '<div style="display:flex;gap:6px;margin-top:6px">';
    foreach (['kaydet' => ['btn', 'Onayla ve kaydet'], 'vazgec' => ['btn g', 'Vazgeç']] as $islem => [$sinif, $etiket]) {
        echo '<form method="post" action="toprak_yukle.php">' . $gizli . '<input type="hidden" name="islem" value="' . $islem . '">'
           . '<button class="' . $sinif . '" type="submit" style="cursor:pointer">' . $etiket . '</button></form>';
    }
    
    echo '</div>';
}

function toprak_kartlari(array $parsel): void
{
    $pid = (int) $parsel['parsel_id'];
    $gecmis = toprak_gecmisi($pid);
    $hata = ['tarih' => 'Ölçüm tarihi geçersiz.', 'ph' => 'pH 0 ile 14 arasında olmalı.', 'nem' => 'Nem 0 ile 100 arasında olmalı.',
             'bos' => 'En az bir ölçüm değeri girin.', 'yontem' => 'Yöntem geçersiz.', 'deger' => 'Tuz ya da fosfor değeri geçersiz.'];

    echo '<div class="row" style="grid-template-columns:1fr 1.1fr"><div class="card"><h2>Toprak ölçümü ekle</h2>';
    echo '<form class="f" method="post" action="toprak_ekle.php"><input type="hidden" name="parsel_id" value="' . $pid . '">';
    echo '<div class="g2"><div><label for="yontem">Yöntem</label><select class="in" id="yontem" name="yontem" style="width:100%">'
       . '<option>Laboratuvar</option><option>Tahmini</option></select></div>'
       . '<div><label for="tarih">Ölçüm tarihi</label><input class="in" type="date" id="tarih" name="olcum_tarihi" value="' . date('Y-m-d') . '" max="' . date('Y-m-d') . '" required style="width:100%"></div></div>';
    echo '<div class="g2"><div><label for="ph">pH (0–14)</label><input class="in" id="ph" name="ph" inputmode="decimal" style="width:100%"></div>'
       . '<div><label for="nem">Nem %</label><input class="in" id="nem" name="nem" inputmode="decimal" style="width:100%"></div></div>';
    echo '<div class="g2">';
    foreach (['tuz' => 'Tuz', 'fosfor' => 'Fosfor'] as $ad => $etiket) {
        echo '<div><label for="' . $ad . '">' . $etiket . '</label><select class="in" id="' . $ad . '" name="' . $ad . '" style="width:100%">'
           . '<option value="">—</option><option>Düşük</option><option>Orta</option><option>Yüksek</option></select></div>';
    }
    echo '</div><button class="btn" type="submit" style="text-align:center;cursor:pointer">Ölçümü kaydet</button>';
    echo '<div class="sm" id="tahmin-not" style="margin-top:6px">Tahmini değerler getiriliyor…</div>';
    echo '<script>(function(){var n=document.getElementById("tahmin-not");'
       . 'fetch("toprak_tahmin.php?parsel_id=' . $pid . '").then(function(r){return r.json()}).then(function(d){'
       . 'var s=[];if(d.ph!==null&&!ph.value){ph.value=String(d.ph).replace(".",",");s.push("pH "+d.ph+" (SoilGrids)")}'
       . 'if(d.nem!==null&&!nem.value){nem.value=d.nem;s.push("nem %"+d.nem+" (Open-Meteo, son 30 gün)")}'
       . 'if(s.length)yontem.value="Tahmini";'
       . 'if(d.yeni&&!sessionStorage.getItem("tyenile"+' . $pid . ')){sessionStorage.setItem("tyenile"+' . $pid . ',"1");location.reload();return}'
       . 'n.textContent=(s.length?"Tahmini olarak dolduruldu: "+s.join(", ")+". Değerleri düzeltebilir veya kendi ölçümünüzü yazabilirsiniz. ":"")+(d.notlar||[]).join(" ")'
       . '}).catch(function(){n.textContent="Tahmini değerler getirilemedi; elle girin."})})();</script>';
    if (isset($_GET['hata'])) {
        echo '<div class="note e" role="alert">' . h($hata[$_GET['hata']] ?? 'Ölçüm kaydedilemedi.') . '</div>';
    } elseif (isset($_GET['tamam'])) {
        echo '<div class="note ok">Ölçüm kaydedildi.</div>';
    }
    echo '</form>';
    rapor_yukleme($pid);
    echo '<h2 style="margin-top:10px">Ölçüm geçmişi</h2>';

    if (!$gecmis) {
        echo '<div class="sm">Henüz ölçüm girilmedi.</div>';
    } else {
        echo '<table><tr><th>Tarih</th><th>Yöntem</th><th class="num">pH</th><th class="num">Nem</th><th>Tuz</th><th>Fosfor</th></tr>';
        foreach ($gecmis as $r) {
            echo '<tr><td>' . h(tarih_tr($r['olcum_tarihi'])) . '</td>'
               . '<td><span class="chip ' . ($r['yontem'] === 'Tahmini' ? 'w' : '') . '">' . h($r['yontem']) . '</span></td>'
               . '<td class="num">' . ondalik($r['ph'] === null ? null : (float) $r['ph'], 1) . '</td>'
               . '<td class="num">' . ondalik($r['nem'] === null ? null : (float) $r['nem'], 0) . '</td>'
               . '<td>' . h($r['tuz'] ?? '-') . '</td><td>' . h($r['fosfor'] ?? '-') . '</td></tr>';
        }
        echo '</table>';
    }
    echo '</div>';

    // münavebe uyarısı; ürün sıralaması oneri.php'dedir
    echo '</div><div class="card"><h2>Münavebe</h2>';
    // bu parseldeki en son kayıtlı ekim
    $st = db()->prepare(
        'SELECT e.sezon_yil, u.ad, u.kategori FROM EKIM e JOIN URUN u ON u.urun_id = e.urun_id
          WHERE e.parsel_id = :p AND e.durum <> \'İptal\' ORDER BY e.sezon_yil DESC, e.ekim_id DESC LIMIT 1'
    );
    $st->execute([':p' => $pid]);
    if ($e = $st->fetch()) {
        echo '<div class="note w" style="margin-top:8px"><b>Münavebe:</b> son kayıtlı ekim (' . (int) $e['sezon_yil'] . ') '
           . h($e['ad']) . ' (' . h($e['kategori']) . '); aynı kategoriden ürün seçiyorsanız ürün sırasını değiştirmek düşünülebilir.</div>';
    } else {
        echo '<div class="sm">Bu parselde henüz ekim kaydı yok.</div>';
    }
    echo '</div></div>';
}
