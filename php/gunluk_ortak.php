<?php
// Tarla günlüğünün tablosu ve fotoğraf işlemleri
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';

const GUNLUK_TURLERI = ['Gözlem', 'Hastalık / zararlı', 'Yapılan iş', 'Diğer'];
// veritabani/ klasörü tarayıcıya kapalıdır; fotoğraf yalnızca gunluk_foto.php üzerinden görülür
const FOTO_KLASORU = __DIR__ . '/../veritabani/foto';
const FOTO_TURLERI = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

function gunluk_tablosu(): void
{
    db()->exec('CREATE TABLE IF NOT EXISTS GUNLUK (
        gunluk_id INTEGER PRIMARY KEY,
        parsel_id INTEGER NOT NULL REFERENCES PARSEL(parsel_id) ON DELETE CASCADE,
        tarih TEXT NOT NULL, tur TEXT NOT NULL, metin TEXT NOT NULL, foto TEXT)');
}

// Döner: dosya adı, fotoğraf seçilmediyse null, geçersizse false
function gunluk_foto_kaydet(?array $d): string|null|false
{
    if (!$d || $d['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($d['error'] !== UPLOAD_ERR_OK || $d['size'] > 2 * 1024 * 1024) return false;
    $bilgi = @getimagesize($d['tmp_name']);               // uzantıya değil içeriğe bakılır
    $uzanti = $bilgi ? (FOTO_TURLERI[$bilgi[2]] ?? null) : null;
    if ($uzanti === null) return false;
    if (!is_dir(FOTO_KLASORU)) mkdir(FOTO_KLASORU);
    $ad = bin2hex(random_bytes(12)) . '.' . $uzanti;      // kullanıcının dosya adı kullanılmaz
    return move_uploaded_file($d['tmp_name'], FOTO_KLASORU . '/' . $ad) ? $ad : false;
}

function gunluk_sil(int $gunluk_id, int $parsel_id): void
{
    $st = db()->prepare('SELECT foto FROM GUNLUK WHERE gunluk_id = ? AND parsel_id = ?');
    $st->execute([$gunluk_id, $parsel_id]);
    $foto = $st->fetchColumn();
    if ($foto) @unlink(FOTO_KLASORU . '/' . basename((string) $foto));
    db()->prepare('DELETE FROM GUNLUK WHERE gunluk_id = ? AND parsel_id = ?')->execute([$gunluk_id, $parsel_id]);
}
