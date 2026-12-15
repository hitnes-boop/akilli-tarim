<?php
// SoilGrids'ten tahmini toprak pH'ı (POST: parsel_id).
// Laboratuvar ölçümü varsa tahmin kaydedilmez; öneri puanında ölçümün önüne geçmesin.
declare(strict_types=1);
require_once __DIR__ . '/toprak_ortak.php';

$k = rol_gerekli('Çiftçi');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: panel.php'); exit; }

$pid = filter_var($_POST['parsel_id'] ?? null, FILTER_VALIDATE_INT);
$st = db()->prepare('SELECT * FROM PARSEL WHERE parsel_id = :p AND kullanici_id = :k');
$st->execute([':p' => is_int($pid) ? $pid : 0, ':k' => $k['id']]);
$parsel = $st->fetch();
if (!$parsel) { header('Location: panel.php'); exit; }

$kid = (int) db()->query("SELECT kaynak_id FROM KAYNAK WHERE tur = 'Toprak' ORDER BY kaynak_id LIMIT 1")->fetchColumn();
$don = function (string $sonuc, ?float $ph = null) use ($pid): never {
    header('Location: detay-toprak.php?id=' . $pid . '&servis=' . $sonuc . ($ph !== null ? '&ph=' . $ph : ''));
    exit;
};

$r = soilgrids_ph($parsel, 3, 12);
if ($r['kaynak'] === 'yok') $don('hata');
if ($r['kaynak'] === 'bos') $don('bos');           // ör. yerleşim alanı: tahmin yok
$ph = $r['ph'];

$st = db()->prepare("SELECT COUNT(*) FROM TOPRAK_OLCUM WHERE parsel_id = ? AND yontem = 'Laboratuvar'");
$st->execute([$pid]);
if ((int) $st->fetchColumn() > 0) $don('lab', $ph);

db()->prepare('DELETE FROM TOPRAK_OLCUM WHERE parsel_id = ? AND kaynak_id = ? AND olcum_tarihi = ?')->execute([$pid, $kid, date('Y-m-d')]);
db()->prepare("INSERT INTO TOPRAK_OLCUM (parsel_id, kaynak_id, yontem, ph, olcum_tarihi) VALUES (?, ?, 'Tahmini', ?, ?)")
    ->execute([$pid, $kid, $ph, date('Y-m-d')]);
$don($r['kaynak'] === 'onbellek' ? 'onbellek' : 'tamam', $ph);
