<?php
// Zamanlanmış görev: bildirimi açık her çiftçiye günün uyarılarını gönderir (site kapalıyken de çalışır).
// Elle çalıştırma:  php -c php/php.ini veritabani/bildirim_calistir.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../php/bildirim_ortak.php';

bildirim_tablosu();
$gonderilen = 0;
foreach (db()->query('SELECT kullanici_id FROM BILDIRIM')->fetchAll(PDO::FETCH_COLUMN) as $id) {
    $gonderilen += (int) gunluk_bildirim((int) $id);
}
echo date('d.m.Y H:i'), ' gönderilen bildirim: ', $gonderilen, PHP_EOL;
