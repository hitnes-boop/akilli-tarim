<?php
// Yönetici paneli: tüm kullanıcılar ve parseller; hesap açma/kapatma
declare(strict_types=1);
require_once __DIR__ . '/olcum.php';

$k = rol_gerekli('Yönetici');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Yönetici hesapları kapatılamaz (sistem yöneticisiz kalmasın)
    $st = db()->prepare("UPDATE KULLANICI SET aktif = :a WHERE kullanici_id = :id AND rol <> 'Yönetici'");
    $st->execute([':a' => ($_POST['aktif'] ?? '') === '1' ? 1 : 0, ':id' => (int) ($_POST['kullanici_id'] ?? 0)]);
    header('Location: yonetim.php' . ($st->rowCount() ? '?tamam=1' : ''));
    exit;
}

$kullanicilar = db()->query(
    'SELECT u.kullanici_id, u.ad, u.email, u.rol, u.aktif, u.kayit_tarihi,
            COUNT(p.parsel_id) AS parsel, COALESCE(SUM(p.alan_da), 0) AS alan
       FROM KULLANICI u LEFT JOIN PARSEL p ON p.kullanici_id = u.kullanici_id
      GROUP BY u.kullanici_id ORDER BY u.rol, u.ad'
)->fetchAll();
$parseller = db()->query(
    'SELECT p.ad, p.il, p.ilce, p.alan_da, u.ad AS sahip,
            (SELECT COUNT(*) FROM EKIM e WHERE e.parsel_id = p.parsel_id) AS ekim,
            (SELECT COUNT(*) FROM PAYLASIM s WHERE s.parsel_id = p.parsel_id) AS paylasim
       FROM PARSEL p JOIN KULLANICI u ON u.kullanici_id = p.kullanici_id ORDER BY u.ad, p.ad'
)->fetchAll();
$rolSay = array_count_values(array_column($kullanicilar, 'rol'));
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="simge.svg">
<title><?= h(UYGULAMA_ADI) ?> · Yönetim</title>
<link rel="stylesheet" href="../prototip/assets/stil.css">
<link rel="stylesheet" href="tam-ekran.css">
</head>
<body>
<div class="app">
<?php yan_menu($k, 'yonetim'); ?>
<div class="main"><?php ust_bar($k, 'Yönetim Paneli'); ?>
<div class="body">
  <?php if (isset($_GET['tamam'])): ?><div class="note ok">Hesap durumu güncellendi.</div><?php endif; ?>
  <div class="row" style="grid-template-columns:repeat(4,1fr)">
    <div class="card stat"><small>Çiftçi</small><br><b><?= $rolSay['Çiftçi'] ?? 0 ?></b></div>
    <div class="card stat"><small>Danışman</small><br><b><?= $rolSay['Danışman'] ?? 0 ?></b></div>
    <div class="card stat"><small>Parsel</small><br><b><?= count($parseller) ?></b></div>
    <div class="card stat"><small>Toplam alan</small><br><b><?= sayi((float) array_sum(array_column($parseller, 'alan_da'))) ?></b><br><span>dönüm</span></div>
  </div>

  <div class="card"><h2>Kullanıcılar (<?= count($kullanicilar) ?>)</h2>
    <table><tr><th>Ad</th><th>E-posta</th><th>Rol</th><th>Kayıt</th><th>Parsel</th><th>Dönüm</th><th>Durum</th><th></th></tr>
    <?php foreach ($kullanicilar as $u): ?>
      <tr><td><?= h($u['ad']) ?></td><td><?= h($u['email']) ?></td><td><?= h($u['rol']) ?></td>
        <td><?= h(tarih_tr(substr($u['kayit_tarihi'], 0, 10))) ?></td><td><?= (int) $u['parsel'] ?></td><td><?= sayi((float) $u['alan']) ?></td>
        <td><span class="chip<?= $u['aktif'] ? '' : ' e' ?>"><?= $u['aktif'] ? 'Açık' : 'Kapalı' ?></span></td>
        <td><?php if ($u['rol'] !== 'Yönetici'): ?>
          <form method="post" action="yonetim.php">
            <input type="hidden" name="kullanici_id" value="<?= (int) $u['kullanici_id'] ?>">
            <input type="hidden" name="aktif" value="<?= $u['aktif'] ? 0 : 1 ?>">
            <button class="btn g" type="submit"><?= $u['aktif'] ? 'Hesabı kapat' : 'Hesabı aç' ?></button>
          </form><?php endif; ?></td></tr>
    <?php endforeach; ?></table>
  </div>

  <div class="card"><h2>Tüm parseller</h2>
    <table><tr><th>Parsel</th><th>Sahibi</th><th>Konum</th><th>Dönüm</th><th>Ekim kaydı</th><th>Paylaşım</th></tr>
    <?php foreach ($parseller as $p): ?>
      <tr><td><?= h($p['ad']) ?></td><td><?= h($p['sahip']) ?></td><td><?= h(trim($p['il'] . ' / ' . $p['ilce'], ' /') ?: '—') ?></td>
        <td><?= sayi((float) $p['alan_da']) ?></td><td><?= (int) $p['ekim'] ?></td><td><?= (int) $p['paylasim'] ?></td></tr>
    <?php endforeach; ?></table>
  </div>
</div></div></div></body></html>
