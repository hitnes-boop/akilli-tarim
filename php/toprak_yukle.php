<?php
// Toprak raporu yükleme (POST: parsel_id, islem=oku|kaydet|vazgec) — önce önizleme, onaydan sonra kayıt
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/oturum.php';
require_once __DIR__ . '/toprak_rapor.php';

$k = rol_gerekli('Çiftçi');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: panel.php');
    exit;
}

$pid = (int) filter_var($_POST['parsel_id'] ?? null, FILTER_VALIDATE_INT);
$st = db()->prepare('SELECT 1 FROM PARSEL WHERE parsel_id = ? AND kullanici_id = ?');
$st->execute([$pid, $k['id']]);
if (!$st->fetchColumn()) {
    header('Location: panel.php');
    exit;
}

function rapora_don(int $pid, string $ek = ''): never
{
    header('Location: detay-toprak.php?id=' . $pid . $ek . '#rapor');
    exit;
}

$islem = (string) ($_POST['islem'] ?? '');

if ($islem === 'oku') {
    unset($_SESSION['rapor']);
    $d = $_FILES['dosya'] ?? null;
    if (!$d || $d['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($d['tmp_name']) || $d['size'] > 50 * 1024) {
        $rapor = ['hatalar' => ['En çok 50 KB olan bir CSV dosyası seçin.'], 'satirlar' => [], 'olcum' => null];
    } else {
        $rapor = toprak_raporu_oku((string) file_get_contents($d['tmp_name']));
    }
    $_SESSION['rapor'] = ['parsel_id' => $pid] + $rapor;
    rapora_don($pid);
}

// Kayıt her zaman oturumdaki önizlemeden yapılır; değerler formdan tekrar alınmaz
$rapor = $_SESSION['rapor'] ?? null;
unset($_SESSION['rapor']);
if ($islem !== 'kaydet' || !$rapor || $rapor['parsel_id'] !== $pid || $rapor['hatalar']) rapora_don($pid);

$o = $rapor['olcum'];
$deger = [$pid, $o['olcum_tarihi'], $o['ph'], $o['nem'], $o['tuz'], $o['fosfor']];

// Sayılar metin olarak bağlanacağı için karşılaştırmada REAL'e çevrilir
$st = db()->prepare(
    "SELECT 1 FROM TOPRAK_OLCUM WHERE parsel_id = ? AND yontem = 'Laboratuvar' AND olcum_tarihi = ?
        AND ph IS CAST(? AS REAL) AND nem IS CAST(? AS REAL) AND tuz IS ? AND fosfor IS ?"
);
$st->execute($deger);
if ($st->fetchColumn()) rapora_don($pid, '&rapor=var');

db()->prepare(
    "INSERT INTO TOPRAK_OLCUM (parsel_id, kaynak_id, yontem, olcum_tarihi, ph, nem, tuz, fosfor)
     VALUES (?, NULL, 'Laboratuvar', ?, ?, ?, ?, ?)"
)->execute($deger);
rapora_don($pid, '&rapor=tamam');
