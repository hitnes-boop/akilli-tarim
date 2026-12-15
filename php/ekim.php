<?php
// Ekim kaydı ve ekim listesi (M3)
declare(strict_types=1);
require_once __DIR__ . '/ekim_ortak.php';
require_once __DIR__ . '/ekim_rehberi.php';

$k = rol_gerekli('Çiftçi');
$parsel = parsel_sec($k);
$pid = (int) $parsel['parsel_id'];
$urunler = db()->query('SELECT urun_id, ad FROM URUN ORDER BY ad')->fetchAll();
$ekimler = ekim_listesi($pid);

const EKIM_HATALARI = [
    'var'   => 'Bu sezon için ekim zaten kayıtlı.',
    'urun'  => 'Geçerli bir ürün seçin.',
    'sezon' => 'Sezon yılı 2000 ile 2100 arasında olmalı.',
    'tarih' => 'Ekim tarihi geçersiz.',
    'durum' => 'Durum geçersiz.',
];

const HASAT_HATALARI = [
    'var'    => 'Bu ekim için hasat zaten kayıtlı.',
    'durum'  => 'Hasat yalnızca "Ekildi" durumundaki ekim için girilebilir.',
    'tarih'  => 'Hasat tarihi geçersiz ya da gelecekte.',
    'once'   => 'Hasat tarihi ekim tarihinden önce olamaz.',
    'miktar' => 'Miktar sıfırdan büyük bir sayı olmalı.',
    'fiyat'  => 'Satış fiyatı sıfır ya da pozitif bir sayı olmalı.',
];
$hasat_bekleyen = array_values(array_filter($ekimler, fn($e) => $e['durum'] === 'Ekildi'));

// Münavebe: art arda iki sezonda aynı kategoride ürün varsa uyar (iptal edilenler sayılmaz)
$munavebe = null;
foreach ($ekimler as $a) {
    foreach ($ekimler as $b) {
        if ($a['durum'] !== 'İptal' && $b['durum'] !== 'İptal'
            && (int) $b['sezon_yil'] === (int) $a['sezon_yil'] - 1 && $a['kategori'] === $b['kategori']) {
            $munavebe = $b['sezon_yil'] . ' ' . $b['urun'] . ' → ' . $a['sezon_yil'] . ' ' . $a['urun'] . ' (ikisi de ' . $a['kategori'] . ')';
            break 2;
        }
    }
}
?>
<!doctype html><html lang="tr"><head><meta charset="utf-8"><title><?= h(UYGULAMA_ADI) ?> · Ekim</title><link rel="stylesheet" href="../prototip/assets/stil.css"><link rel="stylesheet" href="tam-ekran.css"></head><body><div class="app"><?php yan_menu($k, 'ekim', $parsel); ?>
<div class="main"><?php ust_bar($k, $parsel['ad'] . ': Ekim ve Hasat'); ?>
<div class="body"><?php parsel_harita($parsel); ?>
<div class="row" style="grid-template-columns:1fr 1.5fr">
  <div class="card"><h2>Ekim kaydı</h2>
    <form class="f" method="post" action="ekim_ekle.php">
      <input type="hidden" name="parsel_id" value="<?= $pid ?>">
      <div class="g2">
        <div><label for="urun">Ürün</label><select class="in" id="urun" name="urun_id" required style="width:100%">
          <?php foreach ($urunler as $u): ?><option value="<?= (int) $u['urun_id'] ?>"><?= h($u['ad']) ?></option><?php endforeach; ?>
        </select></div>
        <div><label for="sezon">Sezon</label><input class="in" id="sezon" name="sezon_yil" type="number" min="2000" max="2100" value="<?= date('Y') ?>" required style="width:100%"></div>
      </div>
      <div class="g2">
        <div><label for="tarih">Ekim tarihi (isteğe bağlı)</label><input class="in" id="tarih" name="ekim_tarihi" type="date" style="width:100%"></div>
        <div><label for="durum">Durum</label><select class="in" id="durum" name="durum" style="width:100%"><option>Planlandı</option><option>Ekildi</option></select></div>
      </div>
      <button class="btn" type="submit" style="cursor:pointer">Ekimi kaydet</button>
      <?php if (isset($_GET['hata'])): ?><div class="note e" role="alert"><?= h(EKIM_HATALARI[$_GET['hata']] ?? 'Ekim kaydedilemedi.') ?></div>
      <?php elseif (isset($_GET['tamam'])): ?><div class="note ok">Ekim kaydedildi.</div><?php endif; ?>
    </form>

    <h2 style="margin-top:14px">Hasat kaydı</h2>
    <?php if ($hasat_bekleyen): ?>
    <form class="f" method="post" action="hasat_ekle.php">
      <div><label for="h_ekim">Ekim</label><select class="in" id="h_ekim" name="ekim_id" style="width:100%">
        <?php foreach ($hasat_bekleyen as $e): ?><option value="<?= (int) $e['ekim_id'] ?>"><?= (int) $e['sezon_yil'] ?> · <?= h($e['urun']) ?></option><?php endforeach; ?>
      </select></div>
      <div class="g3">
        <div><label for="h_tarih">Hasat tarihi</label><input class="in" id="h_tarih" name="hasat_tarihi" type="date" max="<?= date('Y-m-d') ?>" required style="width:100%"></div>
        <div><label for="h_miktar">Toplam miktar (kg)</label><input class="in" id="h_miktar" name="miktar_kg" inputmode="decimal" required style="width:100%"></div>
        <div><label for="h_fiyat">Satış (TL/kg)</label><input class="in" id="h_fiyat" name="satis_fiyati" inputmode="decimal" required style="width:100%"></div>
      </div>
      <button class="btn" type="submit" style="cursor:pointer">Hasadı kaydet</button>
    </form>
    <?php else: ?><p class="sm">Hasat bekleyen (Ekildi durumunda) ekim yok.</p><?php endif; ?>
    <?php if (isset($_GET['hasat_hata'])): ?><div class="note e" role="alert" style="margin-top:6px"><?= h(HASAT_HATALARI[$_GET['hasat_hata']] ?? 'Hasat kaydedilemedi.') ?></div>
    <?php elseif (isset($_GET['hasat_tamam'])): ?><div class="note ok" style="margin-top:6px">Hasat kaydedildi.</div><?php endif; ?>
  </div>
  <div class="card"><h2>Ekimler</h2>
    <?php if (!$ekimler): ?><p class="sm">Henüz ekim kaydı yok.</p><?php else: ?>
    <table><tr><th>Sezon</th><th>Ürün</th><th>Durum</th><th>Ekim</th><th class="num">Toplam gider</th><th></th></tr>
    <?php foreach ($ekimler as $e): ?>
      <tr><td><?= (int) $e['sezon_yil'] ?></td><td><b><?= h($e['urun']) ?></b></td>
        <td><span class="chip<?= $e['durum'] === 'Planlandı' ? ' w' : '' ?>"><?= h($e['durum']) ?></span></td>
        <td><?= $e['ekim_tarihi'] ? h(date_create($e['ekim_tarihi'])->format('d.m.Y')) : '—' ?></td>
        <td class="num"><?= (float) $e['toplam_gider_tl'] > 0 ? tl($e['toplam_gider_tl']) : 'girilmedi' ?></td>
        <td style="white-space:nowrap"><a class="btn s g" href="maliyet.php?id=<?= $pid ?>&amp;ekim=<?= (int) $e['ekim_id'] ?>">Gider gir</a>
        <?php if ($e['durum'] === 'Planlandı'): ?>
          <form method="post" action="ekim_islem.php" style="display:inline"><input type="hidden" name="ekim_id" value="<?= (int) $e['ekim_id'] ?>">
            <button class="btn s" name="islem" value="ekildi">Ekildi</button>
            <button class="btn s g" name="islem" value="sil" onclick="return confirm('Planlanan ekim silinsin mi?')">Sil</button></form>
        <?php endif; ?></td></tr>
    <?php endforeach; ?>
    </table>
    <?php $hasatlar = array_filter($ekimler, fn($e) => $e['hasat_tarihi'] !== null); ?>
    <?php if ($hasatlar): ?>
    <h2 style="margin-top:14px">Hasat sonuçları</h2>
    <table><tr><th>Sezon</th><th>Ürün</th><th>Hasat</th><th class="num">Miktar</th><th class="num">Gelir</th><th class="num">Gerçekleşen kâr</th></tr>
    <?php foreach ($hasatlar as $e): ?>
      <tr><td><?= (int) $e['sezon_yil'] ?></td><td><b><?= h($e['urun']) ?></b></td>
        <td><?= h(date_create($e['hasat_tarihi'])->format('d.m.Y')) ?></td>
        <td class="num"><?= sayi((float) $e['miktar_kg'], 0) ?> kg</td>
        <td class="num"><?= tl($e['gerceklesen_gelir_tl']) ?></td>
        <td class="num"><b><?= (float) $e['toplam_gider_tl'] > 0 ? tl($e['gerceklesen_kar_tl']) : 'gider girilmedi' ?></b></td></tr>
    <?php endforeach; ?>
    </table>
    <?php endif; ?>
    <?php endif; ?>
    <?php if ($munavebe !== null): ?><div class="note w" style="margin-top:8px"><b>Münavebe:</b> <?= h($munavebe) ?>. Ürün sırasını değiştirmek düşünülebilir.</div><?php endif; ?>
  </div>
</div>
<?php
  $adlar = array_column($urunler, 'ad');
  $rehber = in_array($_GET['rehber'] ?? '', $adlar, true) ? $_GET['rehber'] : ($ekimler[0]['urun'] ?? $adlar[0]);
?>
<form method="get" action="ekim.php" class="card" style="display:flex;gap:10px;align-items:center" id="rehber">
  <input type="hidden" name="id" value="<?= $pid ?>">
  <label for="r_urun"><b>Ekim rehberini gör:</b></label>
  <select class="in" id="r_urun" name="rehber" onchange="this.form.submit()"><?php foreach ($adlar as $a): ?><option<?= $a === $rehber ? ' selected' : '' ?>><?= h($a) ?></option><?php endforeach; ?></select>
  <button class="btn s" type="submit">Göster</button>
</form>
<?php ekim_rehberi_karti($parsel, $rehber); ?>
</div></div></div></body></html>
