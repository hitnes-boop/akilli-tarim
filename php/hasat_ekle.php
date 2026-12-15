<?php
// Hasat kaydı (POST: ekim_id, hasat_tarihi, miktar_kg, satis_fiyati)
// Ekim durumu tr_hasat_durum tetikleyicisiyle "Hasat edildi" olur
declare(strict_types=1);
require_once __DIR__ . '/ekim_ortak.php';

$k = rol_gerekli('Çiftçi');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: panel.php'); exit; }

$eid = filter_var($_POST['ekim_id'] ?? null, FILTER_VALIDATE_INT);
$ekim = is_int($eid) ? sahip_ekim($k, $eid) : null;
if ($ekim === null) { header('Location: panel.php'); exit; }
$pid = (int) $ekim['parsel_id'];

function hasat_hatasi(int $pid, string $kod): never
{
    header('Location: ekim.php?id=' . $pid . '&hasat_hata=' . $kod);
    exit;
}

if ($ekim['durum'] === 'Hasat edildi') hasat_hatasi($pid, 'var');
if ($ekim['durum'] !== 'Ekildi')       hasat_hatasi($pid, 'durum');

$tarih = trim((string) ($_POST['hasat_tarihi'] ?? ''));
$t = DateTime::createFromFormat('!Y-m-d', $tarih);
if (!$t || $t->format('Y-m-d') !== $tarih || $t > new DateTime('today')) hasat_hatasi($pid, 'tarih');
if ($ekim['ekim_tarihi'] !== null && $tarih < $ekim['ekim_tarihi'])      hasat_hatasi($pid, 'once');

$sayi_al = fn(string $ad): string => str_replace(',', '.', trim((string) ($_POST[$ad] ?? '')));
$miktar = $sayi_al('miktar_kg');
$fiyat  = $sayi_al('satis_fiyati');
if (!is_numeric($miktar) || (float) $miktar <= 0 || (float) $miktar > 100000000) hasat_hatasi($pid, 'miktar');
if (!is_numeric($fiyat) || (float) $fiyat < 0 || (float) $fiyat > 100000)        hasat_hatasi($pid, 'fiyat');

try {
    $st = db()->prepare(
        'INSERT INTO HASAT (ekim_id, hasat_tarihi, miktar_kg, satis_fiyati_tl_kg) VALUES (:e, :t, :m, :f)'
    );
    $st->execute([':e' => $eid, ':t' => $tarih, ':m' => (float) $miktar, ':f' => (float) $fiyat]);
} catch (PDOException $e) {
    if (($e->errorInfo[1] ?? 0) === 19) hasat_hatasi($pid, 'var');   // EKIM ile 1:1
    throw $e;
}

header('Location: ekim.php?id=' . $pid . '&hasat_tamam=1');
exit;
