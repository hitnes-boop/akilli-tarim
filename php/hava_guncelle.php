<?php
// Hava verisini yeniden çeker (POST: parsel_id); yalnızca parsel sahibi
declare(strict_types=1);
require_once __DIR__ . '/hava.php';

$k = rol_gerekli('Çiftçi');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: panel.php'); exit; }

$pid = filter_var($_POST['parsel_id'] ?? null, FILTER_VALIDATE_INT);
$st = db()->prepare('SELECT * FROM PARSEL WHERE parsel_id = :p AND kullanici_id = :k');
$st->execute([':p' => is_int($pid) ? $pid : 0, ':k' => $k['id']]);
$parsel = $st->fetch();
if (!$parsel) { header('Location: panel.php'); exit; }

header('Location: detay-uydu.php?id=' . $pid . '&hava=' . (hava_guncelle($parsel) ? 'tamam' : 'hata'));
exit;
