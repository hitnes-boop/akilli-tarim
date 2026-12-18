<?php
// Veri kaynakları (M4): kaynak durumu, tohum kartları ve CSV içe aktarma
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';
require_once __DIR__ . '/olcum.php';
require_once __DIR__ . '/csv_aktar.php';

$k = rol_gerekli('Yönetici');

// Yalnızca http(s) adresleri bağlantı yapılır
function kaynak_bagi(string $ad, ?string $url): string
{
    return preg_match('#^https?://#i', (string) $url)
        ? '<a href="' . h($url) . '" target="_blank" rel="noopener">' . h($ad) . '</a>'
        : h($ad);
}

$kaynaklar = db()->query('SELECT * FROM KAYNAK ORDER BY kaynak_id')->fetchAll();
$tohumlar = db()->query(
    'SELECT t.ad, t.bolge, t.aciklama, k.ad AS kaynak, k.url
       FROM TOHUM_CESIDI t JOIN KAYNAK k ON k.kaynak_id = t.kaynak_id ORDER BY t.ad'
)->fetchAll();

$sonuc = $_SESSION['csv_sonuc'] ?? null;
unset($_SESSION['csv_sonuc']); // yükleme sonucu bir kez gösterilir
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="simge.svg">
<title><?= h(UYGULAMA_ADI) ?> · Veri Kaynakları</title>
<link rel="stylesheet" href="../prototip/assets/stil.css">
<link rel="stylesheet" href="tam-ekran.css">
</head>
<body>
<div class="app">
<?php yan_menu($k, 'kaynaklar'); ?>
<div class="main"><?php ust_bar($k, 'Veriler Nereden Geliyor?'); ?>
<div class="body">

<div class="card"><h2>Kaynakların durumu</h2>
<table><tr><th>Kaynak</th><th>Tür</th><th>Durum</th><th>Son başarı</th></tr>
<?php foreach ($kaynaklar as $s): ?>
<tr><td><?= kaynak_bagi($s['ad'], $s['url']) ?></td>
    <td class="sm"><?= h($s['tur']) ?></td>
    <td><span class="chip <?= ['Erişilemiyor' => 'e', 'Önbellekte' => 'w'][$s['durum']] ?? '' ?>"><?= h($s['durum']) ?></span></td>
    <td class="sm"><?= h(tarih_tr($s['son_basari'])) ?></td></tr>
<?php endforeach; ?>
</table></div>

<div class="card"><h2>Ata tohumu kartları (kaynaklı)</h2>
<?php if (!$tohumlar): ?><div class="sm">Henüz tohum kartı yok.</div><?php else: ?>
<div class="row" style="grid-template-columns:repeat(auto-fit,minmax(240px,1fr))">
<?php foreach ($tohumlar as $t): ?>
<div style="border:1px solid var(--cizgi);border-radius:8px;padding:10px 12px;background:#fff">
  <b><?= h($t['ad']) ?></b>
  <div class="sm"><?= h($t['bolge']) ?></div>
  <p style="margin:6px 0"><?= h($t['aciklama']) ?></p>
  <div class="sm">Kaynak: <?= kaynak_bagi($t['kaynak'], $t['url']) ?></div>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?></div>

<div class="card" id="csv"><h2>CSV içe aktarma</h2>
<form class="f" method="post" action="csv_ice_aktar.php" enctype="multipart/form-data">
  <div class="g3">
    <div><label for="kaynak_id">Kaynak</label><select class="in" id="kaynak_id" name="kaynak_id" required style="width:100%">
      <?php foreach ($kaynaklar as $s): if (!isset(CSV_BASLIK[$s['tur']])) continue; ?>
      <option value="<?= (int) $s['kaynak_id'] ?>"><?= h($s['tur'] . ': ' . $s['ad']) ?></option>
      <?php endforeach; ?></select></div>
    <div><label for="kaynak_tarihi">Kaynak tarihi</label><input class="in" type="date" id="kaynak_tarihi" name="kaynak_tarihi" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required style="width:100%"></div>
    <div><label for="dosya">Dosya (UTF-8, virgül ayraçlı)</label><input class="in" type="file" id="dosya" name="dosya" accept=".csv,text/csv" required style="width:100%"></div>
  </div>
  <div class="sm"><?php foreach (CSV_BASLIK as $tur => $sutunlar): ?><?= h($tur) ?>: <code><?= h(implode(',', $sutunlar)) ?></code><br><?php endforeach; ?></div>
  <button class="btn" type="submit" style="cursor:pointer;justify-self:start">İçe aktar</button>
  <?php if (isset($sonuc['hata'])): ?>
    <div class="note e" role="alert">İçe aktarılmadı. <?= h($sonuc['hata']) ?></div>
  <?php elseif ($sonuc !== null): ?>
    <div class="note <?= $sonuc['reddedilen'] ? 'w' : 'ok' ?>" role="status">
      <?= (int) $sonuc['eklenen'] ?> satır eklendi, <?= (int) $sonuc['guncellenen'] ?> satır güncellendi, <?= count($sonuc['reddedilen']) ?> satır reddedildi.
      <?php foreach (array_slice($sonuc['reddedilen'], 0, 10) as $neden): ?><br><?= h($neden) ?><?php endforeach; ?>
    </div>
  <?php endif; ?>
</form></div>

</div></div></div></body></html>
