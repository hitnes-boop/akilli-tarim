<?php
// Ana Sayfa (Çiftçi): kullanıcının parselleri ve özet kartları
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';
require_once __DIR__ . '/hava.php';
require_once __DIR__ . '/gorev_ortak.php';

$k = rol_gerekli('Çiftçi');

// v_parsel_ozet'te kullanici_id yok; sahiplik PARSEL ile birleştirilerek süzülür
$st = db()->prepare(
    'SELECT o.* FROM v_parsel_ozet o
       JOIN PARSEL p ON p.parsel_id = o.parsel_id
      WHERE p.kullanici_id = :id
      ORDER BY o.parsel'
);
$st->execute([':id' => $k['id']]);
$parseller = $st->fetchAll();

$toplam_da = array_sum(array_column($parseller, 'alan_da'));


// Her parsel için sıradaki adım: toprak → ekim → gider → hasat → rapor (en güncel ekime göre)
$es = db()->prepare(
    'SELECT e.ekim_id, e.durum, (SELECT COUNT(*) FROM EKIM_GIDER g WHERE g.ekim_id = e.ekim_id) AS gider
       FROM EKIM e WHERE e.parsel_id = :p ORDER BY e.sezon_yil DESC, e.ekim_id DESC LIMIT 1'
);
$adimlar = [];
$bekleyen = 0;
foreach ($parseller as $p) {
    $id = (int) $p['parsel_id'];
    $es->execute([':p' => $id]);
    $e = $es->fetch();
    if ($p['son_ph'] === null)        $adim = ['Toprak ölçümü gir', 'detay-toprak.php?id=' . $id];
    elseif (!$e)                      $adim = ['Ekim kaydet', 'ekim.php?id=' . $id];
    elseif ((int) $e['gider'] === 0)  $adim = ['Gider gir', 'maliyet.php?id=' . $id . '&ekim=' . (int) $e['ekim_id']];
    elseif ($e['durum'] === 'Ekildi') $adim = ['Hasat gir', 'ekim.php?id=' . $id];
    else                              $adim = ['Raporu gör', 'parsel_raporu.php?id=' . $id];
    if ($adim[0] !== 'Raporu gör') $bekleyen++;
    $adimlar[$id] = $adim;
}

// Uyarılar
$uyarilar = [];
$ms = db()->prepare(
    "SELECT a.sezon_yil, ua.ad AS urun, ub.ad AS onceki, ua.kategori
       FROM EKIM a JOIN URUN ua ON ua.urun_id = a.urun_id
       JOIN EKIM b ON b.parsel_id = a.parsel_id AND b.sezon_yil = a.sezon_yil - 1
       JOIN URUN ub ON ub.urun_id = b.urun_id AND ub.kategori = ua.kategori
      WHERE a.parsel_id = :p AND a.durum <> 'İptal' AND b.durum <> 'İptal'
      ORDER BY a.sezon_yil DESC LIMIT 1"
);
foreach ($parseller as $p) {
    $don = don_gunu(hava_oku((int) $p['parsel_id']));
    if ($don) $uyarilar[] = ['e', 'Don', $p['parsel'] . ': ' . date_create($don['tarih'])->format('d.m.Y') . ' için en düşük ' . (int) round((float) $don['min']) . ' °C.'];
    foreach (hava_oku((int) $p['parsel_id'])['gunler'] ?? [] as $g) {      // sıcak ve kuvvetli yağış: ilk gün yeter
        if ($g['tarih'] < date('Y-m-d')) continue;
        $gun = date_create($g['tarih'])->format('d.m.Y');
        if ((float) $g['maks'] >= 35) { $uyarilar[] = ['w', 'Sıcak', $p['parsel'] . ': ' . $gun . ' günü ' . round((float) $g['maks']) . ' °C. Sulamayı sabah ya da akşam yapın.']; break; }
        if ((float) $g['yagis'] >= 20) { $uyarilar[] = ['w', 'Kuvvetli yağış', $p['parsel'] . ': ' . $gun . ' günü ' . round((float) $g['yagis']) . ' mm. İlaçlama ve gübrelemeyi erteleyin.']; break; }
    }
    $ms->execute([':p' => $p['parsel_id']]);
    if ($m = $ms->fetch()) $uyarilar[] = ['w', 'Münavebe', $p['parsel'] . ': ' . ($m['sezon_yil'] - 1) . ' ' . $m['onceki'] . ' → ' . $m['sezon_yil'] . ' ' . $m['urun'] . ' (ikisi de ' . $m['kategori'] . ').'];
}
foreach (yaklasan_gorevler((int) $k['id']) as $g) {
    $uyarilar[] = [$g['tarih'] < date('Y-m-d') ? 'e' : 'w', 'İş', $g['parsel'] . ': ' . date_create($g['tarih'])->format('d.m.Y') . ' ' . $g['tur'] . ($g['aciklama'] !== '' ? ' (' . $g['aciklama'] . ')' : '')];
}

?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<title><?= h(UYGULAMA_ADI) ?> · Ana Sayfa</title>
<link rel="stylesheet" href="../prototip/assets/stil.css"><link rel="stylesheet" href="tam-ekran.css">
</head>
<body>
<div class="app">
  <?php yan_menu($k, 'panel'); ?>

  <div class="main">
    <?php ust_bar($k, 'Ana Sayfa'); ?>
    <div class="body">
      <div class="hero">
        <div><h2>Merhaba <?= h($k['ad']) ?></h2>
          <p>Tarlalarınız için bugün yapılacaklar burada. Her sayının kaynağını yanında görürsünüz.</p></div>
        <a class="btn" href="parsel-ciz.php">+ Yeni tarla ekle</a>
      </div>

      <div class="row" style="grid-template-columns:repeat(4,1fr)">
        <div class="card stat"><small>Tarla</small><br><b><?= count($parseller) ?></b><br><span>kayıtlı parsel</span></div>
        <div class="card stat"><small>Toplam alan</small><br><b><?= sayi((float) $toplam_da) ?></b><br><span>dönüm</span></div>
        <div class="card stat<?= $bekleyen ? ' w' : '' ?>"><small>Bekleyen adım</small><br><b><?= $bekleyen ?></b><br><span><?= $bekleyen ? 'tablodaki düğmeyle ilerleyin' : 'her şey güncel' ?></span></div>
        <div class="card stat<?= $uyarilar ? ' w' : '' ?>"><small>Uyarı</small><br><b><?= count($uyarilar) ?></b><br><span><?= $uyarilar ? 'aşağıda listelendi' : 'uyarı yok' ?></span></div>
      </div>

      <?php if ($uyarilar): ?>
      <div class="card"><h2>Uyarılar</h2>
        <?php foreach ($uyarilar as [$tur, $etiket, $metin]): ?>
          <div style="margin:6px 0"><span class="chip <?= $tur ?>"><?= h($etiket) ?></span> <?= h($metin) ?></div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <div class="card">
        <h2>Parsellerim</h2>
        <?php if (!$parseller): ?>
          <div class="bos">Henüz tarla eklemediniz. Haritada sınırını çizerek başlayın.</div>
        <?php else: ?>
        <table>
          <tr><th>Ad</th><th>İl / ilçe</th><th class="num">Dönüm</th><th class="num">Son pH</th><th class="num">Son NDVI</th><th>Sıradaki adım</th><th></th></tr>
          <?php foreach ($parseller as $p): ?>
          <tr>
            <td><b><?= h($p['parsel']) ?></b></td>
            <td><?= h(trim(($p['il'] ?? '') . ' / ' . ($p['ilce'] ?? ''), ' /')) ?></td>
            <td class="num"><?= sayi((float) $p['alan_da']) ?></td>
            <td class="num"><?= sayi($p['son_ph'] === null ? null : (float) $p['son_ph']) ?></td>
            <td class="num"><?= sayi($p['son_ndvi'] === null ? null : (float) $p['son_ndvi'], 2) ?></td>
            <td><?php [$etiket, $adres] = $adimlar[(int) $p['parsel_id']]; ?>
              <a class="btn s<?= $etiket === 'Raporu gör' ? ' g' : '' ?>" href="<?= h($adres) ?>"><?= h($etiket) ?></a></td>
            <td>
              <a class="btn s g" href="detay-uydu.php?id=<?= (int) $p['parsel_id'] ?>">Aç</a>
              <form method="post" action="parsel_sil.php" style="display:inline"
                    onsubmit="return confirm('Bu tarla silinsin mi?')">
                <input type="hidden" name="parsel_id" value="<?= (int) $p['parsel_id'] ?>">
                <button class="btn s g" type="submit">Sil</button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        </table>
        <?php endif; ?>
        <div style="margin-top:8px"><a class="btn" href="parsel-ciz.php">+ Yeni tarla ekle</a></div>
      </div>
    </div>
  </div>
</div>
</body>
</html>
