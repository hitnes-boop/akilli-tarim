<?php
// Ata tohumu kartları (her rol görür)
declare(strict_types=1);
require_once __DIR__ . '/olcum.php';

$k = giris_gerekli();
$tohumlar = db()->query(
    'SELECT t.ad, t.bolge, t.aciklama, u.ad AS urun, k.ad AS kaynak, k.url
       FROM TOHUM_CESIDI t JOIN URUN u ON u.urun_id = t.urun_id JOIN KAYNAK k ON k.kaynak_id = t.kaynak_id ORDER BY t.ad'
)->fetchAll();
$guvenli = fn(string $u): bool => str_starts_with($u, 'https://');

?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="simge.svg">
<title><?= h(UYGULAMA_ADI) ?> · Ata Tohumları</title>
<link rel="stylesheet" href="../prototip/assets/stil.css">
<link rel="stylesheet" href="tam-ekran.css">
</head>
<body>
<div class="app">
<?php yan_menu($k, 'tohumlar'); ?>
<div class="main"><?php ust_bar($k, 'Ata Tohumları'); ?>
<div class="body">
  <div class="card"><h2>Ata tohumu kartları</h2>
    <div class="row" style="grid-template-columns:repeat(3,1fr)">
    <?php foreach ($tohumlar as $t): ?>
      <div style="border:1px solid var(--cizgi);border-radius:12px;padding:14px 16px">
        <h3><?= h($t['ad']) ?></h3><div class="sm"><?= h($t['urun']) ?> · <?= h($t['bolge'] ?? '—') ?></div>
        <p style="margin:8px 0;font-size:13.5px"><?= h($t['aciklama']) ?></p>
        <div class="sm">Kaynak: <?php if ($guvenli($t['url'])): ?><a href="<?= h($t['url']) ?>" target="_blank" rel="noopener" style="text-decoration:underline"><?= h($t['kaynak']) ?></a><?php else: ?><?= h($t['kaynak']) ?><?php endif; ?></div>
      </div>
    <?php endforeach; ?>
    </div>
  </div>
</div></div></div></body></html>
