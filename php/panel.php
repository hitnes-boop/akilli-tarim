<?php
// Ana Sayfa (Çiftçi): kullanıcının parselleri ve özet kartları
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';
require_once __DIR__ . '/hava.php';
require_once __DIR__ . '/gorev_ortak.php';
require_once __DIR__ . '/bildirim_ortak.php';
require_once __DIR__ . '/ekim_ortak.php';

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

// Telefon bildirimi açıksa günün ilk girişinde uyarılar gönderilir
gunluk_bildirim((int) $k['id']);

// Uyarılar
$uyarilar = [];
foreach ($parseller as $p) {
    $hava = hava_oku((int) $p['parsel_id']);
    $don = don_gunu($hava);
    if ($don) $uyarilar[] = ['e', 'Don', $p['parsel'] . ': ' . date_create($don['tarih'])->format('d.m.Y') . ' için en düşük ' . (int) round((float) $don['min']) . ' °C.'];
    foreach ($hava['gunler'] ?? [] as $g) {      // sıcak ve kuvvetli yağış: ilk gün yeter
        if ($g['tarih'] < date('Y-m-d')) continue;
        $gun = date_create($g['tarih'])->format('d.m.Y');
        if ((float) $g['maks'] >= 35) { $uyarilar[] = ['w', 'Sıcak', $p['parsel'] . ': ' . $gun . ' günü ' . round((float) $g['maks']) . ' °C. Sulamayı sabah ya da akşam yapın.']; break; }
        if ((float) $g['yagis'] >= 20) { $uyarilar[] = ['w', 'Kuvvetli yağış', $p['parsel'] . ': ' . $gun . ' günü ' . round((float) $g['yagis']) . ' mm. İlaçlama ve gübrelemeyi erteleyin.']; break; }
    }
    if ($m = munavebe_cifti((int) $p['parsel_id'])) $uyarilar[] = ['w', 'Münavebe', $p['parsel'] . ': ' . ($m['sezon_yil'] - 1) . ' ' . $m['onceki'] . ' → ' . $m['sezon_yil'] . ' ' . $m['urun'] . ' (ikisi de ' . $m['kategori'] . ').'];
}
foreach (yaklasan_gorevler((int) $k['id']) as $g) {
    $uyarilar[] = [$g['tarih'] < date('Y-m-d') ? 'e' : 'w', 'İş', $g['parsel'] . ': ' . date_create($g['tarih'])->format('d.m.Y') . ' ' . $g['tur'] . ($g['aciklama'] !== '' ? ' (' . $g['aciklama'] . ')' : '')];
}

?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="simge.svg">
<title><?= h(UYGULAMA_ADI) ?> · Ana Sayfa</title>
<link rel="stylesheet" href="../prototip/assets/stil.css">
<link rel="stylesheet" href="tam-ekran.css">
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

      <?php
      // Bugün ne yapmalıyım: don, günü gelen işler ve her tarlanın sıradaki adımı
      $bugun = [];
      foreach ($uyarilar as [$tur, $etiket, $metin]) if ($etiket === 'Don' || $etiket === 'İş') $bugun[] = [$etiket === 'Don' ? '❄️' : '⏰', ($etiket === 'Don' ? 'Don riski. ' : 'İş var. ') . $metin, null];
      foreach ($parseller as $p) { [$ad, $adres] = $adimlar[(int) $p['parsel_id']]; if ($ad !== 'Raporu gör') $bugun[] = ['👉', $p['parsel'] . ': ' . $ad, $adres]; }
      foreach (azalan_stoklar((int) $k['id']) as $s) $bugun[] = ['📦', 'Depoda azaldı: ' . $s['ad'] . ' (' . sayi((float) $s['miktar'], 0) . ' ' . $s['birim'] . ')', 'stok.php'];
      if (!$parseller) $bugun[] = ['👉', 'Önce tarlanızı haritada çizin.', 'parsel-ciz.php'];
      ?>
      <div class="card okunur"><h2>Bugün ne yapmalıyım?</h2>
        <?php if (!$bugun): ?><div class="note ok">Bugün bekleyen iş yok.</div><?php endif; ?>
        <?php foreach (array_slice($bugun, 0, 6) as [$simge, $metin, $adres]): ?>
          <div class="bugun"><span><?= $simge ?></span><p><?= h($metin) ?></p><?php if ($adres): ?><a class="btn" href="<?= h($adres) ?>">Aç</a><?php endif; ?></div>
        <?php endforeach; ?>
        <button type="button" class="btn g" id="bildirim" style="display:none;margin-top:10px">🔔 Bu bilgisayarda bildirim aç</button>
        <script>
        (function () {
          var d = document.getElementById('bildirim');
          if (!('Notification' in window) || !window.isSecureContext) return;
          var metin = <?= json_encode(implode("\n", array_column($bugun, 1)), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
          function goster() { if (metin && !sessionStorage.getItem('bildirildi')) { sessionStorage.setItem('bildirildi', '1'); new Notification('Akıllı Tarım: bugün', {body: metin, icon: 'simge.svg'}); } }
          if (Notification.permission === 'granted') goster();
          else if (Notification.permission === 'default') { d.style.display = ''; d.onclick = function () { Notification.requestPermission().then(function (s) { d.style.display = 'none'; if (s === 'granted') goster(); }); }; }
        })();
        </script>
      </div>

      <div class="row" style="grid-template-columns:repeat(4,1fr)">
        <div class="card stat"><small>Tarla</small><br><b><?= count($parseller) ?></b><br><span>kayıtlı parsel</span></div>
        <div class="card stat"><small>Toplam alan</small><br><b><?= sayi((float) $toplam_da) ?></b><br><span>dönüm</span></div>
        <div class="card stat<?= $bekleyen ? ' w' : '' ?>"><small>Bekleyen adım</small><br><b><?= $bekleyen ?></b><br><span><?= $bekleyen ? 'tablodaki düğmeyle ilerleyin' : 'her şey güncel' ?></span></div>
        <div class="card stat<?= $uyarilar ? ' w' : '' ?>"><small>Uyarı</small><br><b><?= count($uyarilar) ?></b><br><span><?= $uyarilar ? 'aşağıda listelendi' : 'uyarı yok' ?></span></div>
      </div>

      <?php if ($parseller): ?>
      <div class="card"><h2>Tarlalarım haritada</h2>
        <link rel="stylesheet" href="vendor/leaflet/leaflet.css">
        <div id="ciftlik"></div>
        <?php $gs = db()->prepare('SELECT parsel_id, ad, sinir_geojson FROM PARSEL WHERE kullanici_id = ?'); $gs->execute([$k['id']]);
        $sinirlar = array_map(fn($r) => ['id' => (int) $r['parsel_id'], 'ad' => h($r['ad']), 'g' => json_decode((string) $r['sinir_geojson'], true)], $gs->fetchAll()); ?>
        <script src="vendor/leaflet/leaflet.js"></script>
        <script>
        (function () {
          var harita = L.map('ciftlik', {scrollWheelZoom: false});
          L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {maxZoom: 19, maxNativeZoom: 17, attribution: 'Esri World Imagery'}).addTo(harita);
          var grup = L.featureGroup().addTo(harita);
          <?= json_encode($sinirlar, JSON_HEX_TAG | JSON_HEX_AMP) ?>.forEach(function (p) {
            if (!p.g) return;
            L.geoJSON(p.g, {style: {color: '#E3A93B', weight: 3, fillOpacity: 0.3}})
              .bindTooltip(p.ad, {permanent: true, direction: 'center'})
              .on('click', function () { location.href = 'detay-uydu.php?id=' + p.id; }).addTo(grup);
          });
          if (grup.getLayers().length) harita.fitBounds(grup.getBounds(), {padding: [40, 40], maxZoom: 15});
        })();
        </script>
      </div>
      <?php foreach ($parseller as $p): $ph = hava_oku((int) $p['parsel_id']); if (!$ph) continue; ?>
      <div class="card"><h2>Önümüzdeki günler · <?= h($p['parsel']) ?></h2><?php hava_gun_seridi($ph['gunler']); ?></div>
      <?php break; endforeach; endif; ?>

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
