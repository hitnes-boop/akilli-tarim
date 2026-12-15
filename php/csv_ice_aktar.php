<?php
// CSV yükleme (POST: kaynak_id, kaynak_tarihi, dosya) — yalnızca Yönetici
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/oturum.php';
require_once __DIR__ . '/csv_aktar.php';

rol_gerekli('Yönetici'); // fiyat, verim ve gereksinimler tüm kullanıcıları etkiler

const CSV_AZAMI_BAYT = 200 * 1024;

function aktarim_bitir(array $mesaj): never
{
    $_SESSION['csv_sonuc'] = $mesaj;
    header('Location: kaynaklar.php#csv');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: kaynaklar.php');
    exit;
}

$st = db()->prepare('SELECT kaynak_id, tur FROM KAYNAK WHERE kaynak_id = ?');
$st->execute([(int) ($_POST['kaynak_id'] ?? 0)]);
$kaynak = $st->fetch();
if (!$kaynak) aktarim_bitir(['hata' => 'Kaynak seçin.']); // kaynaksız veri kaydedilmez

$tarih = (string) ($_POST['kaynak_tarihi'] ?? '');
if (!csv_tarih_gecerli($tarih) || $tarih > date('Y-m-d')) aktarim_bitir(['hata' => 'Kaynak tarihi geçersiz.']);

$dosya = $_FILES['dosya'] ?? null;
if (!$dosya || $dosya['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($dosya['tmp_name'])) {
    aktarim_bitir(['hata' => 'Bir CSV dosyası seçin.']);
}
if ($dosya['size'] > CSV_AZAMI_BAYT) aktarim_bitir(['hata' => 'Dosya en çok 200 KB olabilir.']);

$pdo = db();
$pdo->beginTransaction();
try {
    $sonuc = csv_aktar($pdo, (string) file_get_contents($dosya['tmp_name']), (int) $kaynak['kaynak_id'], $kaynak['tur']);
    if ($sonuc['eklenen'] + $sonuc['guncellenen'] > 0) {
        $pdo->prepare('UPDATE KAYNAK SET son_basari = :t WHERE kaynak_id = :k AND (son_basari IS NULL OR son_basari < :t)')
            ->execute([':t' => $tarih, ':k' => $kaynak['kaynak_id']]);
    }
    $pdo->commit();
} catch (InvalidArgumentException $e) {
    $pdo->rollBack();
    aktarim_bitir(['hata' => $e->getMessage()]);
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}
aktarim_bitir($sonuc);
