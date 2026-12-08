<?php
// CSV içe aktarma (POST: tur=fiyat|verim, kaynak_id, dosya). Yalnızca Yönetici.
// Başlık birebir uymalı; tek hatalı satır varsa hiçbir şey yazılmaz.
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';

const CSV_BASLIK = [
    'fiyat' => ['urun', 'fiyat_tl_ton', 'tarih'],
    'verim' => ['urun', 'il', 'yil', 'verim_kg_da'],
];

$k = rol_gerekli('Yönetici');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: kaynaklar.php'); exit; }

$don = function (string $sonuc, int $satir = 0): never {
    header('Location: kaynaklar.php?csv=' . $sonuc . ($satir ? '&satir=' . $satir : ''));
    exit;
};

$tur = (string) ($_POST['tur'] ?? '');
if (!isset(CSV_BASLIK[$tur])) $don('tur');

$st = db()->prepare('SELECT kaynak_id FROM KAYNAK WHERE kaynak_id = :k AND tur = :t');
$st->execute([':k' => (int) ($_POST['kaynak_id'] ?? 0), ':t' => $tur === 'fiyat' ? 'Fiyat' : 'Verim']);
$kaynak = $st->fetchColumn();
if (!$kaynak) $don('kaynak');                      // kaynaksız veri kaydedilmez

$d = $_FILES['dosya'] ?? null;
if (!$d || $d['error'] !== UPLOAD_ERR_OK || $d['size'] > 200000 || !is_uploaded_file($d['tmp_name'])) $don('dosya');

$satirlar = file($d['tmp_name'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
if (!$satirlar) $don('dosya');
$satirlar[0] = preg_replace('/^\xEF\xBB\xBF/', '', $satirlar[0]);
$oku = fn(string $s): array => array_map('trim', str_getcsv($s, ';', '"', ''));
if ($oku($satirlar[0]) !== CSV_BASLIK[$tur]) $don('baslik');

$urunler = array_column(db()->query('SELECT ad, urun_id FROM URUN')->fetchAll(), 'urun_id', 'ad');
$sayi = fn(string $s): ?float => is_numeric($v = str_replace(',', '.', $s)) && (float) $v > 0 ? (float) $v : null;

$yaz = [];
foreach (array_slice($satirlar, 1) as $i => $s) {
    $h = $oku($s);
    $no = $i + 2;
    if (count($h) !== count(CSV_BASLIK[$tur]) || !isset($urunler[$h[0]])) $don('satir', $no);
    if ($tur === 'fiyat') {
        $t = DateTime::createFromFormat('!Y-m-d', $h[2]);
        if (($f = $sayi($h[1])) === null || !$t || $t->format('Y-m-d') !== $h[2]) $don('satir', $no);
        $yaz[] = [$urunler[$h[0]], $kaynak, $f, $h[2]];
    } else {
        $yil = filter_var($h[2], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1990, 'max_range' => 2100]]);
        if ($h[1] === '' || $yil === false || ($v = $sayi($h[3])) === null) $don('satir', $no);
        $yaz[] = [$urunler[$h[0]], $kaynak, $h[1], $yil, $v];
    }
}
if (!$yaz) $don('dosya');

$pdo = db();
$pdo->beginTransaction();
if ($tur === 'fiyat') {
    $sil = $pdo->prepare('DELETE FROM FIYAT WHERE urun_id = ? AND tarih = ?');
    $ekle = $pdo->prepare('INSERT INTO FIYAT (urun_id, kaynak_id, fiyat_tl_ton, tarih) VALUES (?, ?, ?, ?)');
    foreach ($yaz as $r) { $sil->execute([$r[0], $r[3]]); $ekle->execute($r); }
} else {
    $ekle = $pdo->prepare('INSERT OR REPLACE INTO VERIM (urun_id, kaynak_id, il, yil, verim_kg_da) VALUES (?, ?, ?, ?, ?)');
    foreach ($yaz as $r) $ekle->execute($r);
}
$pdo->prepare('UPDATE KAYNAK SET son_basari = ? WHERE kaynak_id = ?')->execute([date('Y-m-d'), $kaynak]);
$pdo->commit();
$don('tamam', count($yaz));
