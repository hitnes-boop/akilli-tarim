<?php
// Ekim ve maliyet sayfalarının ortak sorguları (M3)
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';

// Parselin ekimleri: v_ekim_kar tutarları + ekim tarihi, kategori
function ekim_listesi(int $parsel_id): array
{
    $st = db()->prepare(
        'SELECT v.*, e.urun_id, e.ekim_tarihi, u.kategori, h.hasat_tarihi, h.miktar_kg, h.satis_fiyati_tl_kg
           FROM v_ekim_kar v
           JOIN EKIM e ON e.ekim_id = v.ekim_id
           JOIN URUN u ON u.urun_id = e.urun_id
           LEFT JOIN HASAT h ON h.ekim_id = e.ekim_id
          WHERE e.parsel_id = :p
          ORDER BY e.sezon_yil DESC, e.ekim_id DESC'
    );
    $st->execute([':p' => $parsel_id]);
    return $st->fetchAll();
}

// Ekim bu kullanıcının parseline aitse döndürür, değilse null
function sahip_ekim(array $k, int $ekim_id): ?array
{
    $st = db()->prepare(
        'SELECT e.* FROM EKIM e JOIN PARSEL p ON p.parsel_id = e.parsel_id
          WHERE e.ekim_id = :e AND p.kullanici_id = :k'
    );
    $st->execute([':e' => $ekim_id, ':k' => $k['id']]);
    return $st->fetch() ?: null;
}

// Parselde art arda iki sezon aynı kategoriden ürün ekilmişse (münavebe uyarısı) en yeni çifti döner.
// Döner: ['sezon_yil' (yeni sezon), 'urun' (yeni ürün), 'onceki' (önceki sezonun ürünü), 'kategori'] ya da null. İptaller sayılmaz.
function munavebe_cifti(int $parsel_id): ?array
{
    $st = db()->prepare(
        "SELECT a.sezon_yil, ua.ad AS urun, ub.ad AS onceki, ua.kategori
           FROM EKIM a JOIN URUN ua ON ua.urun_id = a.urun_id
           JOIN EKIM b ON b.parsel_id = a.parsel_id AND b.sezon_yil = a.sezon_yil - 1
           JOIN URUN ub ON ub.urun_id = b.urun_id AND ub.kategori = ua.kategori
          WHERE a.parsel_id = :p AND a.durum <> 'İptal' AND b.durum <> 'İptal'
          ORDER BY a.sezon_yil DESC, a.ekim_id DESC, b.ekim_id DESC LIMIT 1"
    );
    $st->execute([':p' => $parsel_id]);
    return $st->fetch() ?: null;
}

// Çiftçinin bu ekim için girdiği verim ve fiyat beklentisi; girmediyse boş dizi
function ekim_tahmini(int $ekim_id): array
{
    $st = db()->prepare('SELECT * FROM EKIM_TAHMIN WHERE ekim_id = ?');
    $st->execute([$ekim_id]);
    return $st->fetch() ?: [];
}

// İlin (kayıt yoksa Türkiye'nin) en son yıldaki verimi: ['verim_kg_da', 'il', 'yil'] ya da null
function bolge_verimi(int $urun_id, ?string $il): ?array
{
    $st = db()->prepare("SELECT verim_kg_da, il, yil FROM VERIM WHERE urun_id = :u AND il IN (:il, 'Türkiye') ORDER BY il = 'Türkiye', yil DESC LIMIT 1");
    $st->execute([':u' => $urun_id, ':il' => (string) $il]);
    return $st->fetch() ?: null;
}

// Ürünün en son kayıtlı fiyatı (TL/ton); kayıt yoksa false
function son_fiyat(int $urun_id)
{
    $st = db()->prepare('SELECT fiyat_tl_ton FROM FIYAT WHERE urun_id = ? ORDER BY tarih DESC, fiyat_id DESC LIMIT 1');
    $st->execute([$urun_id]);
    return $st->fetchColumn();
}

function tl($v): string
{
    return $v === null ? 'veri yok' : number_format((float) $v, 0, ',', '.') . ' TL';
}
