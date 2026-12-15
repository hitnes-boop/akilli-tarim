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
if ($secili) {
    $st = db()->prepare(
        'SELECT k.kalem_id, k.ad, g.tutar FROM KALEM k
           LEFT JOIN EKIM_GIDER g ON g.kalem_id = k.kalem_id AND g.ekim_id = :e
          ORDER BY k.kalem_id'
    );
    $st->execute([':e' => $secili['ekim_id']]);
    $kalemler = $st->fetchAll();
}
$toplam_da = array_sum(array_map(fn($r) => (float) $r['tutar'], $kalemler));
?>
<!doctype html><html lang="tr"><head><meta charset="utf-8"><title><?= h(UYGULAMA_ADI) ?> · Maliyet</title><link rel="stylesheet" href="../prototip/assets/stil.css"><link rel="stylesheet" href="tam-ekran.css"></head><body><div class="app"><?php yan_menu($k, 'maliyet', $parsel); ?>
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
      <?php // Başabaş verimi: dönüm gideri ÷ kg fiyatı (çiftçinin tahmini yoksa son kayıtlı fiyat)
      $fs = db()->prepare('SELECT COALESCE((SELECT t.fiyat_tl_ton FROM EKIM_TAHMIN t WHERE t.ekim_id = e.ekim_id),
          (SELECT f.fiyat_tl_ton FROM FIYAT f WHERE f.urun_id = e.urun_id ORDER BY f.tarih DESC, f.fiyat_id DESC LIMIT 1)) FROM EKIM e WHERE e.ekim_id = ?');
      $fs->execute([$secili['ekim_id']]);
      $fiyat = (float) $fs->fetchColumn();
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
    <?php
      $t = db()->prepare('SELECT * FROM EKIM_TAHMIN WHERE ekim_id = ?'); $t->execute([$secili['ekim_id']]); $t = $t->fetch() ?: [];
      $v = db()->prepare("SELECT verim_kg_da, il, yil FROM VERIM WHERE urun_id = :u AND il IN (:il, 'Türkiye') ORDER BY il = 'Türkiye', yil DESC LIMIT 1");
      $v->execute([':u' => $secili['urun_id'], ':il' => (string) ($parsel['il'] ?? '')]); $v = $v->fetch();
      $f = db()->prepare('SELECT fiyat_tl_ton FROM FIYAT WHERE urun_id = ? ORDER BY tarih DESC, fiyat_id DESC LIMIT 1'); $f->execute([$secili['urun_id']]); $f = $f->fetchColumn();
    ?>
    <h3 style="margin-top:14px">Kendi tahminim</h3>
    <form method="post" action="tahmin_kaydet.php" class="f">
      <input type="hidden" name="ekim_id" value="<?= (int) $secili['ekim_id'] ?>">
      <div class="g2">
        <div><label for="tv">Verim (kg/dönüm)</label><input class="in" id="tv" name="verim" inputmode="decimal" style="width:100%" value="<?= h((string) ($t['verim_kg_da'] ?? '')) ?>" placeholder="<?= $v ? h(sayi((float) $v['verim_kg_da'], 0) . ' (' . $v['il'] . ' ' . $v['yil'] . ')') : 'kayıt yok, girin' ?>"></div>
        <div><label for="tf">Satış fiyatı (TL/ton)</label><input class="in" id="tf" name="fiyat" inputmode="decimal" style="width:100%" value="<?= h((string) ($t['fiyat_tl_ton'] ?? '')) ?>" placeholder="<?= $f ? h(sayi((float) $f, 0) . ' (kayıtlı)') : 'kayıt yok, girin' ?>"></div>
      </div>
      <button class="btn s" type="submit">Hesapla</button>
      <?php if (($_GET['tahmin'] ?? '') === 'hata'): ?><div class="note e">Pozitif bir sayı girin.</div><?php endif; ?>
    </form>
    <div class="note w" style="margin-top:8px">Tahmindir, garanti değildir. Gelir = alan × verim × fiyat. Boş bıraktığınız alanda kayıtlı il verimi (yoksa Türkiye ortalaması) ve son kayıtlı fiyat kullanılır.</div>
  </div>
</div>
<?php senaryo_karti($secili, $parsel['il'] ?? null, (float) $toplam_da); ?>
<?php oneri_karti($parsel); ?>
<?php grafik_kartlari((int) $secili['urun_id'], $secili['urun'], $parsel['il'] ?? null, $kalemler); ?>
<?php endif; ?>
</div></div></div></body></html>
