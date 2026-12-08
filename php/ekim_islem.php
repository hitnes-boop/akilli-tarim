<?php
// Ekim durumu (POST: ekim_id, islem=ekildi|sil). Hasat edilmiş ekim değiştirilemez.
declare(strict_types=1);
require_once __DIR__ . '/ekim_ortak.php';

$k = rol_gerekli('Çiftçi');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: panel.php'); exit; }

$eid = filter_var($_POST['ekim_id'] ?? null, FILTER_VALIDATE_INT);
$ekim = is_int($eid) ? sahip_ekim($k, $eid) : null;
if ($ekim === null) { header('Location: panel.php'); exit; }

if ($ekim['durum'] === 'Planlandı') {
    if (($_POST['islem'] ?? '') === 'ekildi') {
        db()->prepare("UPDATE EKIM SET durum = 'Ekildi', ekim_tarihi = COALESCE(ekim_tarihi, date('now','localtime')) WHERE ekim_id = :e")->execute([':e' => $eid]);
    } elseif (($_POST['islem'] ?? '') === 'sil') {
        db()->prepare('DELETE FROM EKIM WHERE ekim_id = :e')->execute([':e' => $eid]);
    }
}
header('Location: ekim.php?id=' . (int) $ekim['parsel_id']);
exit;
