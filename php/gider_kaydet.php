<?php
// Gider kaydı (POST: ekim_id, gider[kalem_id]); boş alan o kalemi siler
declare(strict_types=1);
require_once __DIR__ . '/ekim_ortak.php';

$k = rol_gerekli('Çiftçi');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: panel.php'); exit; }

$eid = filter_var($_POST['ekim_id'] ?? null, FILTER_VALIDATE_INT);
$ekim = is_int($eid) ? sahip_ekim($k, $eid) : null;
if ($ekim === null) { header('Location: panel.php'); exit; }

$donus = 'maliyet.php?id=' . (int) $ekim['parsel_id'] . '&ekim=' . $eid;
$kalemler = array_map('intval', db()->query('SELECT kalem_id FROM KALEM')->fetchAll(PDO::FETCH_COLUMN));
$gelen = is_array($_POST['gider'] ?? null) ? $_POST['gider'] : [];

// Önce hepsini doğrula: tek hata varsa hiçbir şey yazılmaz
$yaz = [];
foreach ($kalemler as $kid) {
    if (!array_key_exists($kid, $gelen)) continue;
    $v = is_string($gelen[$kid]) ? str_replace(',', '.', trim($gelen[$kid])) : null;
    if ($v === null || ($v !== '' && (!is_numeric($v) || (float) $v < 0 || (float) $v > 1000000))) {
        header('Location: ' . $donus . '&hata=1');
        exit;
    }
    $yaz[$kid] = $v === '' ? null : (float) $v;
}

$pdo = db();
$pdo->beginTransaction();
$sil = $pdo->prepare('DELETE FROM EKIM_GIDER WHERE ekim_id = :e AND kalem_id = :k');
$ekle = $pdo->prepare('INSERT INTO EKIM_GIDER (ekim_id, kalem_id, tutar) VALUES (:e, :k, :t)');
foreach ($yaz as $kid => $tutar) {
    $sil->execute([':e' => $eid, ':k' => $kid]);
    if ($tutar !== null) $ekle->execute([':e' => $eid, ':k' => $kid, ':t' => $tutar]);
}
$pdo->commit();

header('Location: ' . $donus . '&tamam=1');
exit;
