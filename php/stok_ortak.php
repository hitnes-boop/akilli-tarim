<?php
// Depo (stok) takibi: gübre, tohum, ilaç, mazot
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';

const STOK_TURLERI = ['Gübre', 'Tohum', 'İlaç', 'Mazot', 'Diğer'];
const STOK_BIRIMLERI = ['kg', 'litre', 'torba', 'adet'];

function stok_tablosu(): void
{
    db()->exec('CREATE TABLE IF NOT EXISTS STOK (
        stok_id INTEGER PRIMARY KEY,
        kullanici_id INTEGER NOT NULL REFERENCES KULLANICI(kullanici_id) ON DELETE CASCADE,
        ad TEXT NOT NULL, tur TEXT NOT NULL, birim TEXT NOT NULL,
        miktar REAL NOT NULL CHECK (miktar >= 0), alt_sinir REAL NOT NULL DEFAULT 0,
        UNIQUE (kullanici_id, ad))');
}

function stok_listesi(int $kullanici_id): array
{
    stok_tablosu();
    $st = db()->prepare('SELECT * FROM STOK WHERE kullanici_id = ? ORDER BY tur, ad');
    $st->execute([$kullanici_id]);
    return $st->fetchAll();
}

// Miktarı belirlenen alt sınırın altına inen ürünler
function azalan_stoklar(int $kullanici_id): array
{
    return array_values(array_filter(stok_listesi($kullanici_id), fn($s) => $s['alt_sinir'] > 0 && $s['miktar'] <= $s['alt_sinir']));
}

// Adı verilen gübreden depoda kaç kg var (torba 50 kg sayılır)
function stok_kg(int $kullanici_id, string $ad): float
{
    $kg = 0.0;
    foreach (stok_listesi($kullanici_id) as $s) {
        if (mb_strtolower($s['ad']) !== mb_strtolower($ad)) continue;
        $kg += $s['birim'] === 'torba' ? $s['miktar'] * 50 : ($s['birim'] === 'kg' ? $s['miktar'] : 0);
    }
    return $kg;
}
