<?php
// Danışman notu (POST: parsel_id, metin) — yalnızca kendisine paylaşılan parsele
declare(strict_types=1);
require_once __DIR__ . '/paylasim.php';

$k = rol_gerekli('Danışman');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: danisman.php');
    exit;
}

$pid = (int) filter_var($_POST['parsel_id'] ?? null, FILTER_VALIDATE_INT);
$st = db()->prepare('SELECT paylasim_id FROM PAYLASIM WHERE parsel_id = ? AND danisman_id = ?');
$st->execute([$pid, $k['id']]);
$paylasim = $st->fetchColumn();
if ($paylasim === false) {
    http_response_code(403);
    exit('Bu parsele erişim yetkiniz yok.');
}

$metin = trim((string) ($_POST['metin'] ?? ''));
if ($metin === '' || mb_strlen($metin) > NOT_AZAMI) {
    header('Location: danisman.php?id=' . $pid . '&hata=1');
    exit;
}
db()->prepare('INSERT INTO DANISMAN_NOTU (paylasim_id, metin) VALUES (?, ?)')->execute([$paylasim, $metin]);
header('Location: danisman.php?id=' . $pid);
exit;
