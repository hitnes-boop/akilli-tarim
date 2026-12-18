<?php
// Yazdırılabilir parsel raporu (?id=)
declare(strict_types=1);
require_once __DIR__ . '/rapor_ortak.php';
require_once __DIR__ . '/olcum.php';

$k = rol_gerekli('Çiftçi');
$parsel = parsel_sec($k);            // başkasının parseli → panel
$pid = (int) $parsel['parsel_id'];

$toprak = toprak_gecmisi($pid)[0] ?? null;
$ndvi_seri = ndvi_seri($pid);
$ndvi = $ndvi_seri ? end($ndvi_seri) : null;
$ekimler = rapor_satirlari($k, ['sezon' => null, 'urun' => null, 'parsel' => $pid]);

$puanlar = [];
if ($toprak) {
    foreach (db()->query('SELECT * FROM URUN ORDER BY ad')->fetchAll() as $u) {
        [$puan, $not] = urun_puanla($u, $toprak);
        $puanlar[] = ['ad' => $u['ad'], 'puan' => $puan, 'not' => $not];
    }
    usort($puanlar, fn($a, $b) => $b['puan'] <=> $a['puan']);
}
$kaynaklar = db()->query("SELECT ad, url FROM KAYNAK WHERE tur IN ('Fiyat','Verim','Gereksinim','Uydu') ORDER BY kaynak_id")->fetchAll();
$hucre = fn($v): string => $v === null ? '—' : sayi((float) $v, 0);
$konum = trim(($parsel['il'] ?? '') . ' / ' . ($parsel['ilce'] ?? ''), ' /');
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="simge.svg">
<title>Parsel raporu · <?= h($parsel['ad']) ?></title>
<link rel="stylesheet" href="../prototip/assets/stil.css">
<link rel="stylesheet" href="tam-ekran.css">
<style>
  html, body { height: auto; overflow: auto }
  .rapor { max-width: 820px; margin: 16px auto; padding: 0 12px; display: grid; gap: 10px }
  @media print { .yazdirma-disi { display: none !important } body { background: #fff } .card { break-inside: avoid } }
</style>
</head>
<body><div class="rapor">
  <div class="yazdirma-disi"><a class="btn s g" href="raporlar.php?id=<?= $pid ?>">← Raporlar</a>
    <button class="btn s" type="button" onclick="window.print()" style="cursor:pointer">Yazdır / PDF kaydet</button></div>

  <div class="card"><h2><?= h(UYGULAMA_ADI) ?>: Parsel raporu</h2>
    <table>
      <tr><td>Parsel</td><td><b><?= h($parsel['ad']) ?></b></td></tr>
      <tr><td>İl / ilçe</td><td><?= h($konum !== '' ? $konum : '—') ?></td></tr>
      <tr><td>Alan</td><td><?= sayi((float) $parsel['alan_da']) ?> dönüm</td></tr>
      <tr><td>Sahibi</td><td><?= h($k['ad']) ?></td></tr>
      <tr><td>Rapor tarihi</td><td><?= date('d.m.Y') ?></td></tr>
    </table></div>

  <div class="card"><h2>Son toprak ölçümü</h2>
    <?php if (!$toprak): ?><div class="bos">Bu parsel için toprak ölçümü girilmemiş.<a class="btn s yazdirma-disi" href="detay-toprak.php?id=<?= $pid ?>">Ölçüm gir</a></div><?php else: ?>
    <table><tr><th>Tarih</th><th>Yöntem</th><th class="num">pH</th><th class="num">Nem %</th><th>Tuz</th><th>Fosfor</th></tr>
      <tr><td><?= h(tarih_tr($toprak['olcum_tarihi'])) ?></td><td><?= h($toprak['yontem']) ?></td>
        <td class="num"><?= ondalik($toprak['ph'] === null ? null : (float) $toprak['ph'], 1) ?></td>
        <td class="num"><?= ondalik($toprak['nem'] === null ? null : (float) $toprak['nem'], 0) ?></td>
        <td><?= h($toprak['tuz'] ?? '—') ?></td><td><?= h($toprak['fosfor'] ?? '—') ?></td></tr></table>
    <?php endif; ?></div>

  <div class="card"><h2>Ürün uygunluk puanı</h2>
    <?php if (!$puanlar): ?><div class="bos">Ürün puanı, toprak ölçümü girilince hesaplanır.</div><?php else: ?>
    <table><tr><th>Ürün</th><th class="num">Puan</th><th>Gerekçe</th></tr>
    <?php foreach ($puanlar as $p): ?><tr><td><?= h($p['ad']) ?></td><td class="num">%<?= (int) $p['puan'] ?></td><td><?= h($p['not'] ? implode('; ', $p['not']) : 'ceza yok') ?></td></tr><?php endforeach; ?>
    </table><?php endif; ?></div>

  <div class="card"><h2>Bitki örtüsü (NDVI)</h2>
    <?php if (!$ndvi): ?><div class="bos">Bu parsel için kayıtlı uydu verisi yok. Canlı uydu bağlantısı henüz eklenmedi.</div><?php else: ?>
    <p>Son değer <b><?= ondalik((float) $ndvi['ort_ndvi']) ?></b> (<?= h(ndvi_sinifi((float) $ndvi['ort_ndvi'])[1]) ?>) · görüntü <?= h(tarih_tr($ndvi['goruntu_tarihi'])) ?> · <?= h($ndvi['kaynak']) ?></p>
    <?php endif; ?></div>

  <div class="card"><h2>Ekim, gider ve kâr (TL)</h2>
    <?php if (!$ekimler): ?><div class="bos">Henüz ekim kaydı yok.<a class="btn s yazdirma-disi" href="ekim.php?id=<?= $pid ?>">Ekim kaydet</a></div><?php else: ?>
    <table><tr><th>Sezon</th><th>Ürün</th><th>Durum</th><th class="num">Gider</th><th class="num">Tahmini kâr</th><th class="num">Gerç. kâr</th></tr>
    <?php foreach ($ekimler as $e): ?><tr><td><?= (int) $e['sezon_yil'] ?></td><td><?= h($e['urun']) ?></td><td><?= h($e['durum']) ?></td>
      <td class="num"><?= $hucre($e['toplam_gider_tl']) ?></td><td class="num"><?= $hucre($e['tahmini_kar_tl']) ?></td><td class="num"><?= $hucre($e['gerceklesen_kar_tl']) ?></td></tr><?php endforeach; ?>
    </table><?php endif; ?></div>

  <div class="card"><h2>Kaynaklar</h2>
    <?php foreach ($kaynaklar as $s): ?><div class="sm">• <?php if (str_starts_with((string) $s['url'], 'http')): ?><a href="<?= h($s['url']) ?>" target="_blank" rel="noopener" style="text-decoration:underline"><?= h($s['ad']) ?></a><?php else: ?><?= h($s['ad']) ?><?php endif; ?></div><?php endforeach; ?>
    <div class="sm" style="margin-top:6px">Puan ve kâr hesapları tahmindir, garanti verilmez. Gübre dozu önerilmez.</div></div>
</div></body></html>
