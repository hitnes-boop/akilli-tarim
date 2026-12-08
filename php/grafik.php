<?php
// 10 yıllık verim ve gider dağılımı grafikleri (Chart.js; kütüphane projede, internet gerektirmez)
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';

function grafik_kartlari(int $urun_id, string $urun, ?string $il, array $kalemler): void
{
    $st = db()->prepare('SELECT yil, verim_kg_da FROM VERIM WHERE urun_id = :u AND il = :il ORDER BY yil DESC LIMIT 10');
    $st->execute([':u' => $urun_id, ':il' => (string) $il]);
    $v = array_reverse($st->fetchAll());
    if (!$v) {
        $il = 'Türkiye';
        $st->execute([':u' => $urun_id, ':il' => $il]);
        $v = array_reverse($st->fetchAll());
    }

    echo '<div class="row" style="grid-template-columns:1.4fr 1fr"><div class="card"><h2>' . h(trim($il . ' ' . $urun)) . ' verimi (kg/da)</h2>';
    if (!$v) {
        echo '<div class="bos">Bu ürün için verim kaydı yok.</div>';
    } else {
        grafik_ciz('verimGrafik', ['type' => 'bar', 'data' => [
            'labels' => array_map(fn($r) => (string) $r['yil'], $v),
            'datasets' => [['label' => 'kg/da', 'data' => array_map(fn($r) => (float) $r['verim_kg_da'], $v), 'backgroundColor' => '#2F6B45', 'borderRadius' => 6]],
        ], 'options' => ['plugins' => ['legend' => ['display' => false]]]]);
        echo '<div class="sm" style="margin-top:6px">' . ($il === 'Türkiye' ? 'Ülke ortalaması · ' . h(verim_kaynagi($urun_id)) : 'Kaynak: TÜİK MEDAS') . '</div>';
    }
    echo '</div><div class="card"><h2>Gider dağılımı (TL/da)</h2>';
    $toplam = array_sum(array_map(fn($r) => (float) $r['tutar'], $kalemler));
    if ($toplam <= 0) {
        echo '<div class="bos">Dağılım için gider girin.</div>';
    } else {
        $dolu = array_values(array_filter($kalemler, fn($r) => (float) $r['tutar'] > 0));
        grafik_ciz('giderGrafik', ['type' => 'doughnut', 'data' => [
            'labels' => array_map(fn($r) => $r['ad'] . ' (' . sayi((float) $r['tutar'], 0) . ' TL)', $dolu),
            'datasets' => [['data' => array_map(fn($r) => (float) $r['tutar'], $dolu),
                            'backgroundColor' => ['#2F6B45', '#E3A93B', '#7DB58A', '#12281E', '#D98A3A', '#B7C95A']]],
        ], 'options' => ['plugins' => ['legend' => ['position' => 'right']]]]);
    }
    echo '</div></div>';
}

function verim_kaynagi(int $urun_id): string
{
    $st = db()->prepare("SELECT k.ad FROM VERIM v JOIN KAYNAK k ON k.kaynak_id = v.kaynak_id WHERE v.urun_id = ? AND v.il = 'Türkiye' ORDER BY v.yil DESC LIMIT 1");
    $st->execute([$urun_id]);
    return (string) $st->fetchColumn();
}
