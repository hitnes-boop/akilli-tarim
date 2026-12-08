<?php
// Parsel paylaşımı (POST: parsel_id, islem=ekle|kaldir, eposta | paylasim_id); yalnızca parsel sahibi
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';

$k = rol_gerekli('Çiftçi');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: panel.php'); exit; }

$pid = filter_var($_POST['parsel_id'] ?? null, FILTER_VALIDATE_INT);
if (!is_int($pid) || !in_array($pid, array_map('intval', array_column(parsel_listesi($k), 'parsel_id')), true)) {
    header('Location: panel.php');
    exit;
}
$don = function (string $sonuc) use ($pid): never {
    header('Location: raporlar.php?id=' . $pid . '&paylasim=' . $sonuc);
    exit;
};

if (($_POST['islem'] ?? '') === 'kaldir') {
    $st = db()->prepare('DELETE FROM PAYLASIM WHERE paylasim_id = :i AND parsel_id = :p');
    $st->execute([':i' => (int) ($_POST['paylasim_id'] ?? 0), ':p' => $pid]);
    $don('kaldirildi');
}

$st = db()->prepare("SELECT kullanici_id FROM KULLANICI WHERE email = :e AND rol = 'Danışman' AND aktif = 1");
$st->execute([':e' => mb_strtolower(trim((string) ($_POST['eposta'] ?? '')))]);
$danisman = $st->fetchColumn();
if (!$danisman) $don('yok');

try {
    db()->prepare('INSERT INTO PAYLASIM (parsel_id, danisman_id) VALUES (:p, :d)')->execute([':p' => $pid, ':d' => $danisman]);
} catch (PDOException $e) {
    if (($e->errorInfo[1] ?? 0) === 19) $don('var');   // UNIQUE (parsel, danışman)
    throw $e;
}
$don('tamam');
