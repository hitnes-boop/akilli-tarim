<?php
// WAMP kurulum kontrolü: PHP sürümü, eklentiler ve veritabanı dosyası uygun mu?
// Adres: http://localhost/akilli-tarim/php/wamp_kontrol.php
// Giriş gerektirmez ve yalnız ortam bilgisi gösterir (parola ya da kullanıcı verisi göstermez).
// Her şey yeşil olunca bu dosyayı silebilirsiniz.
declare(strict_types=1);

require_once __DIR__ . '/python_bul.php';

$db_yolu = __DIR__ . '/../veritabani/akilli_tarim_v1.db';

// [açıklama, tamam mı?, ayrıntı / nasıl düzeltilir]
$kontroller = [
    ['PHP sürümü 8.1 ya da üstü', PHP_VERSION_ID >= 80100, 'Şu an: ' . PHP_VERSION . '. WAMP simgesi > PHP > Sürüm bölümünden 8.1 ya da üstünü seçin.'],
    ['pdo_sqlite eklentisi (veritabanı)', extension_loaded('pdo_sqlite'), 'WAMP simgesi > PHP > PHP uzantıları > pdo_sqlite işaretleyin.'],
    ['sqlite3 eklentisi', extension_loaded('sqlite3'), 'WAMP simgesi > PHP > PHP uzantıları > sqlite3 işaretleyin.'],
    ['mbstring eklentisi (Türkçe metin)', extension_loaded('mbstring'), 'WAMP simgesi > PHP > PHP uzantıları > mbstring işaretleyin.'],
    ['openssl eklentisi (hava ve toprak servisleri)', extension_loaded('openssl'), 'WAMP simgesi > PHP > PHP uzantıları > openssl işaretleyin.'],
    ['allow_url_fopen açık (dış servisler)', (bool) ini_get('allow_url_fopen'), 'php.ini içinde allow_url_fopen = On yapın.'],
    ['Veritabanı dosyası var', is_file($db_yolu), 'veritabani/akilli_tarim_v1.db bulunamadı; proje klasörünü eksiksiz kopyalayın.'],
    ['Veritabanı dosyası yazılabilir', is_file($db_yolu) && is_writable($db_yolu), 'Dosyaya sağ tık > Özellikler > "Salt okunur" işaretini kaldırın.'],
    ['Veritabanı klasörü yazılabilir (SQLite geçici dosya yazar)', is_writable(dirname($db_yolu)), 'veritabani klasörünün salt okunur olmadığından emin olun.'],
    ['Geçici klasör yazılabilir', is_writable(sys_get_temp_dir()), 'Şu an: ' . sys_get_temp_dir()],
];

// Veritabanı gerçekten açılıyor mu?
$db_mesaji = 'denenmedi';
if (extension_loaded('pdo_sqlite') && is_file($db_yolu)) {
    try {
        $pdo = new PDO('sqlite:' . $db_yolu, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $kullanici = (int) $pdo->query('SELECT COUNT(*) FROM KULLANICI')->fetchColumn();
        $parsel = (int) $pdo->query('SELECT COUNT(*) FROM PARSEL')->fetchColumn();
        $db_mesaji = "Açıldı: $kullanici kullanıcı, $parsel parsel.";
        $kontroller[] = ['Veritabanı açılıyor ve okunuyor', true, $db_mesaji];
    } catch (Throwable $e) {
        $kontroller[] = ['Veritabanı açılıyor ve okunuyor', false, 'Hata: ' . $e->getMessage()];
    }
}

// Python yalnızca "Uydu verisini güncelle" düğmesi için gerekir; yoksa diğer her şey çalışır
$python_komutu = python_bul();
$python = $python_komutu !== null ? trim((string) @shell_exec('"' . $python_komutu . '" --version 2>&1')) . ' (' . $python_komutu . ')' : '';
$python_var = $python_komutu !== null;

$hepsi_tamam = !in_array(false, array_column($kontroller, 1), true);
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<title>Akıllı Tarım · WAMP kontrolü</title>
<style>
  body { font-family: Arial, sans-serif; max-width: 820px; margin: 24px auto; padding: 0 14px; color: #1E2B24; }
  table { border-collapse: collapse; width: 100%; }
  td, th { border: 1px solid #ddd; padding: 7px 10px; text-align: left; vertical-align: top; }
  .ok { color: #1c6b3a; font-weight: bold; }
  .yok { color: #b02a1a; font-weight: bold; }
  .kutu { padding: 10px 14px; border-radius: 8px; margin: 14px 0; }
</style>
</head>
<body>
<h1>Akıllı Tarım: WAMP kontrolü</h1>
<div class="kutu" style="background:<?= $hepsi_tamam ? '#e3f1e5' : '#f8dcd6' ?>">
  <?= $hepsi_tamam ? 'Her şey hazır. Giriş sayfasını açabilirsiniz.' : 'Aşağıdaki kırmızı satırları düzeltin, sonra sayfayı yenileyin.' ?>
</div>
<table>
  <tr><th>Kontrol</th><th>Sonuç</th><th>Ayrıntı / çözüm</th></tr>
  <?php foreach ($kontroller as [$ad, $tamam, $ayrinti]): ?>
  <tr>
    <td><?= htmlspecialchars($ad, ENT_QUOTES, 'UTF-8') ?></td>
    <td class="<?= $tamam ? 'ok' : 'yok' ?>"><?= $tamam ? 'Tamam' : 'Sorun' ?></td>
    <td><?= $tamam ? '' : htmlspecialchars($ayrinti, ENT_QUOTES, 'UTF-8') ?><?= $tamam && str_starts_with($ad, 'Veritabanı açılıyor') ? htmlspecialchars($ayrinti, ENT_QUOTES, 'UTF-8') : '' ?></td>
  </tr>
  <?php endforeach; ?>
  <tr>
    <td>Python (yalnız "Uydu verisini güncelle" düğmesi için)</td>
    <td class="<?= $python_var ? 'ok' : 'yok' ?>"><?= $python_var ? 'Tamam' : 'Yok' ?></td>
    <td><?= $python_var ? htmlspecialchars($python, ENT_QUOTES, 'UTF-8') : 'Bulunamadı. Uydu güncelleme düğmesi çalışmaz; site geri kalanıyla çalışır.' ?></td>
  </tr>
</table>
<p>Sunucu: <?= htmlspecialchars((string) ($_SERVER['SERVER_SOFTWARE'] ?? '?'), ENT_QUOTES, 'UTF-8') ?></p>
<p><a href="index.php">Giriş sayfasına git</a></p>
</body>
</html>
