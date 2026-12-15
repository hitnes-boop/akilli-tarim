<?php
// Yapay zekâ verim tahminini üretir (POST: parsel_id, sulama). JSON döner.
declare(strict_types=1);
require_once __DIR__ . '/yz_ortak.php';

$k = rol_gerekli('Çiftçi');
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['ok' => false, 'hata' => 'Geçersiz istek.']); exit; }
$pid = filter_var($_POST['parsel_id'] ?? null, FILTER_VALIDATE_INT);
$st = db()->prepare('SELECT * FROM PARSEL WHERE parsel_id = :p AND kullanici_id = :k');
$st->execute([':p' => is_int($pid) ? $pid : 0, ':k' => $k['id']]);
$parsel = $st->fetch();
if (!$parsel) { echo json_encode(['ok' => false, 'hata' => 'Parsel bulunamadı.']); exit; }
echo json_encode(yz_tahmin_uret($parsel, ($_POST['sulama'] ?? '') === '1'), JSON_UNESCAPED_UNICODE);
