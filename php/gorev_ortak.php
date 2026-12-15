<?php
// Tarla iş takvimi: tablo yoksa oluşturulur, parselin ya da kullanıcının işleri okunur
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';

const GOREV_TURLERI = ['Sulama', 'Gübreleme', 'İlaçlama', 'Ekim', 'Hasat', 'Kontrol', 'Diğer'];

function gorev_tablosu(): void
{
    db()->exec('CREATE TABLE IF NOT EXISTS GOREV (
        gorev_id INTEGER PRIMARY KEY,
        parsel_id INTEGER NOT NULL REFERENCES PARSEL(parsel_id) ON DELETE CASCADE,
        tur TEXT NOT NULL, tarih TEXT NOT NULL, aciklama TEXT NOT NULL DEFAULT "",
        yapildi INTEGER NOT NULL DEFAULT 0)');
}

// Yapılmamış ve tarihi 7 gün içinde olan (ya da geçmiş) işler
function yaklasan_gorevler(int $kullanici_id): array
{
    gorev_tablosu();
    $st = db()->prepare('SELECT g.*, p.ad AS parsel FROM GOREV g JOIN PARSEL p ON p.parsel_id = g.parsel_id
        WHERE p.kullanici_id = ? AND g.yapildi = 0 AND g.tarih <= ? ORDER BY g.tarih');
    $st->execute([$kullanici_id, date('Y-m-d', strtotime('+7 days'))]);
    return $st->fetchAll();
}
