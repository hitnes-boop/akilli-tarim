<?php
// Telefon bildirimi ayarı: aç, deneme gönder, kapat
declare(strict_types=1);
require_once __DIR__ . '/bildirim_ortak.php';

$k = rol_gerekli('Çiftçi');
bildirim_tablosu();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $islem = (string) ($_POST['islem'] ?? '');
    $sonuc = '';
    if ($islem === 'ac' && !bildirim_ayari($k['id'])) {
        db()->prepare('INSERT INTO BILDIRIM (kullanici_id, konu) VALUES (?, ?)')->execute([$k['id'], 'tarim-' . bin2hex(random_bytes(12))]);
    } elseif ($islem === 'kapat') {
        db()->prepare('DELETE FROM BILDIRIM WHERE kullanici_id = ?')->execute([$k['id']]);
    } elseif ($islem === 'dene' && ($a = bildirim_ayari($k['id']))) {
        $sonuc = bildirim_gonder($a['konu'], 'Deneme bildirimi: telefon bağlantınız çalışıyor.') ? '?m=gitti' : '?m=gitmedi';
    }
    header('Location: bildirim.php' . $sonuc);
    exit;
}
$a = bildirim_ayari($k['id']);
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="simge.svg">
<title><?= h(UYGULAMA_ADI) ?> · Telefon Bildirimi</title>
<link rel="stylesheet" href="../prototip/assets/stil.css">
<link rel="stylesheet" href="tam-ekran.css">
</head>
<body>
<div class="app">
<?php yan_menu($k, 'bildirim'); ?>
<div class="main"><?php ust_bar($k, 'Telefon Bildirimi'); ?>
<div class="body">
  <div class="card okunur"><h2>Don, iş günü ve azalan stok telefonunuza gelsin</h2>
  <?php if (!$a): ?>
    <p>Açtığınızda size özel bir bildirim kanalı oluşturulur. Mesajlar ücretsiz <b>ntfy.sh</b> servisi üzerinden gider; tarla adlarınız bu mesajlarda yer alır.</p>
    <form method="post" action="bildirim.php"><button class="btn buyukdugme" name="islem" value="ac">🔔 Telefon bildirimini aç</button></form>
  <?php else: ?>
    <ol style="font-size:16px;line-height:2">
      <li>Telefonunuza <b>ntfy</b> uygulamasını kurun (Play Store ya da App Store).</li>
      <li>Uygulamada <b>+</b> düğmesine basın ve şu kanal adını yazın:</li>
    </ol>
    <p class="kanal"><?= h($a['konu']) ?></p>
    <p class="sm">Bu adı kimseyle paylaşmayın: bilen herkes mesajlarınızı görebilir.</p>
    <form method="post" action="bildirim.php" style="display:flex;gap:10px;flex-wrap:wrap">
      <button class="btn buyukdugme" name="islem" value="dene">Deneme bildirimi gönder</button>
      <button class="btn g" name="islem" value="kapat">Bildirimi kapat</button>
    </form>
    <?php if (($_GET['m'] ?? '') === 'gitti'): ?><div class="note ok">Gönderildi. Telefonunuza bakın.</div>
    <?php elseif (($_GET['m'] ?? '') === 'gitmedi'): ?><div class="note e">Gönderilemedi; internet bağlantısını kontrol edin.</div><?php endif; ?>
    <div class="sm" style="margin-top:12px">Son otomatik bildirim: <?= $a['son_gun'] ? h(date_create($a['son_gun'])->format('d.m.Y')) : 'henüz gönderilmedi' ?>. Bildirim günde en çok bir kez, haber verilecek bir şey varsa gider.</div>
  <?php endif; ?>
  </div>
</div></div></div></body></html>
