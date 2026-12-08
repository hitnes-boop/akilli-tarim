<?php
// Kaynak durumu ve CSV içe aktarma (yalnızca Yönetici)
declare(strict_types=1);
require_once __DIR__ . '/olcum.php';

$k = rol_gerekli('Yönetici');
$kaynaklar = db()->query('SELECT * FROM KAYNAK ORDER BY kaynak_id')->fetchAll();
$guvenli = fn(string $u): bool => str_starts_with($u, 'https://');

$mesajlar = [
    'tur' => 'Veri türü geçersiz.', 'kaynak' => 'Türe uygun bir kaynak seçin.', 'dosya' => 'Dosya okunamadı (en çok 200 KB).',
    'baslik' => 'CSV başlığı beklenenle aynı değil; içe aktarma reddedildi.', 'satir' => 'Hatalı satır var; hiçbir şey yazılmadı.',
];
$csv = (string) ($_GET['csv'] ?? '');
$satir = (int) ($_GET['satir'] ?? 0);
?>
<!doctype html><html lang="tr"><head><meta charset="utf-8"><title><?= h(UYGULAMA_ADI) ?> · Kaynaklar</title><link rel="stylesheet" href="../prototip/assets/stil.css"><link rel="stylesheet" href="tam-ekran.css"></head><body><div class="app"><?php yan_menu($k, 'kaynaklar'); ?>
<div class="main"><?php ust_bar($k, 'Veriler Nereden Geliyor?'); ?>
<div class="body">
  <div class="card"><h2>Kaynakların durumu</h2>
    <table><tr><th>Kaynak</th><th>Tür</th><th>Durum</th><th>Son başarı</th></tr>
    <?php foreach ($kaynaklar as $r): $s = $r['durum'] === 'Çalışıyor' ? '' : ($r['durum'] === 'Önbellekte' ? ' w' : ' e'); ?>
      <tr><td><?php if ($guvenli($r['url'])): ?><a href="<?= h($r['url']) ?>" target="_blank" rel="noopener" style="text-decoration:underline"><?= h($r['ad']) ?></a><?php else: ?><?= h($r['ad']) ?><?php endif; ?></td>
        <td><?= h($r['tur']) ?></td><td><span class="chip<?= $s ?>"><?= h($r['durum']) ?></span></td><td><?= h(tarih_tr($r['son_basari'])) ?></td></tr>
    <?php endforeach; ?></table>
  </div>

  <div class="card"><h2>CSV içe aktarma</h2>
    <div class="sm" style="margin-bottom:10px">Ayraç noktalı virgül. Fiyat başlığı: <b>urun;fiyat_tl_ton;tarih</b> · Verim başlığı: <b>urun;il;yil;verim_kg_da</b></div>
    <form method="post" action="csv_ice_aktar.php" enctype="multipart/form-data" class="f">
      <div class="g3">
        <div><label for="tur">Veri türü</label><select class="in" id="tur" name="tur" style="width:100%"><option value="fiyat">Alım fiyatı</option><option value="verim">Verim</option></select></div>
        <div><label for="kaynak">Kaynak</label><select class="in" id="kaynak" name="kaynak_id" style="width:100%">
          <?php foreach ($kaynaklar as $r) if (in_array($r['tur'], ['Fiyat', 'Verim'], true)): ?><option value="<?= (int) $r['kaynak_id'] ?>"><?= h($r['tur'] . ': ' . $r['ad']) ?></option><?php endif; ?></select></div>
        <div><label for="dosya">CSV dosyası</label><input class="in" id="dosya" type="file" name="dosya" accept=".csv" required style="width:100%"></div>
      </div>
      <button class="btn" type="submit" style="justify-self:start">İçe aktar</button>
      <?php if ($csv === 'tamam'): ?><div class="note ok"><?= $satir ?> satır içe aktarıldı.</div>
      <?php elseif (isset($mesajlar[$csv])): ?><div class="note e"><?= h($mesajlar[$csv]) ?><?= $csv === 'satir' ? ' (satır ' . $satir . ')' : '' ?></div><?php endif; ?>
    </form>
  </div>
</div></div></div></body></html>
