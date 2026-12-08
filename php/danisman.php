<?php
// Danışman paneli: yalnızca kendisine paylaşılan parseller (salt okunur) ve notlar
declare(strict_types=1);
require_once __DIR__ . '/ekim_ortak.php';
require_once __DIR__ . '/olcum.php';

$k = rol_gerekli('Danışman');

$st = db()->prepare(
    'SELECT s.paylasim_id, s.paylasim_tarihi, p.parsel_id, p.ad, p.il, p.ilce, p.alan_da, u.ad AS sahip
       FROM PAYLASIM s
       JOIN PARSEL p ON p.parsel_id = s.parsel_id
       JOIN KULLANICI u ON u.kullanici_id = p.kullanici_id
      WHERE s.danisman_id = :d ORDER BY p.ad'
);
$st->execute([':d' => $k['id']]);
$paylasimlar = $st->fetchAll();

$istenen = filter_var($_GET['p'] ?? null, FILTER_VALIDATE_INT);
$secili = null;
foreach ($paylasimlar as $s) {
    if ($istenen === null || $istenen === false || (int) $s['paylasim_id'] === $istenen) { $secili = $s; break; }
}
$yetkisiz = is_int($istenen) && $secili === null;
if ($yetkisiz) http_response_code(403);

if ($secili) {
    $pid = (int) $secili['parsel_id'];
    $toprak = toprak_gecmisi($pid)[0] ?? null;
    $ndvi = ndvi_seri($pid);
    $ndvi = $ndvi ? end($ndvi) : null;
    $ekimler = ekim_listesi($pid);
    $puanlar = [];
    if ($toprak) {
        foreach (db()->query('SELECT * FROM URUN ORDER BY ad')->fetchAll() as $u) {
            $puanlar[$u['ad']] = urun_puanla($u, $toprak)[0];
        }
        arsort($puanlar);
    }
    $st = db()->prepare('SELECT metin, tarih FROM DANISMAN_NOTU WHERE paylasim_id = :i ORDER BY tarih DESC, not_id DESC');
    $st->execute([':i' => $secili['paylasim_id']]);
    $notlar = $st->fetchAll();
}
?>
<!doctype html><html lang="tr"><head><meta charset="utf-8"><title><?= h(UYGULAMA_ADI) ?> · Danışman</title><link rel="stylesheet" href="../prototip/assets/stil.css"><link rel="stylesheet" href="tam-ekran.css"></head><body><div class="app"><?php yan_menu($k, 'danisman'); ?>
<div class="main"><?php ust_bar($k, 'Danışman Paneli'); ?>
<div class="body">
<?php if ($yetkisiz): ?><div class="note e">Yetkisiz erişim: bu parsel sizinle paylaşılmamış.</div><?php endif; ?>
<div class="row" style="grid-template-columns:.85fr 1.6fr">
  <div class="card"><h2>Bana paylaşılan</h2>
    <?php if (!$paylasimlar): ?><div class="bos">Henüz sizinle paylaşılan parsel yok.</div><?php endif; ?>
    <?php foreach ($paylasimlar as $s): $on = $secili && $s['paylasim_id'] === $secili['paylasim_id']; ?>
      <a href="danisman.php?p=<?= (int) $s['paylasim_id'] ?>" style="display:block;padding:10px 12px;border-radius:10px;margin-bottom:8px;border:1px solid <?= $on ? 'var(--yesil);background:var(--acik)' : 'var(--cizgi)' ?>">
        <b><?= h($s['ad']) ?></b><br><span class="sm"><?= h($s['sahip']) ?> · <?= h(tarih_tr($s['paylasim_tarihi'])) ?></span></a>
    <?php endforeach; ?>
  </div>
  <div class="card"><h2>Parsel özeti (salt okunur)</h2>
    <?php if (!$secili): ?><div class="bos">Görüntülenecek parsel yok.</div><?php else: ?>
    <table>
      <tr><td>Parsel</td><td><b><?= h($secili['ad']) ?></b></td></tr>
      <tr><td>Alan ve konum</td><td><?= sayi((float) $secili['alan_da']) ?> dönüm · <?= h(trim($secili['il'] . ' / ' . $secili['ilce'], ' /')) ?></td></tr>
      <tr><td>Son ölçüm</td><td><?= $toprak ? 'pH ' . ondalik($toprak['ph'] === null ? null : (float) $toprak['ph'], 1) . ' · nem %' . ondalik($toprak['nem'] === null ? null : (float) $toprak['nem'], 0) . ' · tuz ' . h($toprak['tuz'] ?? '—') . ' · fosfor ' . h($toprak['fosfor'] ?? '—') . ' (' . h(tarih_tr($toprak['olcum_tarihi'])) . ')' : 'ölçüm yok' ?></td></tr>
      <tr><td>Son NDVI</td><td><?= $ndvi ? ondalik((float) $ndvi['ort_ndvi']) . ' (' . h(tarih_tr($ndvi['goruntu_tarihi'])) . ')' : 'veri yok' ?></td></tr>
      <tr><td>Ürün uygunluğu</td><td><?php $m = []; foreach ($puanlar as $ad => $p) $m[] = h($ad) . ' %' . $p; echo $m ? implode(' · ', $m) : 'ölçüm gerekli'; ?></td></tr>
    </table>
    <h3 style="margin:16px 0 8px">Ekim ve kâr</h3>
    <?php if (!$ekimler): ?><div class="bos">Ekim kaydı yok.</div><?php else: ?>
    <table><tr><th>Sezon</th><th>Ürün</th><th>Durum</th><th class="num">Tahmini kâr</th><th class="num">Gerç. kâr</th></tr>
    <?php foreach ($ekimler as $e): $g = (float) $e['toplam_gider_tl'] > 0; ?>
      <tr><td><?= (int) $e['sezon_yil'] ?></td><td><?= h($e['urun']) ?></td><td><?= h($e['durum']) ?></td>
        <td class="num"><?= $g && $e['tahmini_kar_tl'] !== null ? tl($e['tahmini_kar_tl']) : '—' ?></td>
        <td class="num"><?= $g && $e['gerceklesen_kar_tl'] !== null ? tl($e['gerceklesen_kar_tl']) : '—' ?></td></tr>
    <?php endforeach; ?></table><?php endif; ?>
    <h3 style="margin:16px 0 8px">Danışman notları</h3>
    <?php foreach ($notlar as $n): ?><div style="border:1px solid var(--cizgi);border-radius:10px;padding:8px 12px;margin-bottom:6px"><span class="sm"><?= h(tarih_tr($n['tarih'])) ?></span><br><?= nl2br(h($n['metin'])) ?></div><?php endforeach; ?>
    <form method="post" action="not_ekle.php" class="f" style="margin-top:8px">
      <input type="hidden" name="paylasim_id" value="<?= (int) $secili['paylasim_id'] ?>">
      <textarea class="in" name="metin" rows="2" maxlength="1000" required placeholder="Yeni not..." style="width:100%"></textarea>
      <button class="btn" type="submit" style="justify-self:start">Not ekle</button>
      <?php if (isset($_GET['tamam'])): ?><div class="note ok">Not eklendi.</div><?php elseif (isset($_GET['hata'])): ?><div class="note e">Not boş olamaz (en çok 1000 karakter).</div><?php endif; ?>
    </form>
    <?php endif; ?>
  </div>
</div></div></div></div></body></html>
