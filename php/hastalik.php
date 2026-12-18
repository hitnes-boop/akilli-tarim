<?php
// Fotoğraftan hastalık / zararlı tahmini (Google Gemini). Kesin teşhis değildir.
declare(strict_types=1);
require_once __DIR__ . '/gunluk_ortak.php';
require_once __DIR__ . '/oneri.php';        // yapay zekâ bağlantısı (yz_ortak.php) buradan yüklenir

$k = rol_gerekli('Çiftçi');
gunluk_tablosu();
$parsel = parsel_sec($k);
$pid = (int) $parsel['parsel_id'];
$sonuc = null;
$hata = null;

const HASTALIK_SISTEMI = 'Sen Türkiye tarımını bilen bir bitki koruma uzmanısın. Sade, yaşlı bir çiftçinin anlayacağı Türkçe yaz. Emin değilsen bunu açıkça söyle. İlaç dozu ve marka yazma.';

// Fotoğrafı yapay zekâya gönderir; döner: cevap dizisi ya da hata metni
function hastalik_sor(string $resim_yolu, string $urun_adi): array|string
{
    $anahtar = yz_anahtar();
    if (!$anahtar) return 'Yapay zekâ anahtarı tanımlı değil (php/yz_anahtar.php).';
    $istek = 'Fotoğraftaki bitkiyi incele. Çiftçinin belirttiği ürün: ' . ($urun_adi !== '' ? $urun_adi : 'belirtilmedi')
        . '. Yalnızca şu JSON biçiminde cevap ver: {"bitki":"","sorun":"<hastalık, zararlı, besin eksikliği, sağlıklı ya da anlaşılamadı>",'
        . '"guven":"düşük|orta|yüksek","belirtiler":"","yapilacaklar":["","",""]}';
    $resim = ['mime' => (string) (getimagesize($resim_yolu)['mime'] ?? ''), 'veri' => base64_encode((string) file_get_contents($resim_yolu))];
    $yanit = yz_servisi_cagir($anahtar, $istek, $resim, HASTALIK_SISTEMI);
    if ($yanit === null) return 'Yapay zekâ servisine ulaşılamadı.';
    $metin = (string) ($yanit['candidates'][0]['content']['parts'][0]['text'] ?? '');
    $bas = strpos($metin, '{');                 // metnin içindeki JSON okunur
    $son = strrpos($metin, '}');
    $d = $bas !== false && $son !== false ? json_decode(substr($metin, $bas, $son - $bas + 1), true) : null;
    if (!is_array($d)) error_log('Hastalik yaniti: ' . substr(json_encode($yanit, JSON_UNESCAPED_UNICODE), 0, 300));
    if (!is_array($d) || !isset($d['sorun'])) return 'Yapay zekâ yanıt veremedi, biraz sonra tekrar deneyin.';
    return $d;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $foto = gunluk_foto_kaydet($_FILES['foto'] ?? null);
    if (!is_string($foto)) {
        $hata = 'Bir fotoğraf seçin: JPG, PNG ya da WEBP, en çok 2 MB.';
    } else {
        $cevap = hastalik_sor(FOTO_KLASORU . '/' . $foto, mb_substr(trim((string) ($_POST['urun'] ?? '')), 0, 60));
        if (is_string($cevap)) {
            $hata = $cevap;
            @unlink(FOTO_KLASORU . '/' . $foto);
        } else {
            $sonuc = $cevap;
            $yazi = 'Yapay zekâ tahmini (güven: ' . ($sonuc['guven'] ?? 'düşük') . '): ' . $sonuc['sorun'] . '. ' . ($sonuc['belirtiler'] ?? '');
            db()->prepare("INSERT INTO GUNLUK (parsel_id, tarih, tur, metin, foto) VALUES (?, ?, 'Hastalık / zararlı', ?, ?)")
                ->execute([$pid, date('Y-m-d'), mb_substr($yazi, 0, 1000), $foto]);
        }
    }
}
$urunler = db()->query('SELECT ad FROM URUN ORDER BY ad')->fetchAll(PDO::FETCH_COLUMN);
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="simge.svg">
<title><?= h(UYGULAMA_ADI) ?> · Hastalık Tanıma</title>
<link rel="stylesheet" href="../prototip/assets/stil.css">
<link rel="stylesheet" href="tam-ekran.css">
</head>
<body>
<div class="app">
<?php yan_menu($k, 'hastalik', $parsel); ?>
<div class="main"><?php ust_bar($k, $parsel['ad'] . ': Hastalık ve Zararlı Tanıma'); ?>
<div class="body">
  <div class="card"><h2>Hasta yaprağın fotoğrafını çekin</h2>
    <form method="post" action="hastalik.php?id=<?= $pid ?>" enctype="multipart/form-data" class="f"
          onsubmit="var b=this.querySelector('button');b.disabled=true;b.textContent='Fotoğraf inceleniyor…'">
      <div class="g2">
        <div><label for="foto">Fotoğraf</label><input class="in" type="file" id="foto" name="foto" accept="image/jpeg,image/png,image/webp" capture="environment" required style="width:100%"></div>
        <div><label for="urun">Bitki (biliyorsanız)</label><select class="in" id="urun" name="urun" style="width:100%"><option value="">Bilmiyorum</option><?php foreach ($urunler as $u) echo '<option>' . h($u) . '</option>'; ?></select></div>
      </div>
      <button class="btn buyukdugme">📷 Fotoğrafı incele</button>
      <div class="sm">Fotoğraf, incelenmek üzere Google'ın yapay zekâ servisine gönderilir. İçinde kişi ya da özel bilgi olmasın.</div>
      <?php if ($hata): ?><div class="note e" role="alert"><?= h($hata) ?></div><?php endif; ?>
    </form>
  </div>
  <?php if ($sonuc): ?>
  <div class="card okunur"><h2><?= h((string) $sonuc['sorun']) ?></h2>
    <p><b><?= h((string) ($sonuc['bitki'] ?? '')) ?></b> · güven: <?= h((string) ($sonuc['guven'] ?? 'düşük')) ?></p>
    <p><?= h((string) ($sonuc['belirtiler'] ?? '')) ?></p>
    <ul><?php foreach ((array) ($sonuc['yapilacaklar'] ?? []) as $y): ?><li><?= h((string) $y) ?></li><?php endforeach; ?></ul>
    <div class="note w">Bu bir yapay zekâ tahminidir, yanılabilir. İlaç kullanmadan önce ziraat mühendisine ya da ilçe tarım müdürlüğüne gösterin.</div>
    <a class="btn g" href="gunluk.php?id=<?= $pid ?>">Tarla günlüğünde gör</a>
  </div>
  <?php endif; ?>
</div></div></div></body></html>
