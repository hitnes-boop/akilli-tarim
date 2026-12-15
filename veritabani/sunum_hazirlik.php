<?php
// Sunumdan önce çalıştırın: her parselin hava, iklim ve toprak verisini önceden çekip veritabanına yazar.
// Kullanım (proje kök klasöründen): php -c php/php.ini veritabani/sunum_hazirlik.php
declare(strict_types=1);
require_once __DIR__ . '/../php/oneri.php';

set_time_limit(0);
$eksik = 0;
foreach (db()->query('SELECT * FROM PARSEL')->fetchAll() as $p) {
    foreach (['hava', 'iklim', 'toprak'] as $ad) servis_durumu($ad, true);   // bekleme işaretlerini temizle
    $hava = hava_guncelle($p);
    $iklim = iklim_al($p) !== null;
    $toprak = soilgrids_toprak($p, 4, 20)['ph'] !== null;
    echo $p['ad'], ': hava ', $hava ? 'tamam' : 'YOK', ' · iklim ', $iklim ? 'tamam' : 'YOK', ' · toprak ', $toprak ? 'tamam' : 'YOK', PHP_EOL;
    if (!$hava || !$iklim || !$toprak) $eksik++;
}
foreach (['hava', 'iklim', 'toprak'] as $ad) servis_durumu($ad, true);
echo $eksik ? "$eksik parselde eksik var; bir süre sonra tekrar çalıştırın." : 'Hazır.', PHP_EOL;
if (is_file(__DIR__ . '/demo_temiz.db')) {
    copy(DB_YOLU, __DIR__ . '/demo_temiz.db');
    echo 'demo_temiz.db güncellendi.', PHP_EOL;
}
