<?php
// Telefona kendiliğinden bildirim: ntfy.sh (ücretsiz, hesap gerektirmez).
// Kullanıcı telefonuna "ntfy" uygulamasını kurar ve kendine özel, tahmin edilemeyen konuya abone olur.
declare(strict_types=1);
require_once __DIR__ . '/hava.php';
require_once __DIR__ . '/gorev_ortak.php';
require_once __DIR__ . '/stok_ortak.php';

function bildirim_tablosu(): void
{
    db()->exec('CREATE TABLE IF NOT EXISTS BILDIRIM (
        kullanici_id INTEGER PRIMARY KEY REFERENCES KULLANICI(kullanici_id) ON DELETE CASCADE,
        konu TEXT NOT NULL, son_gun TEXT)');
}

function bildirim_ayari(int $kullanici_id): ?array
{
    bildirim_tablosu();
    $st = db()->prepare('SELECT * FROM BILDIRIM WHERE kullanici_id = ?');
    $st->execute([$kullanici_id]);
    return $st->fetch() ?: null;
}

function bildirim_gonder(string $konu, string $metin): bool
{
    // NTFY_ADRES yalnızca testlerde sahte sunucu için kullanılır
    $adres = (getenv('NTFY_ADRES') ?: 'https://ntfy.sh') . '/' . rawurlencode($konu);
    $sonuc = @file_get_contents($adres, false, stream_context_create(['http' => [
        'method' => 'POST', 'timeout' => 6, 'content' => $metin,
        'header' => "Content-Type: text/plain; charset=utf-8\r\nTitle: Akilli Tarim\r\nTags: seedling\r\n"]]));
    return $sonuc !== false;
}

// Bugün haber verilmesi gerekenler: don, günü gelen işler, azalan stok
function bildirim_metni(int $kullanici_id): string
{
    $satirlar = [];
    $st = db()->prepare('SELECT parsel_id, ad, sinir_geojson FROM PARSEL WHERE kullanici_id = ?');
    $st->execute([$kullanici_id]);
    $yarin = date('Y-m-d', strtotime('+1 day'));
    foreach ($st->fetchAll() as $p) {
        $don = don_gunu(hava_oku((int) $p['parsel_id']));
        if ($don && $don['tarih'] <= $yarin) $satirlar[] = 'Don riski: ' . $p['ad'] . ', ' . date_create($don['tarih'])->format('d.m') . ' en düşük ' . (int) round((float) $don['min']) . ' °C';
    }
    foreach (yaklasan_gorevler($kullanici_id) as $g) {
        if ($g['tarih'] <= $yarin) $satirlar[] = $g['tur'] . ' günü: ' . $g['parsel'] . ' (' . date_create($g['tarih'])->format('d.m') . ')';
    }
    foreach (azalan_stoklar($kullanici_id) as $s) $satirlar[] = 'Depoda azaldı: ' . $s['ad'];
    return implode("\n", $satirlar);
}

// Günde en çok bir kez gönderir. Döner: gönderildi mi
function gunluk_bildirim(int $kullanici_id): bool
{
    $a = bildirim_ayari($kullanici_id);
    if (!$a || $a['son_gun'] === date('Y-m-d')) return false;
    $st = db()->prepare('SELECT * FROM PARSEL WHERE kullanici_id = ?');
    $st->execute([$kullanici_id]);
    foreach ($st->fetchAll() as $p) {      // hava verisi bayatsa yenilenir
        $hava = hava_oku((int) $p['parsel_id']);
        if (!$hava || substr($hava['zaman'], 0, 10) !== date('Y-m-d')) hava_guncelle($p);
    }
    $metin = bildirim_metni($kullanici_id);
    if ($metin === '' || !bildirim_gonder($a['konu'], $metin)) return false;
    db()->prepare('UPDATE BILDIRIM SET son_gun = ? WHERE kullanici_id = ?')->execute([date('Y-m-d'), $kullanici_id]);
    return true;
}
