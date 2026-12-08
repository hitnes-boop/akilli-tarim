<?php
// Uygulama ayarları
declare(strict_types=1);

const DB_YOLU = __DIR__ . '/../veritabani/akilli_tarim_v1.db';
const UYGULAMA_ADI = 'Akıllı Tarım';
const OTURUM_ADI = 'akilli_tarim';

// Yönlendirme hedefleri (rol → sayfa)
const ROL_SAYFA = [
    'Çiftçi'   => 'panel.php',
    'Danışman' => 'danisman.php',
    'Yönetici' => 'yonetim.php',
];

// Kayıt formundan seçilebilen roller (Yönetici hesabı dışarıdan açılamaz)
const KAYIT_ROLLERI = ['Çiftçi', 'Danışman'];

// Hatalar ekrana basılmaz, sunucu penceresine yazılır
ini_set('display_errors', '0');
ini_set('log_errors', '1');
date_default_timezone_set('Europe/Istanbul');
error_reporting(E_ALL);
