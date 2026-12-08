<?php
// İyi / orta / kötü yıl senaryoları ve kâr grafiği (M3)
declare(strict_types=1);
require_once __DIR__ . '/ekim_ortak.php';

// Oranlar: ildeki kayıtlı yılların en yüksek / en düşük veriminin ortalamaya oranı.
// İlde 3 yıl yoksa Türkiye ortalaması; o da yoksa ±%20 varsayımı kullanılır.
function senaryo_oranlari(int $urun_id, ?string $il): array
{
    $st = db()->prepare('SELECT verim_kg_da FROM VERIM WHERE urun_id = :u AND il = :il');
    foreach (array_filter([(string) $il, 'Türkiye']) as $yer) {
        $st->execute([':u' => $urun_id, ':il' => $yer]);
        $v = array_map('floatval', $st->fetchAll(PDO::FETCH_COLUMN));
        if (count($v) >= 3) {
            $ort = array_sum($v) / count($v);
            return ['iyi' => max($v) / $ort, 'orta' => 1.0, 'kotu' => min($v) / $ort,
                    'aciklama' => 'Oranlar ' . $yer . ' için ' . count($v) . ' yıllık verimden (en yüksek ve en düşük yıl / ortalama).'];
        }
    }
    return ['iyi' => 1.2, 'orta' => 1.0, 'kotu' => 0.8, 'aciklama' => 'Bu ürünün yıllık verim kaydı yok: iyi ve kötü yıl ±%20 varsayımıdır.'];
}

// $satirlar: [etiket => tutar]; zarar kırmızı ve "zarar" yazısıyla gösterilir
function kar_grafigi(array $satirlar): void
{
    $maks = max(array_map('abs', $satirlar)) ?: 1;
    foreach ($satirlar as $etiket => $tutar) {
        $gen = round(abs($tutar) / $maks * 100, 1);
        $renk = $tutar < 0 ? 'var(--hata)' : 'var(--yesil)';
        echo '<div style="margin:7px 0"><div style="display:flex;justify-content:space-between"><b>' . h($etiket) . '</b>'
           . '<b>' . tl($tutar) . ($tutar < 0 ? ' (zarar)' : '') . '</b></div>'
           . '<div class="bar"><i style="width:' . $gen . '%;background:' . $renk . '"></i></div></div>';
    }
}

function senaryo_karti(array $ekim, ?string $il, float $gider_da): void
{
    echo '<div class="card"><h2>Senaryolar ve kâr grafiği</h2>';
    $oran = senaryo_oranlari((int) $ekim['urun_id'], $il);
    $gelir = $ekim['tahmini_gelir_tl'];

    if ($gider_da <= 0) {
        echo '<div class="note w">Senaryo için önce gider girin.</div></div>';
        return;
    }
    $gider = (float) $ekim['toplam_gider_tl'];
    $satirlar = [];
    if ($gelir !== null) {
        echo '<table><tr><th>Yıl</th><th class="num">Verim oranı</th><th class="num">Gelir</th><th class="num">Kâr</th></tr>';
        foreach (['iyi' => 'İyi yıl', 'orta' => 'Orta yıl', 'kotu' => 'Kötü yıl'] as $a => $etiket) {
            $g = (float) $gelir * $oran[$a];
            $satirlar[$etiket] = $g - $gider;
            echo '<tr><td>' . $etiket . '</td><td class="num">%' . round($oran[$a] * 100) . '</td><td class="num">' . tl($g)
               . '</td><td class="num"><b>' . tl($g - $gider) . '</b></td></tr>';
        }
        echo '</table><div class="sm" style="margin:4px 0 8px">' . h($oran['aciklama']) . ' Orta yıl, özetteki tahmindir. Gider sabit kabul edilir.</div>';
    } else {
        echo '<div class="note w">Senaryo için yukarıdaki "Kendi tahminim" alanından eksik olan verimi ya da satış fiyatını girin.</div>';
    }
    if ($ekim['gerceklesen_kar_tl'] !== null) {
        $satirlar['Gerçekleşen'] = (float) $ekim['gerceklesen_kar_tl'];
    }
    if ($satirlar) {
        echo '<h3 style="margin-top:8px">Kâr karşılaştırması</h3>';
        kar_grafigi($satirlar);
    }
    echo '</div>';
}
