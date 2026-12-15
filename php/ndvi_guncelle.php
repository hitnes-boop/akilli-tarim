<?php
// Uydu verisini günceller (POST: parsel_id): python/ndvi_cek.py betiğini çalıştırır
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';
require_once __DIR__ . '/python_bul.php';

$k = rol_gerekli('Çiftçi');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: panel.php'); exit; }

$pid = filter_var($_POST['parsel_id'] ?? null, FILTER_VALIDATE_INT);
if (!is_int($pid) || !in_array($pid, array_map('intval', array_column(parsel_listesi($k), 'parsel_id')), true)) {
    header('Location: panel.php');
    exit;
}

set_time_limit(150);
session_write_close();                       // uzun işlem oturumu kilitlemesin

// Kabuk kullanılmaz: komut dizi olarak verilir
$komut = [python_bul() ?? 'python', __DIR__ . '/../python/ndvi_cek.py', DB_YOLU, (string) $pid];
$hata_dosyasi = tempnam(sys_get_temp_dir(), 'ndvi');
$cikti_dosyasi = tempnam(sys_get_temp_dir(), 'ndvi');
$islem = servis_kapali('ndvi') ? false : @proc_open($komut, [1 => ['file', $cikti_dosyasi, 'w'], 2 => ['file', $hata_dosyasi, 'w']], $borular);
$sonuc = servis_kapali('ndvi') ? 'veri' : 'python';
if (is_resource($islem)) {
    // En çok 60 saniye beklenir; uydu servisi takılırsa site donmasın
    $bitis = time() + 60;
    while (proc_get_status($islem)['running'] && time() < $bitis) usleep(200000);
    $asti = proc_get_status($islem)['running'];
    if ($asti) proc_terminate($islem);
    proc_close($islem);
    $j = json_decode(trim((string) file_get_contents($cikti_dosyasi)), true);
    if (is_array($j)) $sonuc = !empty($j['tamam']) ? 'tamam' : 'veri';
    elseif ($asti) $sonuc = 'veri';
    servis_durumu('ndvi', !$asti);
}
@unlink($cikti_dosyasi);
if ($sonuc !== 'tamam') error_log('NDVI: ' . substr((string) file_get_contents($hata_dosyasi), -500));
@unlink($hata_dosyasi);

header('Location: detay-uydu.php?id=' . $pid . '&ndvi=' . $sonuc);
exit;
