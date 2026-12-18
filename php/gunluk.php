<?php
// Tarla günlüğü: parsel için gözlem notu ve fotoğraf
declare(strict_types=1);
require_once __DIR__ . '/gunluk_ortak.php';
require_once __DIR__ . '/olcum.php';       // tarih_tr()

$k = rol_gerekli('Çiftçi');
gunluk_tablosu();
$parsel = parsel_sec($k);          // yalnızca kendi parseli
$pid = (int) $parsel['parsel_id'];

const GUNLUK_HATALARI = [
    'metin' => 'Not boş olamaz.',
    'tarih' => 'Tarih geçersiz.',
    'foto'  => 'Fotoğraf yüklenemedi: yalnızca JPG, PNG ya da WEBP, en çok 2 MB.',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $git = fn(string $ek) => header('Location: gunluk.php?id=' . $pid . $ek);
    if (($_POST['islem'] ?? '') === 'sil') {
        gunluk_sil((int) ($_POST['gunluk_id'] ?? 0), $pid);
        $git('');
        exit;
    }
    // Dosya sunucu sınırını aşarsa PHP tüm formu boş gönderir
    $metin = mb_substr(trim((string) ($_POST['metin'] ?? '')), 0, 1000);
    $tur = (string) ($_POST['tur'] ?? '');
    $tarih = (string) ($_POST['tarih'] ?? '');
    $t = DateTime::createFromFormat('!Y-m-d', $tarih);
    if ($metin === '' || !in_array($tur, GUNLUK_TURLERI, true)) { $git('&hata=metin'); exit; }
    if (!$t || $t->format('Y-m-d') !== $tarih) { $git('&hata=tarih'); exit; }
    $foto = gunluk_foto_kaydet($_FILES['foto'] ?? null);
    if ($foto === false) { $git('&hata=foto'); exit; }
    db()->prepare('INSERT INTO GUNLUK (parsel_id, tarih, tur, metin, foto) VALUES (?, ?, ?, ?, ?)')->execute([$pid, $tarih, $tur, $metin, $foto]);
    $git('&tamam=1');
    exit;
}

$st = db()->prepare('SELECT * FROM GUNLUK WHERE parsel_id = ? ORDER BY tarih DESC, gunluk_id DESC');
$st->execute([$pid]);
$kayitlar = $st->fetchAll();
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="simge.svg">
<title><?= h(UYGULAMA_ADI) ?> · Tarla Günlüğü</title>
<link rel="stylesheet" href="../prototip/assets/stil.css">
<link rel="stylesheet" href="tam-ekran.css">
</head>
<body>
<div class="app">
<?php yan_menu($k, 'gunluk', $parsel); ?>
<div class="main"><?php ust_bar($k, $parsel['ad'] . ': Tarla Günlüğü'); ?>
<div class="body">
  <div class="card"><h2>Yeni kayıt</h2>
    <form method="post" action="gunluk.php?id=<?= $pid ?>" enctype="multipart/form-data" class="f">
      <div class="g3">
        <div><label for="tur">Tür</label><select class="in" id="tur" name="tur" style="width:100%"><?php foreach (GUNLUK_TURLERI as $t) echo '<option>' . h($t) . '</option>'; ?></select></div>
        <div><label for="tarih">Tarih</label><input class="in" type="date" id="tarih" name="tarih" value="<?= date('Y-m-d') ?>" required style="width:100%"></div>
        <div><label for="foto">Fotoğraf (isteğe bağlı)</label><input class="in" type="file" id="foto" name="foto" accept="image/jpeg,image/png,image/webp" style="width:100%"></div>
      </div>
      <div><label for="metin">Ne gördünüz, ne yaptınız?</label><textarea class="in" id="metin" name="metin" rows="3" maxlength="1000" required style="width:100%"></textarea></div>
      <button class="btn" type="submit" style="justify-self:start">Günlüğe ekle</button>
      <?php if (isset($_GET['hata'])): ?><div class="note e" role="alert"><?= h(GUNLUK_HATALARI[$_GET['hata']] ?? 'Kayıt eklenemedi.') ?></div>
      <?php elseif (isset($_GET['tamam'])): ?><div class="note ok">Kayıt eklendi.</div><?php endif; ?>
    </form>
  </div>
  <div class="card"><h2>Kayıtlar</h2>
  <?php if (!$kayitlar): ?><div class="bos">Henüz kayıt yok. Tarlada gördüğünüz hastalığı ya da yaptığınız işi fotoğrafıyla not edin.</div><?php endif; ?>
  <?php foreach ($kayitlar as $r): ?>
    <div class="kayit-satiri">
      <?php if ($r['foto']): ?><a href="gunluk_foto.php?id=<?= (int) $r['gunluk_id'] ?>" target="_blank"><img src="gunluk_foto.php?id=<?= (int) $r['gunluk_id'] ?>" alt="Günlük fotoğrafı"></a><?php endif; ?>
      <div style="flex:1"><span class="chip<?= $r['tur'] === 'Hastalık / zararlı' ? ' e' : '' ?>"><?= h($r['tur']) ?></span> <span class="sm"><?= h(tarih_tr($r['tarih'])) ?></span>
        <p><?= nl2br(h($r['metin'])) ?></p></div>
      <form method="post" action="gunluk.php?id=<?= $pid ?>" onsubmit="return confirm('Kayıt silinsin mi?')">
        <input type="hidden" name="gunluk_id" value="<?= (int) $r['gunluk_id'] ?>"><button class="btn s g" name="islem" value="sil">Sil</button></form>
    </div>
  <?php endforeach; ?>
  </div>
</div></div></div></body></html>
