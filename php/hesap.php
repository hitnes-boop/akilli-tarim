<?php
// Hesabım: parola değiştirme (tüm roller) ve tarla adını değiştirme (çiftçi)
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';
require_once __DIR__ . '/parola.php';

$k = giris_gerekli();

const HESAP_MESAJLARI = [
    'parola_tamam' => ['ok', 'Parolanız değiştirildi.'],
    'eski'         => ['e', 'Şu anki parola hatalı.'],
    'kisa'         => ['e', 'Yeni parola en az 6 karakter olmalı.'],
    'eslesmiyor'   => ['e', 'Yeni parolalar eşleşmiyor.'],
    'ad_tamam'     => ['ok', 'Tarla adı değiştirildi.'],
    'ad'           => ['e', 'Ad boş olamaz (en çok 80 karakter).'],
    'ad_var'       => ['e', 'Bu adda bir tarlanız zaten var.'],
];

function hesap_don(string $kod): never
{
    header('Location: hesap.php?m=' . $kod);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['islem'] ?? '') === 'parola') {
    $st = db()->prepare('SELECT parola_tuz, parola_hash FROM KULLANICI WHERE kullanici_id = ?');
    $st->execute([$k['id']]);
    $u = $st->fetch();
    $yeni = (string) ($_POST['yeni'] ?? '');
    if (!hash_equals($u['parola_hash'], parola_ozeti((string) ($_POST['eski'] ?? ''), $u['parola_tuz']))) hesap_don('eski');
    if (mb_strlen($yeni) < 6) hesap_don('kisa');
    if ($yeni !== (string) ($_POST['yeni2'] ?? '')) hesap_don('eslesmiyor');
    $tuz = yeni_tuz();
    db()->prepare('UPDATE KULLANICI SET parola_tuz = ?, parola_hash = ? WHERE kullanici_id = ?')->execute([$tuz, parola_ozeti($yeni, $tuz), $k['id']]);
    session_regenerate_id(true);
    hesap_don('parola_tamam');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['islem'] ?? '') === 'ad') {
    $ad = trim((string) ($_POST['ad'] ?? ''));
    if ($ad === '' || mb_strlen($ad) > 80) hesap_don('ad');
    try {
        db()->prepare('UPDATE PARSEL SET ad = ? WHERE parsel_id = ? AND kullanici_id = ?')->execute([$ad, (int) ($_POST['parsel_id'] ?? 0), $k['id']]);
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? 0) === 19) hesap_don('ad_var');   // UNIQUE (kullanıcı, ad)
        throw $e;
    }
    hesap_don('ad_tamam');
}

$mesaj = HESAP_MESAJLARI[$_GET['m'] ?? ''] ?? null;
$st = db()->prepare('SELECT ad, email, rol, kayit_tarihi FROM KULLANICI WHERE kullanici_id = ?');
$st->execute([$k['id']]);
$ben = $st->fetch();
$tarlalar = $k['rol'] === 'Çiftçi' ? parsel_listesi($k) : [];
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="simge.svg">
<title><?= h(UYGULAMA_ADI) ?> · Hesabım</title>
<link rel="stylesheet" href="../prototip/assets/stil.css">
<link rel="stylesheet" href="tam-ekran.css">
</head>
<body>
<div class="app">
<?php yan_menu($k, 'hesap'); ?>
<div class="main"><?php ust_bar($k, 'Hesabım'); ?>
<div class="body">
  <?php if ($mesaj): ?><div class="note <?= $mesaj[0] ?>" role="alert"><?= h($mesaj[1]) ?></div><?php endif; ?>
  <div class="row" style="grid-template-columns:1fr 1fr">
    <div class="card"><h2>Bilgilerim</h2>
      <table><tr><td>Ad soyad</td><td><b><?= h($ben['ad']) ?></b></td></tr><tr><td>E-posta</td><td><?= h($ben['email']) ?></td></tr>
        <tr><td>Rol</td><td><?= h($ben['rol']) ?></td></tr><tr><td>Kayıt tarihi</td><td><?= h(date_create($ben['kayit_tarihi'])->format('d.m.Y')) ?></td></tr></table>
    </div>
    <div class="card"><h2>Parola değiştir</h2>
      <form class="f" method="post" action="hesap.php"><input type="hidden" name="islem" value="parola">
        <div><label for="eski">Şu anki parola</label><input class="in" type="password" id="eski" name="eski" required style="width:100%"></div>
        <div class="g2">
          <div><label for="yeni">Yeni parola</label><input class="in" type="password" id="yeni" name="yeni" minlength="6" required style="width:100%"></div>
          <div><label for="yeni2">Yeni parola (tekrar)</label><input class="in" type="password" id="yeni2" name="yeni2" minlength="6" required style="width:100%"></div>
        </div>
        <button class="btn" type="submit" style="justify-self:start">Parolayı değiştir</button>
      </form>
    </div>
  </div>
  <?php if ($tarlalar): ?>
  <div class="card"><h2>Tarla adları</h2>
    <?php foreach ($tarlalar as $p): ?>
    <form method="post" action="hesap.php" style="display:flex;gap:10px;margin-bottom:8px;flex-wrap:wrap">
      <input type="hidden" name="islem" value="ad"><input type="hidden" name="parsel_id" value="<?= (int) $p['parsel_id'] ?>">
      <input class="in" name="ad" value="<?= h($p['ad']) ?>" maxlength="80" required aria-label="Tarla adı" style="flex:1;min-width:200px">
      <button class="btn g" type="submit">Adı kaydet</button>
    </form>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div></div></div></body></html>
