<?php
// Danışman paneli (M4): paylaşılan parselin salt okunur özeti ve notlar
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';
require_once __DIR__ . '/olcum.php';
require_once __DIR__ . '/paylasim.php';

$k = rol_gerekli('Danışman');
$liste = paylasilan_parseller(db(), $k['id']);

// ?id= verilmişse yalnızca paylaşım listesindeki parsel açılır
$secili = $liste[0] ?? null;
if (isset($_GET['id'])) {
    $secili = null;
    foreach ($liste as $p) {
        if ((string) $p['parsel_id'] === (string) $_GET['id']) $secili = $p;
    }
    if ($secili === null) http_response_code(403);
}

$olcum = $uygun = $ndvi = null;
$ekimler = [];
if ($secili !== null) {
    $pid = (int) $secili['parsel_id'];
    $olcum = toprak_gecmisi($pid)[0] ?? null;
    if ($olcum) {
        $uygun = [];
        foreach (db()->query('SELECT * FROM URUN ORDER BY ad')->fetchAll() as $u) {
            $uygun[$u['ad']] = urun_puanla($u, $olcum)[0];
        }
        arsort($uygun);
    }
    $seri = ndvi_seri($pid);
    $ndvi = $seri ? end($seri) : null;

    // Tahminde kullanılan verim ve fiyatın kaynağı v_ekim_kar ile aynı kuralla (en son yıl / tarih) bulunur
    $st = db()->prepare(
        'SELECT v.*,
                (SELECT ks.ad FROM VERIM x JOIN KAYNAK ks ON ks.kaynak_id = x.kaynak_id
                  WHERE x.urun_id = e.urun_id AND x.il = p.il ORDER BY x.yil DESC LIMIT 1) AS verim_kaynak,
                (SELECT ks.ad FROM FIYAT f JOIN KAYNAK ks ON ks.kaynak_id = f.kaynak_id
                  WHERE f.urun_id = e.urun_id ORDER BY f.tarih DESC LIMIT 1) AS fiyat_kaynak
           FROM v_ekim_kar v
           JOIN EKIM e ON e.ekim_id = v.ekim_id
           JOIN PARSEL p ON p.parsel_id = e.parsel_id
          WHERE e.parsel_id = ? ORDER BY v.sezon_yil DESC, v.ekim_id DESC'
    );
    $st->execute([$pid]);
    $ekimler = $st->fetchAll();
}

$tl = fn($v): string => sayi($v === null ? null : (float) $v, 0);
$konum = fn(array $p): string => trim(($p['il'] ?? '') . ' / ' . ($p['ilce'] ?? ''), ' /');
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="simge.svg">
<title><?= h(UYGULAMA_ADI) ?> · Danışman Paneli</title>
<link rel="stylesheet" href="../prototip/assets/stil.css">
<link rel="stylesheet" href="tam-ekran.css">
</head>
<body>
<div class="app">
<?php yan_menu($k, 'danisman'); ?>
<div class="main"><?php ust_bar($k, 'Danışman Paneli'); ?>
<div class="body"><div class="row" style="grid-template-columns:.85fr 1.6fr;align-items:start">

<div class="card"><h2>Bana paylaşılan</h2>
<?php if (!$liste): ?><div class="sm">Henüz sizinle paylaşılan parsel yok.</div><?php endif; ?>
<?php foreach ($liste as $p): $on = $secili !== null && $p['parsel_id'] === $secili['parsel_id']; ?>
<a href="danisman.php?id=<?= (int) $p['parsel_id'] ?>" style="display:block;text-decoration:none;color:inherit;padding:7px 8px;border-radius:7px;margin-bottom:6px;border:1px solid var(--<?= $on ? 'yesil' : 'cizgi' ?>);background:<?= $on ? 'var(--acik)' : '#fff' ?>">
  <b><?= h($p['ad']) ?></b><br><span class="sm"><?= h($p['sahibi']) ?> · <?= h(tarih_tr($p['paylasim_tarihi'])) ?></span></a>
<?php endforeach; ?></div>

<div style="display:grid;gap:16px;min-width:0">
<?php if ($secili === null): ?>
  <?php if (isset($_GET['id'])): ?><div class="note e" role="alert">Bu parsele erişim yetkiniz yok.</div>
  <?php else: ?><div class="card"><div class="sm">Çiftçi bir parsel paylaştığında özeti burada görünür.</div></div><?php endif; ?>
<?php else: ?>
  <?php parsel_harita($secili); ?>
  <div class="card"><h2>Parsel özeti (salt okunur)</h2>
  <table>
    <tr><td class="sm">Parsel</td><td><b><?= h($secili['ad']) ?></b> · <?= h($secili['sahibi']) ?></td></tr>
    <tr><td class="sm">Alan</td><td><b><?= sayi((float) $secili['alan_da']) ?> dönüm<?= $konum($secili) !== '' ? ' · ' . h($konum($secili)) : '' ?></b></td></tr>
    <tr><td class="sm">Son ölçüm</td><td><?php if ($olcum): ?><b>pH <?= ondalik($olcum['ph'] === null ? null : (float) $olcum['ph'], 1) ?> · nem %<?= ondalik($olcum['nem'] === null ? null : (float) $olcum['nem'], 0) ?> · tuz <?= h($olcum['tuz'] ?? '—') ?> · fosfor <?= h($olcum['fosfor'] ?? '—') ?></b>
      <div class="sm"><?= h($olcum['yontem']) ?> · <?= h(tarih_tr($olcum['olcum_tarihi'])) ?></div><?php else: ?>—<?php endif; ?></td></tr>
    <tr><td class="sm">Son NDVI</td><td><?php if ($ndvi): ?><b><?= ondalik((float) $ndvi['ort_ndvi']) ?></b> (<?= h(tarih_tr($ndvi['goruntu_tarihi'])) ?>)
      <div class="sm">Kaynak: <?= h($ndvi['kaynak']) ?></div><?php else: ?>—<?php endif; ?></td></tr>
    <tr><td class="sm">Ürün uygunluğu</td><td><?php if ($uygun): ?><b><?= h(implode(' · ', array_map(fn($ad, $p) => "$ad %$p", array_keys($uygun), $uygun))) ?></b>
      <div class="sm">Kaynak: FAO BEFS RA kataloğu</div><?php else: ?>Toprak ölçümü yok.<?php endif; ?></td></tr>
  </table></div>

  <div class="card"><h2>Ekim, gider ve kâr (TL, parsel toplamı)</h2>
  <?php if (!$ekimler): ?><div class="sm">Ekim kaydı yok.</div><?php else: ?>
  <table><tr><th>Sezon</th><th>Ürün</th><th>Durum</th><th class="num">Gider</th><th class="num">Tahmini kâr</th><th class="num">Gerç. kâr</th></tr>
  <?php foreach ($ekimler as $e): ?>
    <tr><td><?= (int) $e['sezon_yil'] ?></td><td><b><?= h($e['urun']) ?></b></td><td><?= h($e['durum']) ?></td>
        <td class="num"><?= $tl($e['toplam_gider_tl']) ?></td><td class="num"><?= $tl($e['tahmini_kar_tl']) ?></td><td class="num"><?= $tl($e['gerceklesen_kar_tl']) ?></td></tr>
  <?php endforeach; ?></table>
  <?php $kaynak_adlari = array_unique(array_filter(array_merge(array_column($ekimler, 'verim_kaynak'), array_column($ekimler, 'fiyat_kaynak')))); ?>
  <?php if ($kaynak_adlari): ?><div class="sm">Tahmin kaynakları: <?= h(implode(', ', $kaynak_adlari)) ?></div><?php endif; ?>
  <div class="sm">Tahminler garanti değildir.</div>
  <?php endif; ?></div>

  <div class="card"><h2>Danışman notlarım</h2>
  <?php not_listesi(parsel_notlari(db(), (int) $secili['parsel_id'], $k['id']), false); ?>
  <form class="f" method="post" action="not_ekle.php" style="margin-top:8px">
    <input type="hidden" name="parsel_id" value="<?= (int) $secili['parsel_id'] ?>">
    <div><label for="metin">Yeni not</label><textarea class="in" id="metin" name="metin" rows="3" maxlength="<?= NOT_AZAMI ?>" required style="width:100%"></textarea></div>
    <button class="btn" type="submit" style="cursor:pointer;justify-self:start">Not ekle</button>
    <?php if (isset($_GET['hata'])): ?><div class="note e" role="alert">Not boş olamaz ve en çok <?= NOT_AZAMI ?> karakter olabilir.</div><?php endif; ?>
  </form></div>
<?php endif; ?>
</div>
</div></div></div></div></body></html>
