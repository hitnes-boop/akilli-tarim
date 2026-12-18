<?php
// detay-toprak: prototip/detay-toprak.html dosyasından dönüştürüldü 
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';
require_once __DIR__ . '/oneri.php';

$k = rol_gerekli('Çiftçi');
$parsel = parsel_sec($k);
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="simge.svg">
<title>Akıllı Tarım · Toprak ve Öneri</title>
<link rel="stylesheet" href="../prototip/assets/stil.css">
<link rel="stylesheet" href="tam-ekran.css">
</head>
<body class="">
<div class="app">
<?php yan_menu($k, 'detay-toprak', $parsel); ?>
<div class="main"><?php ust_bar($k, $parsel['ad'] . ': Toprak ve Öneri'); ?>
<div class="body"><?php parsel_harita($parsel); ?><div class="card" style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
  <form method="post" action="toprak_servisi.php"><input type="hidden" name="parsel_id" value="<?= (int) $parsel['parsel_id'] ?>">
    <button class="btn" type="submit">Tahmini pH getir (SoilGrids)</button></form>
  <span class="sm">Laboratuvar ölçümü yoksa tahmin olarak kaydedilir.</span>
  <?php $sv = $_GET['servis'] ?? ''; $ph = is_numeric($_GET['ph'] ?? null) ? number_format((float) $_GET['ph'], 1, ',', '') : '';
  if ($sv === 'tamam'): ?><div class="note ok">Tahmini pH <?= h($ph) ?> kaydedildi.</div>
  <?php elseif ($sv === 'onbellek'): ?><div class="note w">SoilGrids şu an yanıt vermiyor; bu parselin son SoilGrids değeri olan pH <?= h($ph) ?> tahmin olarak kaydedildi.</div>
  <?php elseif ($sv === 'lab'): ?><div class="note w">SoilGrids tahmini pH <?= h($ph) ?>. Laboratuvar ölçümünüz olduğu için kaydedilmedi.</div>
  <?php elseif ($sv === 'bos'): ?><div class="note w">Bu konum için SoilGrids tahmini yok.</div>
  <?php elseif ($sv === 'hata'): ?><div class="note e">SoilGrids şu an hizmet vermiyor. Bu dış servisin geçici sorunudur; bir süre sonra tekrar deneyin veya pH değerini aşağıdaki formdan elle girin.</div><?php endif; ?>
</div>
<?php toprak_kartlari($parsel); oneri_karti($parsel); ?>
</div></div></div>
</body></html>