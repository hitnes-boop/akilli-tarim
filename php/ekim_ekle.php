<?php
// Ekim kaydı (POST: parsel_id, urun_id, sezon_yil, ekim_tarihi, durum)
declare(strict_types=1);
require_once __DIR__ . '/ekim_ortak.php';

$k = rol_gerekli('Çiftçi');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: panel.php'); exit; }

// Sahiplik: parsel bu kullanıcının değilse panele dön
$pid = filter_var($_POST['parsel_id'] ?? null, FILTER_VALIDATE_INT);
$sahip = array_map('intval', array_column(parsel_listesi($k), 'parsel_id'));
if (!is_int($pid) || !in_array($pid, $sahip, true)) { header('Location: panel.php'); exit; }

function ekim_hatasi(int $pid, string $kod): never
{
    header('Location: ekim.php?id=' . $pid . '&hata=' . $kod);
    exit;
}

$urun = filter_var($_POST['urun_id'] ?? null, FILTER_VALIDATE_INT);
$st = db()->prepare('SELECT 1 FROM URUN WHERE urun_id = :u');
$st->execute([':u' => is_int($urun) ? $urun : 0]);
if (!$st->fetchColumn()) ekim_hatasi($pid, 'urun');

$sezon = filter_var($_POST['sezon_yil'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2100]]);
if (!is_int($sezon)) ekim_hatasi($pid, 'sezon');

$tarih = trim((string) ($_POST['ekim_tarihi'] ?? ''));
if ($tarih !== '') {
    $t = DateTime::createFromFormat('!Y-m-d', $tarih);
    if (!$t || $t->format('Y-m-d') !== $tarih) ekim_hatasi($pid, 'tarih');
}

// "Hasat edildi" yalnızca hasat kaydıyla oluşur (tetikleyici)
$durum = (string) ($_POST['durum'] ?? '');
if (!in_array($durum, ['Planlandı', 'Ekildi'], true)) ekim_hatasi($pid, 'durum');

try {
    $st = db()->prepare(
        'INSERT INTO EKIM (parsel_id, urun_id, sezon_yil, ekim_tarihi, durum) VALUES (:p, :u, :s, :t, :d)'
    );
    $st->execute([':p' => $pid, ':u' => $urun, ':s' => $sezon, ':t' => $tarih !== '' ? $tarih : null, ':d' => $durum]);
} catch (PDOException $e) {
    if (($e->errorInfo[1] ?? 0) === 19) ekim_hatasi($pid, 'var');   // UNIQUE (parsel, ürün, sezon)
    throw $e;
}

header('Location: ekim.php?id=' . $pid . '&tamam=1');
exit;
