<?php
// detay-uydu: prototip/detay-uydu.html dosyasından dönüştürüldü 
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';
require_once __DIR__ . '/olcum.php';
require_once __DIR__ . '/hava.php';

$k = rol_gerekli('Çiftçi');
$parsel = parsel_sec($k);
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="simge.svg">
<title>Akıllı Tarım · Uydu ve Hava</title>
<link rel="stylesheet" href="../prototip/assets/stil.css">
<link rel="stylesheet" href="tam-ekran.css">
</head>
<body class="">
<div class="app">
<?php yan_menu($k, 'detay-uydu', $parsel); ?>
<div class="main"><?php ust_bar($k, $parsel['ad'] . ': Uydu ve Hava'); ?>
<div class="body"><?php parsel_harita($parsel); ?><?php ndvi_kartlari($parsel); ?>
<div class="card" style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
  <form method="post" action="ndvi_guncelle.php" onsubmit="var b=this.querySelector('button');b.disabled=true;b.textContent='Uydu görüntüsü işleniyor…'">
    <input type="hidden" name="parsel_id" value="<?= (int) $parsel['parsel_id'] ?>"><button class="btn" type="submit">Uydu verisini güncelle</button></form>
  <span class="sm">Sentinel-2 görüntüsünden parsel NDVI’si hesaplanır; 1 dakika kadar sürebilir.</span>
  <?php $n = $_GET['ndvi'] ?? ''; if ($n === 'tamam'): ?><div class="note ok">Uydu verisi güncellendi.</div>
  <?php elseif ($n === 'veri'): ?><div class="note w">Görüntü alınamadı ya da hepsi bulutlu; kayıtlı veri gösteriliyor.</div>
  <?php elseif ($n === 'python'): ?><div class="note e">Python servisi çalıştırılamadı (python ve rasterio kurulu olmalı).</div><?php endif; ?>
</div>
<?php hava_kartlari($parsel); ?>
</div></div></div>
</body></html>
