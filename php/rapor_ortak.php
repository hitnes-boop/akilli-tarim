<?php
// Sezon gider–kâr raporu: filtre, sorgu, toplam ve CSV
declare(strict_types=1);
require_once __DIR__ . '/ekim_ortak.php';

// Adres satırındaki filtreler (boş ya da geçersiz = tümü)
function rapor_filtresi(): array
{
    $tam = function (string $ad): ?int {
        $v = filter_var($_GET[$ad] ?? null, FILTER_VALIDATE_INT);
        return is_int($v) ? $v : null;
    };
    return ['sezon' => $tam('sezon'), 'urun' => $tam('urun'), 'parsel' => $tam('parsel')];
}

// Yalnızca oturumdaki kullanıcının parselleri
function rapor_satirlari(array $k, array $f): array
{
    $sql = 'SELECT v.*, p.parsel_id, e.urun_id
              FROM v_ekim_kar v
              JOIN EKIM e ON e.ekim_id = v.ekim_id
              JOIN PARSEL p ON p.parsel_id = e.parsel_id
             WHERE p.kullanici_id = :k';
    $p = [':k' => $k['id']];
    foreach (['sezon' => 'e.sezon_yil', 'urun' => 'e.urun_id', 'parsel' => 'e.parsel_id'] as $ad => $sutun) {
        if ($f[$ad] !== null) {
            $sql .= " AND $sutun = :$ad";
            $p[":$ad"] = $f[$ad];
        }
    }
    $st = db()->prepare($sql . ' ORDER BY e.sezon_yil DESC, p.ad, v.urun');
    $st->execute($p);

    // Gider girilmemişse kâr hesaplanmış sayılmaz
    return array_map(function (array $r): array {
        if ((float) $r['toplam_gider_tl'] <= 0) {
            $r['toplam_gider_tl'] = null;
            $r['tahmini_kar_tl'] = null;
            $r['gerceklesen_kar_tl'] = null;
        }
        return $r;
    }, $st->fetchAll());
}

// Boş olmayan değerlerin toplamı; hiç değer yoksa null
function rapor_toplami(array $satirlar, string $alan): ?float
{
    $d = array_filter(array_column($satirlar, $alan), fn($v) => $v !== null);
    return $d ? (float) array_sum($d) : null;
}

// Elektronik tablo formül enjeksiyonuna karşı metin hücresi
function csv_metin(string $s): string
{
    return preg_match('/^[=+\-@\t\r]/', $s) ? "'" . $s : $s;
}

function rapor_csv(array $satirlar): never
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="gider-kar-raporu-' . date('Y-m-d') . '.csv"');
    $c = fopen('php://output', 'w');
    fwrite($c, "\xEF\xBB\xBF");   // Excel Türkçe karakterleri doğru okusun
    $yaz = fn(array $s) => fputcsv($c, $s, ';', '"', '');
    $sayi = fn($v, int $n = 2): string => $v === null ? '' : number_format((float) $v, $n, ',', '');
    $yaz(['Parsel', 'Ürün', 'Sezon', 'Durum', 'Alan (dönüm)', 'Gider (TL)', 'Tahmini gelir (TL)', 'Tahmini kâr (TL)', 'Gerçekleşen gelir (TL)', 'Gerçekleşen kâr (TL)']);
    foreach ($satirlar as $r) {
        $yaz([csv_metin($r['parsel']), csv_metin($r['urun']), $r['sezon_yil'], $r['durum'], $sayi($r['alan_da'], 1),
              $sayi($r['toplam_gider_tl']), $sayi($r['tahmini_gelir_tl']), $sayi($r['tahmini_kar_tl']),
              $sayi($r['gerceklesen_gelir_tl']), $sayi($r['gerceklesen_kar_tl'])]);
    }
    fclose($c);
    exit;
}
