<?php
// Raporlar: parsel raporu bağlantısı ve sezon gider–kâr raporu (filtre, yazdırma, CSV)
declare(strict_types=1);
require_once __DIR__ . '/rapor_ortak.php';
require_once __DIR__ . '/paylasim.php';

$k = rol_gerekli('Çiftçi');
$parsel = parsel_sec($k);
$pid = (int) $parsel['parsel_id'];
$f = rapor_filtresi();
$satirlar = rapor_satirlari($k, $f);
if (isset($_GET['csv'])) rapor_csv($satirlar);   // çıktı başlamadan önce

$parseller = parsel_listesi($k);
$st = db()->prepare('SELECT DISTINCT e.sezon_yil FROM EKIM e JOIN PARSEL p ON p.parsel_id = e.parsel_id WHERE p.kullanici_id = :k ORDER BY 1 DESC');
$st->execute([':k' => $k['id']]);
$sezonlar = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
$urunler = db()->query('SELECT urun_id, ad FROM URUN ORDER BY ad')->fetchAll();

$csv_adresi = 'raporlar.php?' . http_build_query(['id' => $pid] + array_filter($f, fn($v) => $v !== null) + ['csv' => 1]);
$secenek = fn(int $deger, string $etiket, ?int $secili): string =>
    '<option value="' . $deger . '"' . ($deger === $secili ? ' selected' : '') . '>' . h($etiket) . '</option>';
$hucre = fn($v): string => $v === null ? '—' : sayi((float) $v, 0);
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="simge.svg">
<title><?= h(UYGULAMA_ADI) ?> · Raporlar</title>
<link rel="stylesheet" href="../prototip/assets/stil.css">
<link rel="stylesheet" href="tam-ekran.css">
<style>@media print { .side, .top form, .yazdirma-disi { display: none !important } body { background: #fff } }</style>
</head>
<body>
<div class="app">
<?php yan_menu($k, 'raporlar', $parsel); ?>
<div class="main"><?php ust_bar($k, 'Raporlar'); ?>
<div class="body">
  <div class="card yazdirma-disi"><h2>Parsel raporu</h2>
    <div class="sm" style="margin-bottom:6px"><?= h($parsel['ad']) ?>: toprak ölçümü, ürün puanı, uydu verisi, ekim ve kâr tek sayfada.</div>
    <a class="btn s" href="parsel_raporu.php?id=<?= $pid ?>">Parsel raporunu aç</a>
  </div>

  <div class="yazdirma-disi"><?php paylasim_karti($parsel); ?></div>

  <div class="card yazdirma-disi" style="padding:8px 12px">
    <form method="get" action="raporlar.php" class="f">
      <input type="hidden" name="id" value="<?= $pid ?>">
      <div class="g3" style="grid-template-columns:1fr 1fr 1fr .8fr;align-items:end">
        <div><label for="sezon">Sezon</label><select class="in" id="sezon" name="sezon" style="width:100%"><option value="">Tümü</option>
          <?php foreach ($sezonlar as $s) echo $secenek($s, (string) $s, $f['sezon']); ?></select></div>
        <div><label for="urun">Ürün</label><select class="in" id="urun" name="urun" style="width:100%"><option value="">Tümü</option>
          <?php foreach ($urunler as $u) echo $secenek((int) $u['urun_id'], $u['ad'], $f['urun']); ?></select></div>
        <div><label for="parsel">Parsel</label><select class="in" id="parsel" name="parsel" style="width:100%"><option value="">Tümü</option>
          <?php foreach ($parseller as $p) echo $secenek((int) $p['parsel_id'], $p['ad'], $f['parsel']); ?></select></div>
        <button class="btn" type="submit" style="cursor:pointer">Filtrele</button>
      </div>
    </form>
  </div>

  <div class="card"><h2>Sezon gider–kâr raporu</h2>
    <div class="sm" style="margin-bottom:6px"><?= h($k['ad']) ?> · <?= date('d.m.Y') ?> · Sezon: <?= $f['sezon'] ?? 'tümü' ?></div>
    <?php if (!$satirlar): ?><p class="sm">Bu filtreye uyan ekim yok.</p><?php else: ?>
    <table><tr><th>Parsel</th><th>Ürün / sezon</th><th class="num">Alan (da)</th><th class="num">Gider (TL)</th><th class="num">Tahmini gelir</th><th class="num">Tahmini kâr</th><th class="num">Gerç. kâr</th></tr>
    <?php foreach ($satirlar as $r): ?>
      <tr><td><?= h($r['parsel']) ?></td><td><?= h($r['urun']) ?> <?= (int) $r['sezon_yil'] ?></td><td class="num"><?= sayi((float) $r['alan_da']) ?></td>
        <td class="num"><?= $hucre($r['toplam_gider_tl']) ?></td><td class="num"><?= $hucre($r['tahmini_gelir_tl']) ?></td>
        <td class="num"><?= $hucre($r['tahmini_kar_tl']) ?></td><td class="num"><b><?= $hucre($r['gerceklesen_kar_tl']) ?></b></td></tr>
    <?php endforeach; ?>
      <tr><td><b>Toplam</b></td><td></td><td class="num"><b><?= sayi((float) array_sum(array_column($satirlar, 'alan_da'))) ?></b></td>
        <td class="num"><b><?= $hucre(rapor_toplami($satirlar, 'toplam_gider_tl')) ?></b></td><td class="num"><b><?= $hucre(rapor_toplami($satirlar, 'tahmini_gelir_tl')) ?></b></td>
        <td class="num"><b><?= $hucre(rapor_toplami($satirlar, 'tahmini_kar_tl')) ?></b></td><td class="num"><b><?= $hucre(rapor_toplami($satirlar, 'gerceklesen_kar_tl')) ?></b></td></tr>
    </table>
    <div class="sm" style="margin-top:6px">— : veri yok ya da gider girilmedi. Toplamlar yalnızca değeri olan satırları kapsar, bu yüzden sütunlar farklı sayıda satırdan oluşabilir. Tahminler garanti değildir (TÜİK verimi, TMO fiyatı).</div>
    <div class="yazdirma-disi" style="margin-top:7px"><button class="btn s" type="button" onclick="window.print()" style="cursor:pointer">Yazdır</button>
      <a class="btn s g" href="<?= h($csv_adresi) ?>">CSV indir</a></div>
    <?php endif; ?>
  </div>
</div></div></div></body></html>
