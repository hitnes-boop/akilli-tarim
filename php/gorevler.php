<?php
// İş takvimi: parsel için sulama, gübreleme, ilaçlama gibi işleri planla ve işaretle
declare(strict_types=1);
require_once __DIR__ . '/gorev_ortak.php';
require_once __DIR__ . '/olcum.php';       // tarih_tr()

$k = rol_gerekli('Çiftçi');
gorev_tablosu();
$parsel = parsel_sec($k);          // yalnızca kendi parseli
$pid = (int) $parsel['parsel_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $islem = (string) ($_POST['islem'] ?? '');
    $gid = (int) ($_POST['gorev_id'] ?? 0);
    $sonuc = '';
    if ($islem === 'ekle') {
        $tur = (string) ($_POST['tur'] ?? '');
        $tarih = (string) ($_POST['tarih'] ?? '');
        $t = DateTime::createFromFormat('!Y-m-d', $tarih);
        if (in_array($tur, GOREV_TURLERI, true) && $t && $t->format('Y-m-d') === $tarih) {
            db()->prepare('INSERT INTO GOREV (parsel_id, tur, tarih, aciklama) VALUES (?, ?, ?, ?)')
                ->execute([$pid, $tur, $tarih, mb_substr(trim((string) ($_POST['aciklama'] ?? '')), 0, 200)]);
        } else $sonuc = '&hata=1';
    } elseif ($islem === 'yapildi') {
        db()->prepare('UPDATE GOREV SET yapildi = 1 - yapildi WHERE gorev_id = ? AND parsel_id = ?')->execute([$gid, $pid]);
    } elseif ($islem === 'sil') {
        db()->prepare('DELETE FROM GOREV WHERE gorev_id = ? AND parsel_id = ?')->execute([$gid, $pid]);
    }
    header('Location: gorevler.php?id=' . $pid . $sonuc);
    exit;
}

$st = db()->prepare('SELECT * FROM GOREV WHERE parsel_id = ? ORDER BY yapildi, tarih');
$st->execute([$pid]);
$isler = $st->fetchAll();
$dugme = fn(int $gid, string $islem, string $etiket): string =>
    '<form method="post" action="gorevler.php?id=' . $pid . '" style="display:inline"><input type="hidden" name="gorev_id" value="' . $gid . '">'
    . '<button class="btn s g" name="islem" value="' . $islem . '">' . $etiket . '</button></form> ';
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="simge.svg">
<title><?= h(UYGULAMA_ADI) ?> · İş Takvimi</title>
<link rel="stylesheet" href="../prototip/assets/stil.css">
<link rel="stylesheet" href="tam-ekran.css">
</head>
<body>
<div class="app">
<?php yan_menu($k, 'gorevler', $parsel); ?>
<div class="main"><?php ust_bar($k, $parsel['ad'] . ': İş Takvimi'); ?>
<div class="body">
  <div class="card"><h2>Yeni iş</h2>
    <form method="post" action="gorevler.php?id=<?= $pid ?>" class="f">
      <div class="g3">
        <div><label for="tur">İş</label><select class="in" id="tur" name="tur" style="width:100%"><?php foreach (GOREV_TURLERI as $t) echo '<option>' . h($t) . '</option>'; ?></select></div>
        <div><label for="tarih">Tarih</label><input class="in" type="date" id="tarih" name="tarih" value="<?= date('Y-m-d') ?>" required style="width:100%"></div>
        <div><label for="aciklama">Not</label><input class="in" id="aciklama" name="aciklama" maxlength="200" style="width:100%"></div>
      </div>
      <button class="btn" name="islem" value="ekle" style="justify-self:start">Ekle</button>
      <?php if (isset($_GET['hata'])): ?><div class="note e">Tarih ya da iş türü geçersiz.</div><?php endif; ?>
    </form>
  </div>
  <div class="card" style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
    <a class="btn buyukdugme" href="takvim_indir.php">⏰ Telefonuma alarm kur</a>
    <span class="sm">İndirilen dosyayı telefonda açıp takvime ekleyin; uygulama kapalıyken de iş gününden bir gün önce ve sabah 08:00'de çalar.</span>
    <?php if (isset($_GET['recete'])): ?><div class="note ok">Gübreleme işleri takvime eklendi. Şimdi alarm dosyasını indirin.</div><?php endif; ?>
  </div>
  <div class="card"><h2>İşler</h2>
  <?php if (!$isler): ?><div class="bos">Henüz iş eklenmedi.</div><?php else: ?>
    <table><tr><th>Tarih</th><th>İş</th><th>Not</th><th>Durum</th><th></th></tr>
    <?php foreach ($isler as $i): $gecikti = !$i['yapildi'] && $i['tarih'] < date('Y-m-d'); ?>
      <tr><td><?= h(tarih_tr($i['tarih'])) ?></td><td><b><?= h($i['tur']) ?></b></td><td><?= h($i['aciklama']) ?></td>
        <td><span class="chip<?= $i['yapildi'] ? '' : ($gecikti ? ' e' : ' w') ?>"><?= $i['yapildi'] ? 'Yapıldı' : ($gecikti ? 'Gecikti' : 'Bekliyor') ?></span></td>
        <td><?= $dugme((int) $i['gorev_id'], 'yapildi', $i['yapildi'] ? 'Geri al' : 'Yapıldı') . $dugme((int) $i['gorev_id'], 'sil', 'Sil') ?></td></tr>
    <?php endforeach; ?></table>
  <?php endif; ?></div>
</div></div></div></body></html>
