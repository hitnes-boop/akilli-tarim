<?php
// PDO / SQLite bağlantısı
declare(strict_types=1);
require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        if (!is_file(DB_YOLU)) {
            http_response_code(500);
            exit('Veritabanı dosyası bulunamadı.');
        }
        $pdo = new PDO('sqlite:' . DB_YOLU, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON'); // şema bunu bağlantı başına bekliyor
    }
    return $pdo;
}

// Yanıt vermeyen dış servis 10 dakika tekrar çağrılmaz: PHP'nin yerleşik sunucusu tek iş parçacıklıdır,
// her bekleyen istek bütün siteyi dondurur.
function servis_kapali(string $ad): bool
{
    $f = sys_get_temp_dir() . '/akilli_tarim_' . $ad;
    clearstatcache(true, $f);
    return is_file($f) && filemtime($f) > time() - 600;
}

function servis_durumu(string $ad, bool $calisiyor): void
{
    $f = sys_get_temp_dir() . '/akilli_tarim_' . $ad;
    if ($calisiyor) @unlink($f); else @touch($f);
}
