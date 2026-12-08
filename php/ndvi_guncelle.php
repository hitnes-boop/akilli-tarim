<?php
// Uydu verisini günceller (POST: parsel_id): python/ndvi_cek.py betiğini çalıştırır
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';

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
$komut = [getenv('PYTHON') ?: 'python', __DIR__ . '/../python/ndvi_cek.py', DB_YOLU, (string) $pid];
$hata_dosyasi = tempnam(sys_get_temp_dir(), 'ndvi');
$islem = @proc_open($komut, [1 => ['pipe', 'w'], 2 => ['file', $hata_dosyasi, 'w']], $borular);
$sonuc = 'python';
if (is_resource($islem)) {
    $cikti = stream_get_contents($borular[1]);
    fclose($borular[1]);
    proc_close($islem);
    $j = json_decode(trim((string) $cikti), true);
    if (is_array($j)) $sonuc = !empty($j['tamam']) ? 'tamam' : 'veri';
}
if ($sonuc !== 'tamam') error_log('NDVI: ' . substr((string) file_get_contents($hata_dosyasi), -500));
@unlink($hata_dosyasi);

header('Location: detay-uydu.php?id=' . $pid . '&ndvi=' . $sonuc);
exit;
