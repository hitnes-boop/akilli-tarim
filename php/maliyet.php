<?php
// Gider girişi ve tahmini gelir/kâr özeti (M3)
declare(strict_types=1);
require_once __DIR__ . '/senaryo.php';
require_once __DIR__ . '/grafik.php';
require_once __DIR__ . '/oneri.php';

$k = rol_gerekli('Çiftçi');
$parsel = parsel_sec($k);
$pid = (int) $parsel['parsel_id'];
$ekimler = ekim_listesi($pid);

// ?ekim= bu parselin ekimi değilse en yeni ekim seçilir
$istenen = filter_var($_GET['ekim'] ?? null, FILTER_VALIDATE_INT);
$secili = $ekimler[0] ?? null;
foreach ($ekimler as $e) {
    if ((int) $e['ekim_id'] === $istenen) $secili = $e;
}

$kalemler = [];
$tahmin = [];            // çiftçinin kendi verim ve fiyat beklentisi
$bolge_verimi = null;    // ilin (yoksa Türkiye'nin) kayıtlı verimi
$son_fiyat = false;      // ürünün en son kayıtlı fiyatı
$fiyat = 0.0;            // başabaş hesabında kullanılan fiyat: çiftçinin tahmini, yoksa son kayıtlı fiyat
if ($secili) {
    $st = db()->prepare(
        'SELECT k.kalem_id, k.ad, g.tutar FROM KALEM k
           LEFT JOIN EKIM_GIDER g ON g.kalem_id = k.kalem_id AND g.ekim_id = :e
          ORDER BY k.kalem_id'
    );
    $st->execute([':e' => $secili['ekim_id']]);
    $kalemler = $st->fetchAll();
    $tahmin = ekim_tahmini((int) $secili['ekim_id']);
    $bolge_verimi = bolge_verimi((int) $secili['urun_id'], $parsel['il'] ?? null);
    $son_fiyat = son_fiyat((int) $secili['urun_id']);
    $fiyat = (float) ($tahmin['fiyat_tl_ton'] ?? $son_fiyat);
}
$toplam_da = array_sum(array_map(fn($r) => (float) $r['tutar'], $kalemler));
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="simge.svg">
<title><?= h(UYGULAMA_ADI) ?> · Maliyet</title>
<link rel="stylesheet" href="../prototip/assets/stil.css">
<link rel="stylesheet" href="tam-ekran.css">
</head>
<body>
<div class="app">
<?php yan_menu($k, 'maliyet', $parsel); ?>
<div class="main"><?php ust_bar($k, $parsel['ad'] . ': Maliyet ve Kâr'); ?>
<div class="body"><?php parsel_harita($parsel); ?>
<?php if (!$secili): ?>
  <div class="card"><p class="sm">Gider girmek için önce bir ekim kaydedin.</p><a class="btn" href="ekim.php?id=<?= $pid ?>">Ekim kaydet</a></div>
<?php else: ?>
<div class="row" style="grid-template-columns:1fr 1.2fr">
  <div class="card"><h2>Gider girişi (TL/dönüm)</h2>
    <form method="get" action="maliyet.php" class="f">
      <input type="hidden" name="id" value="<?= $pid ?>">
      <div><label for="ekim">Ekim</label><select class="in" id="ekim" name="ekim" style="width:100%" onchange="this.form.submit()">
        <?php foreach ($ekimler as $e): ?><option value="<?= (int) $e['ekim_id'] ?>"<?= $e['ekim_id'] === $secili['ekim_id'] ? ' selected' : '' ?>><?= (int) $e['sezon_yil'] ?> · <?= h($e['urun']) ?></option><?php endforeach; ?>
      </select></div>
      <noscript><button class="btn s">Seç</button></noscript>
    </form>
    <form method="post" action="gider_kaydet.php" class="f" style="margin-top:8px">
      <input type="hidden" name="ekim_id" value="<?= (int) $secili['ekim_id'] ?>">
      <div class="g2">
      <?php foreach ($kalemler as $r): $kid = (int) $r['kalem_id']; ?>
        <div><label for="g<?= $kid ?>"><?= h($r['ad']) ?></label><input class="in" id="g<?= $kid ?>" name="gider[<?= $kid ?>]" inputmode="decimal" style="width:100%" value="<?= $r['tutar'] === null ? '' : h(str_replace('.', ',', (string) (float) $r['tutar'])) ?>"></div>
      <?php endforeach; ?>
      </div>
      <button class="btn" type="submit" style="cursor:pointer">Giderleri kaydet</button>
      <?php if (isset($_GET['hata'])): ?><div class="note e" role="alert">Gider sıfır ya da pozitif bir sayı olmalı. Hiçbir değer kaydedilmedi.</div>
      <?php elseif (isset($_GET['tamam'])): ?><div class="note ok">Giderler kaydedildi.</div><?php endif; ?>
    </form>
  </div>
  <div class="card"><h2><?= (int) $secili['sezon_yil'] ?> <?= h($secili['urun']) ?>: özet</h2>
    <table>
      <tr><td>Dönüm başına gider</td><td class="num"><?= tl($toplam_da) ?></td></tr>
      <tr><td>Toplam gider (<?= sayi((float) $secili['alan_da']) ?> dönüm)</td><td class="num"><?= tl($secili['toplam_gider_tl']) ?></td></tr>
      <tr><td>Tahmini gelir</td><td class="num"><?= tl($secili['tahmini_gelir_tl']) ?></td></tr>
      <?php // Başabaş verimi: dönüm gideri ÷ kg fiyatı
      if ($fiyat > 0 && $toplam_da > 0): ?>
      <tr><td>Başabaş verimi (zarar etmemek için)</td><td class="num"><?= sayi($toplam_da / ($fiyat / 1000), 0) ?> kg/dönüm</td></tr>
      <?php endif; ?>
      <tr><td><b>Tahmini kâr</b></td><td class="num"><b><?= $toplam_da > 0 ? tl($secili['tahmini_kar_tl']) : 'gider girilmedi' ?></b></td></tr>
    </table>
    <?php if ($secili['hasat_tarihi'] !== null):
        $tam = $toplam_da > 0;
        $fark = $tam && $secili['tahmini_kar_tl'] !== null ? (float) $secili['gerceklesen_kar_tl'] - (float) $secili['tahmini_kar_tl'] : null; ?>
    <h2 style="margin-top:14px">Hasat sonrası: tahmin ve gerçekleşen</h2>
    <table><tr><th></th><th class="num">Tahmini</th><th class="num">Gerçekleşen</th></tr>
      <tr><td>Gelir</td><td class="num"><?= tl($secili['tahmini_gelir_tl']) ?></td><td class="num"><?= tl($secili['gerceklesen_gelir_tl']) ?></td></tr>
      <tr><td><b>Kâr</b></td><td class="num"><?= $tam ? tl($secili['tahmini_kar_tl']) : 'gider girilmedi' ?></td><td class="num"><b><?= $tam ? tl($secili['gerceklesen_kar_tl']) : 'gider girilmedi' ?></b></td></tr>
    </table>
    <?php if ($fark !== null): ?><div class="sm" style="margin-top:4px">Gerçekleşen kâr, tahminden <?= tl(abs($fark)) ?> <?= $fark >= 0 ? 'yüksek' : 'düşük' ?>. Tahmin bugünkü kayıtlı verim ve fiyata göredir.</div><?php endif; ?>
    <?php endif; ?>
    <h3 style="margin-top:14px">Kendi tahminim</h3>
    <form method="post" action="tahmin_kaydet.php" class="f">
      <input type="hidden" name="ekim_id" value="<?= (int) $secili['ekim_id'] ?>">
      <div class="g2">
        <div><label for="tv">Verim (kg/dönüm)</label><input class="in" id="tv" name="verim" inputmode="decimal" style="width:100%" value="<?= h((string) ($tahmin['verim_kg_da'] ?? '')) ?>" placeholder="<?= $bolge_verimi ? h(sayi((float) $bolge_verimi['verim_kg_da'], 0) . ' (' . $bolge_verimi['il'] . ' ' . $bolge_verimi['yil'] . ')') : 'kayıt yok, girin' ?>"></div>
        <div><label for="tf">Satış fiyatı (TL/ton)</label><input class="in" id="tf" name="fiyat" inputmode="decimal" style="width:100%" value="<?= h((string) ($tahmin['fiyat_tl_ton'] ?? '')) ?>" placeholder="<?= $son_fiyat ? h(sayi((float) $son_fiyat, 0) . ' (kayıtlı)') : 'kayıt yok, girin' ?>"></div>
      </div>
      <button class="btn s" type="submit">Hesapla</button>
      <?php if (($_GET['tahmin'] ?? '') === 'hata'): ?><div class="note e">Pozitif bir sayı girin.</div><?php endif; ?>
    </form>
    <div class="note w" style="margin-top:8px">Tahmindir, garanti değildir. Gelir = alan × verim × fiyat. Boş bıraktığınız alanda kayıtlı il verimi (yoksa Türkiye ortalaması) ve son kayıtlı fiyat kullanılır.</div>
  </div>
</div>
<?php senaryo_karti($secili, $parsel['il'] ?? null, (float) $toplam_da); ?>
<div class="card" style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
  <span>Bu tarla için hangi ürünün daha uygun olduğunu görmek ister misiniz?</span><a class="btn g" href="detay-toprak.php?id=<?= $pid ?>">Ürün karşılaştırmasını aç</a></div>
<?php grafik_kartlari((int) $secili['urun_id'], $secili['urun'], $parsel['il'] ?? null, $kalemler); ?>
<?php endif; ?>
</div></div></div></body></html>
