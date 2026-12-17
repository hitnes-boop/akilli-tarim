<?php
// Depom: elde ne var, ne kadar kaldı
declare(strict_types=1);
require_once __DIR__ . '/stok_ortak.php';

$k = rol_gerekli('Çiftçi');
stok_tablosu();
$sayi_al = function (string $ad): ?float {
    $s = str_replace(',', '.', trim((string) ($_POST[$ad] ?? '')));
    return is_numeric($s) && (float) $s >= 0 && (float) $s <= 10000000 ? (float) $s : null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $islem = (string) ($_POST['islem'] ?? '');
    $sid = (int) ($_POST['stok_id'] ?? 0);
    $hata = '';
    if ($islem === 'ekle') {
        $ad = trim((string) ($_POST['ad'] ?? ''));
        $tur = (string) ($_POST['tur'] ?? '');
        $birim = (string) ($_POST['birim'] ?? '');
        $miktar = $sayi_al('miktar');
        if ($ad === '' || mb_strlen($ad) > 80 || !in_array($tur, STOK_TURLERI, true) || !in_array($birim, STOK_BIRIMLERI, true) || $miktar === null) {
            $hata = '?hata=1';
        } else {
            try {
                db()->prepare('INSERT INTO STOK (kullanici_id, ad, tur, birim, miktar, alt_sinir) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$k['id'], $ad, $tur, $birim, $miktar, $sayi_al('alt_sinir') ?? 0]);
            } catch (PDOException $e) {
                if (($e->errorInfo[1] ?? 0) !== 19) throw $e;
                $hata = '?hata=var';
            }
        }
    } elseif ($islem === 'giris' || $islem === 'cikis') {
        $m = $sayi_al('adet');
        if ($m === null) $hata = '?hata=1';
        else {   // stok sıfırın altına inmez
            db()->prepare('UPDATE STOK SET miktar = MAX(0, miktar + ?) WHERE stok_id = ? AND kullanici_id = ?')
                ->execute([$islem === 'giris' ? $m : -$m, $sid, $k['id']]);
        }
    } elseif ($islem === 'sil') {
        db()->prepare('DELETE FROM STOK WHERE stok_id = ? AND kullanici_id = ?')->execute([$sid, $k['id']]);
    }
    header('Location: stok.php' . $hata);
    exit;
}
$stoklar = stok_listesi($k['id']);
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="simge.svg">
<title><?= h(UYGULAMA_ADI) ?> · Depom</title>
<link rel="stylesheet" href="../prototip/assets/stil.css">
<link rel="stylesheet" href="tam-ekran.css">
</head>
<body>
<div class="app">
<?php yan_menu($k, 'stok'); ?>
<div class="main"><?php ust_bar($k, 'Depom'); ?>
<div class="body">
  <div class="card"><h2>Depoya yeni ürün ekle</h2>
    <form method="post" action="stok.php" class="f">
      <div class="g3">
        <div><label for="ad">Ürün adı</label><input class="in" id="ad" name="ad" required maxlength="80" list="oneriler" placeholder="örnek: DAP" style="width:100%">
          <datalist id="oneriler"><option>DAP</option><option>Üre</option><option>Potasyum sülfat</option><option>Mazot</option></datalist></div>
        <div><label for="tur">Tür</label><select class="in" id="tur" name="tur" style="width:100%"><?php foreach (STOK_TURLERI as $t) echo '<option>' . h($t) . '</option>'; ?></select></div>
        <div><label for="birim">Birim</label><select class="in" id="birim" name="birim" style="width:100%"><?php foreach (STOK_BIRIMLERI as $b) echo '<option>' . h($b) . '</option>'; ?></select></div>
      </div>
      <div class="g2">
        <div><label for="miktar">Elinizdeki miktar</label><input class="in" id="miktar" name="miktar" inputmode="decimal" required style="width:100%"></div>
        <div><label for="alt_sinir">Bu miktarın altına inince uyar</label><input class="in" id="alt_sinir" name="alt_sinir" inputmode="decimal" placeholder="isteğe bağlı" style="width:100%"></div>
      </div>
      <button class="btn buyukdugme" name="islem" value="ekle">Depoya ekle</button>
      <?php if (($_GET['hata'] ?? '') === 'var'): ?><div class="note e">Bu adda bir ürün zaten var; miktarını aşağıdan artırın.</div>
      <?php elseif (isset($_GET['hata'])): ?><div class="note e">Değerleri kontrol edin; miktar sayı olmalı.</div><?php endif; ?>
    </form>
  </div>
  <div class="card okunur"><h2>Depoda ne var?</h2>
  <?php if (!$stoklar): ?><div class="bos">Depo boş. Gübre reçetesi, buraya girdiğiniz gübreyi hesaba katar.</div><?php endif; ?>
  <?php foreach ($stoklar as $s): $az = $s['alt_sinir'] > 0 && $s['miktar'] <= $s['alt_sinir']; ?>
    <div class="kayit-satiri" style="align-items:center">
      <div style="flex:1;min-width:200px"><b style="font-size:17px"><?= h($s['ad']) ?></b> <span class="chip"><?= h($s['tur']) ?></span><?= $az ? ' <span class="chip e">Azaldı</span>' : '' ?>
        <div style="font-size:22px;font-weight:800"><?= sayi((float) $s['miktar'], 0) ?> <?= h($s['birim']) ?></div></div>
      <form method="post" action="stok.php" style="display:flex;gap:6px;flex-wrap:wrap">
        <input type="hidden" name="stok_id" value="<?= (int) $s['stok_id'] ?>">
        <input class="in" name="adet" inputmode="decimal" placeholder="miktar" aria-label="Miktar" style="width:100px">
        <button class="btn" name="islem" value="giris">+ Aldım</button>
        <button class="btn g" name="islem" value="cikis">− Kullandım</button>
        <button class="btn s g" name="islem" value="sil" onclick="return confirm('Depodan silinsin mi?')">Sil</button>
      </form>
    </div>
  <?php endforeach; ?>
  </div>
</div></div></div></body></html>
