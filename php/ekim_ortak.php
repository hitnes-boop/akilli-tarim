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

function tl($v): string
{
    return $v === null ? 'veri yok' : number_format((float) $v, 0, ',', '.') . ' TL';
}
