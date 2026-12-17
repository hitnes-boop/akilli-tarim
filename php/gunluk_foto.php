<?php
// Günlük fotoğrafını yalnızca parselin sahibine gösterir (?id=)
declare(strict_types=1);
require_once __DIR__ . '/gunluk_ortak.php';

$k = rol_gerekli('Çiftçi');
gunluk_tablosu();
$st = db()->prepare('SELECT g.foto FROM GUNLUK g JOIN PARSEL p ON p.parsel_id = g.parsel_id WHERE g.gunluk_id = ? AND p.kullanici_id = ?');
$st->execute([(int) ($_GET['id'] ?? 0), $k['id']]);
$yol = FOTO_KLASORU . '/' . basename((string) $st->fetchColumn());
if (!is_file($yol)) {
    http_response_code(404);
    exit('Fotoğraf bulunamadı.');
}
header('Content-Type: ' . image_type_to_mime_type(getimagesize($yol)[2]));
header('X-Content-Type-Options: nosniff');
readfile($yol);
