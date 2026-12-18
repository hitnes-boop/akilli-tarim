<?php
// Gübre reçetesi: tahlil sonucunu gir → eksikler, kaç kilo gübre ve ne zaman verileceği
declare(strict_types=1);
require_once __DIR__ . '/gubre_ortak.php';
require_once __DIR__ . '/gorev_ortak.php';
require_once __DIR__ . '/stok_ortak.php';
require_once __DIR__ . '/olcum.php';       // tarih_tr()

$k = rol_gerekli('Çiftçi');
tahlil_tablosu();
gorev_tablosu();
$parsel = parsel_sec($k);
$pid = (int) $parsel['parsel_id'];
$urunler = db()->query('SELECT ad, ph_min, ph_max FROM URUN ORDER BY ad')->fetchAll(PDO::FETCH_UNIQUE);
$bolge = il_bolgesi((string) ($parsel['il'] ?? ''));
$sayi_al = function (string $ad, float $en_cok): ?float {
    $s = str_replace(',', '.', trim((string) ($_POST[$ad] ?? '')));
    return is_numeric($s) && (float) $s >= 0 && (float) $s <= $en_cok ? (float) $s : null;
};
$oku = db()->prepare('SELECT * FROM TAHLIL WHERE parsel_id = ?');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['islem'] ?? '') === 'tahlil') {
    $om = $sayi_al('organik', 100); $p = $sayi_al('fosfor', 500); $ka = $sayi_al('potasyum', 1000); $ph = $sayi_al('ph', 14);
    $urun = (string) ($_POST['urun'] ?? '');
    $tarih = (string) ($_POST['ekim_tarihi'] ?? '');
    $t = DateTime::createFromFormat('!Y-m-d', $tarih);
    if ($om === null || $p === null || $ka === null || !isset($urunler[$urun]) || !$t || $t->format('Y-m-d') !== $tarih) {
        header('Location: gubre.php?id=' . $pid . '&hata=1');
        exit;
    }
    db()->prepare('INSERT OR REPLACE INTO TAHLIL VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$pid, $om, $p, $ka, $ph, $urun, ($_POST['sulu'] ?? '') === '1' ? 1 : 0, $tarih, date('Y-m-d')]);
    // Tahlildeki pH toprak ölçümlerine de işlenir: ürün önerisi ve "sıradaki adım" aynı veriyi görür
    if ($ph !== null) {
        db()->prepare("DELETE FROM TOPRAK_OLCUM WHERE parsel_id = ? AND yontem = 'Laboratuvar' AND olcum_tarihi = ?")->execute([$pid, date('Y-m-d')]);
        db()->prepare("INSERT INTO TOPRAK_OLCUM (parsel_id, yontem, ph, olcum_tarihi) VALUES (?, 'Laboratuvar', ?, ?)")->execute([$pid, $ph, date('Y-m-d')]);
    }
    header('Location: gubre.php?id=' . $pid . '#sonuc');
    exit;
}

$oku->execute([$pid]);
$tah = $oku->fetch() ?: null;
$sonuc = null;
if ($tah && $bolge) {
    $sulu = (bool) $tah['sulu'];
    $n = gubre_miktari('N', $bolge, $tah['urun'], $sulu, (float) $tah['organik']);
    $p = gubre_miktari('P', $bolge, $tah['urun'], $sulu, (float) $tah['fosfor']);
    $ka = gubre_miktari('K', $bolge, $tah['urun'], $sulu, (float) $tah['potasyum']);
    if ($n !== null && $p !== null) $sonuc = ['n' => $n, 'p' => $p, 'k' => $ka, 'recete' => gubre_recetesi($n, $p, (int) $ka)];
}

// "Takvime ekle": iki gübreleme işi açılır (aynısı varsa yenisi yazılır)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['islem'] ?? '') === 'takvim' && $sonuc) {
    db()->prepare("DELETE FROM GOREV WHERE parsel_id = ? AND yapildi = 0 AND aciklama LIKE 'Reçete:%'")->execute([$pid]);
    $ekle = db()->prepare("INSERT INTO GOREV (parsel_id, tur, tarih, aciklama) VALUES (?, 'Gübreleme', ?, ?)");
    foreach (['ekim' => $tah['ekim_tarihi'], 'ust' => ust_gubre_tarihi($tah['urun'], $tah['ekim_tarihi'])] as $donem => $gun) {
        if (!$sonuc['recete'][$donem]) continue;
        $parcalar = [];
        foreach ($sonuc['recete'][$donem] as $ad => $kg) $parcalar[] = sayi($kg * (float) $parsel['alan_da'], 0) . ' kg ' . $ad;
        $ekle->execute([$pid, $gun, 'Reçete: ' . ($donem === 'ekim' ? 'ekimle birlikte ' : 'üst gübre ') . implode(', ', $parcalar)]);
    }
    header('Location: gorevler.php?id=' . $pid . '&recete=1');
    exit;
}

$v = fn(string $a): string => $tah && $tah[$a] !== null ? str_replace('.', ',', (string) (float) $tah[$a]) : '';
$secili_urun = $tah['urun'] ?? 'Buğday';
$alan = (float) $parsel['alan_da'];
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="simge.svg">
<title><?= h(UYGULAMA_ADI) ?> · Gübre Reçetesi</title>
<link rel="stylesheet" href="../prototip/assets/stil.css">
<link rel="stylesheet" href="tam-ekran.css">
</head>
<body>
<div class="app">
<?php yan_menu($k, 'gubre', $parsel); ?>
<div class="main"><?php ust_bar($k, $parsel['ad'] . ': Gübre Reçetesi'); ?>
<div class="body">
  <div class="card"><h2>1. Tahlil kâğıdındaki değerleri yazın</h2>
    <form method="post" action="gubre.php?id=<?= $pid ?>" class="f">
      <div class="g3">
        <div><label for="organik">Organik madde (%)</label><input class="in" id="organik" name="organik" inputmode="decimal" required value="<?= h($v('organik')) ?>" placeholder="örnek: 1,4" style="width:100%"></div>
        <div><label for="fosfor">Fosfor, P₂O₅ (kg/dönüm)</label><input class="in" id="fosfor" name="fosfor" inputmode="decimal" required value="<?= h($v('fosfor')) ?>" placeholder="örnek: 4" style="width:100%"></div>
        <div><label for="potasyum">Potasyum, K₂O (kg/dönüm)</label><input class="in" id="potasyum" name="potasyum" inputmode="decimal" required value="<?= h($v('potasyum')) ?>" placeholder="örnek: 22" style="width:100%"></div>
      </div>
      <div class="g3">
        <div><label for="ph">pH (varsa)</label><input class="in" id="ph" name="ph" inputmode="decimal" value="<?= h($v('ph')) ?>" style="width:100%"></div>
        <div><label for="urun">Ne ekeceksiniz?</label><select class="in" id="urun" name="urun" style="width:100%"><?php foreach ($urunler as $ad => $u): ?><option<?= $ad === $secili_urun ? ' selected' : '' ?>><?= h($ad) ?></option><?php endforeach; ?></select></div>
        <div><label for="ekim_tarihi">Ekim tarihi</label><input class="in" type="date" id="ekim_tarihi" name="ekim_tarihi" required value="<?= h($tah['ekim_tarihi'] ?? date('Y-m-d')) ?>" style="width:100%"></div>
      </div>
      <div><label><input type="checkbox" name="sulu" value="1"<?= !empty($tah['sulu']) ? ' checked' : '' ?>> Tarlayı sulayabiliyorum</label></div>
      <button class="btn buyukdugme" name="islem" value="tahlil">Reçetemi göster</button>
      <?php if (isset($_GET['hata'])): ?><div class="note e">Değerleri sayı olarak yazın (örnek: 1,4).</div><?php endif; ?>
    </form>
  </div>

  <?php if (!$bolge): ?>
    <div class="note w">Bu tarlanın ili seçilmemiş; bölgesel gübre tablosu kullanılamıyor.</div>
  <?php elseif ($tah && !$sonuc): ?>
    <div class="note w" id="sonuc"><?= h($bolge) ?> bölgesi tablosunda <b><?= h($tah['urun']) ?></b> (<?= $tah['sulu'] ? 'sulu' : 'kuru' ?>) için değer yok. İl tarım müdürlüğüne danışın.</div>
  <?php elseif ($sonuc): $r = $sonuc['recete']; $u = $urunler[$tah['urun']]; ?>
  <div class="card okunur" id="sonuc"><h2>2. Toprağınızda ne eksik?</h2>
    <div class="eksikler">
      <?php foreach (['Azot (N)' => $sonuc['n'], 'Fosfor (P₂O₅)' => $sonuc['p'], 'Potasyum (K₂O)' => $sonuc['k']] as $ad => $kg): ?>
        <div class="<?= $kg === null ? '' : ($kg > 0 ? 'eksik' : 'tamam') ?>"><b><?= h($ad) ?></b>
          <span><?= $kg === null ? 'Tabloda yok' : ($kg > 0 ? 'Eksik' : 'Yeterli') ?></span>
          <small><?= $kg === null ? '—' : ($kg > 0 ? 'Dönüme ' . $kg . ' kg saf madde verin' : 'Bu yıl gerek yok') ?></small></div>
      <?php endforeach; ?>
    </div>
    <?php if ($tah['ph'] !== null && $u['ph_min'] !== null): $ph = (float) $tah['ph']; ?>
      <div class="note <?= $ph < $u['ph_min'] || $ph > $u['ph_max'] ? 'w' : 'ok' ?>">pH <?= sayi($ph) ?>. <?= h($tah['urun']) ?> için uygun aralık <?= sayi((float) $u['ph_min']) ?>–<?= sayi((float) $u['ph_max']) ?><?= $ph < $u['ph_min'] ? '; toprağınız bu ürün için asitli.' : ($ph > $u['ph_max'] ? '; toprağınız bu ürün için kireçli/bazik.' : '; uygun.') ?></div>
    <?php endif; ?>
    <?php if (in_array($tah['urun'], ['Kuru fasulye', 'Soya'], true)): ?><div class="note ok">Baklagil: rehber, azotlu gübre yerine tohumun bakteri kültürüyle aşılanmasını öneriyor.</div><?php endif; ?>
  </div>

  <div class="card okunur"><h2>3. Ne zaman, ne kadar gübre?</h2>
    <?php foreach (['ekim' => ['Ekimle birlikte', $tah['ekim_tarihi']], 'ust' => ['Üst gübre' . (in_array($tah['urun'], GUZLUK_URUNLER, true) ? ' (kardeşlenme döneminde)' : ''), ust_gubre_tarihi($tah['urun'], $tah['ekim_tarihi'])]] as $donem => [$baslik, $gun]): if (!$r[$donem]) continue; ?>
      <h3><?= h($baslik) ?> · <?= h(tarih_tr($gun)) ?></h3>
      <table class="recete"><tr><th>Gübre</th><th class="num">Dönüme</th><th class="num">Tarlanıza (<?= sayi($alan) ?> dönüm)</th><th class="num">50 kg'lık torba</th></tr>
      <?php foreach ($r[$donem] as $ad => $kg): ?><tr><td><b><?= h($ad) ?></b><?php $var = stok_kg($k['id'], $ad); if ($var > 0): ?><div class="sm">depoda <?= sayi($var, 0) ?> kg<?= $var >= $kg * $alan ? ' (yeter)' : ', ' . sayi($kg * $alan - $var, 0) . ' kg eksik' ?></div><?php endif; ?></td><td class="num"><?= sayi($kg) ?> kg</td><td class="num"><b><?= sayi($kg * $alan, 0) ?> kg</b></td><td class="num"><b><?= (int) ceil($kg * $alan / 50) ?></b> torba</td></tr><?php endforeach; ?>
      </table>
    <?php endforeach; ?>
    <form method="post" action="gubre.php?id=<?= $pid ?>" style="margin-top:14px"><button class="btn buyukdugme" name="islem" value="takvim">⏰ Takvime ekle ve telefona alarm kur</button></form>
    <div class="sm" style="margin-top:10px">Kaynak: <a href="<?= h(GUBRE_KAYNAK_URL) ?>" target="_blank" rel="noopener" style="text-decoration:underline"><?= h(GUBRE_KAYNAK_ADI) ?></a>, <?= h($bolge) ?> bölgesi çizelgesi. Fosfor Olsen yöntemine göredir. Üst gübre tarihi yaklaşıktır; tarlanızın durumuna göre kaydırın ve uygulamadan önce ziraat mühendisine danışın.</div>
  </div>
  <?php endif; ?>
</div></div></div></body></html>
