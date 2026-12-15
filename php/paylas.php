<?php
// Parseli danışmanla paylaşma (POST: parsel_id, eposta) — yalnızca parselin sahibi
declare(strict_types=1);
require_once __DIR__ . '/paylasim.php';

$k = rol_gerekli('Çiftçi');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: panel.php');
    exit;
}

$pid = filter_var($_POST['parsel_id'] ?? null, FILTER_VALIDATE_INT);
$st = db()->prepare('SELECT 1 FROM PARSEL WHERE parsel_id = ? AND kullanici_id = ?');
$st->execute([(int) $pid, $k['id']]);
if (!$st->fetchColumn()) {
    header('Location: panel.php');
    exit;
}

function paylasim_don(int $pid, string $kod): never
{
    header('Location: raporlar.php?id=' . $pid . '&paylasim=' . $kod . '#paylas');
    exit;
}

if (($_POST['islem'] ?? '') === 'kaldir') {
    db()->prepare('DELETE FROM PAYLASIM WHERE paylasim_id = ? AND parsel_id = ?')->execute([(int) ($_POST['paylasim_id'] ?? 0), $pid]);
    paylasim_don((int) $pid, 'kaldirildi');
}

$st = db()->prepare("SELECT kullanici_id FROM KULLANICI WHERE email = ? AND rol = 'Danışman' AND aktif = 1");
$st->execute([mb_strtolower(trim((string) ($_POST['eposta'] ?? '')))]);
$danisman = $st->fetchColumn();
if ($danisman === false) paylasim_don($pid, 'yok');

try {
    db()->prepare('INSERT INTO PAYLASIM (parsel_id, danisman_id) VALUES (?, ?)')->execute([$pid, $danisman]);
} catch (PDOException $e) {
    // UNIQUE (parsel_id, danisman_id)
    if (($e->errorInfo[1] ?? 0) === 19) paylasim_don($pid, 'zaten');
    throw $e;
}
paylasim_don($pid, 'tamam');
