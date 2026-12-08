<?php
// Danışman notu (POST: paylasim_id, metin); yalnızca paylaşımın danışmanı
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';

$k = rol_gerekli('Danışman');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: danisman.php'); exit; }

$id = filter_var($_POST['paylasim_id'] ?? null, FILTER_VALIDATE_INT);
$st = db()->prepare('SELECT 1 FROM PAYLASIM WHERE paylasim_id = :i AND danisman_id = :d');
$st->execute([':i' => is_int($id) ? $id : 0, ':d' => $k['id']]);
if (!$st->fetchColumn()) {
    http_response_code(403);
    exit('Bu parsel sizinle paylaşılmamış.');
}

$metin = trim((string) ($_POST['metin'] ?? ''));
if ($metin === '' || mb_strlen($metin) > 1000) {
    header('Location: danisman.php?p=' . $id . '&hata=1');
    exit;
}
db()->prepare('INSERT INTO DANISMAN_NOTU (paylasim_id, metin) VALUES (:i, :m)')->execute([':i' => $id, ':m' => $metin]);
header('Location: danisman.php?p=' . $id . '&tamam=1');
exit;
