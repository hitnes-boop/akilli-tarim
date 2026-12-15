<?php
// Seçilen ürün için ekim zamanı, yöntemi, sulama miktarı ve münavebe rehberi
declare(strict_types=1);
require_once __DIR__ . '/oneri.php';

/*
 * ekim: [zaman, yöntem, derinlik, sıklık (sıra arası × sıra üzeri), tohum miktarı, münavebe]
 *       Genel ziraat bilgisidir; yöreye ve çeşide göre değişir.
 * su:   FAO Sulama Suyu Yönetimi El Kitabı 3, Tablo 14 (mm / yetişme dönemi); null = tabloda yok
 * aylar: yetişme dönemi (1 = Ocak)
 */
const REHBER = [
    'Buğday' => [
        'ekim' => [
            'Ekim–Kasım (güzlük)',
            'Mibzerle sıraya ekim',
            '4–6 cm',
            'Sıra arası 12–17 cm, m²’de 450–550 tohum',
            '18–25 kg/dönüm',
            'Aynı tarlaya üst üste ekmeyin; arada baklagil ya da çapa bitkisi',
        ],
        'su' => [450, 650],
        'aylar' => [10, 11, 12, 1, 2, 3, 4, 5, 6],
    ],
    'Arpa' => [
        'ekim' => [
            'Ekim–Kasım (güzlük)',
            'Mibzerle sıraya ekim',
            '4–6 cm',
            'Sıra arası 12–17 cm, m²’de 400–500 tohum',
            '18–22 kg/dönüm',
            '2 yılda bir tahıl dışı ürünle değiştirin',
        ],
        'su' => [450, 650],
        'aylar' => [10, 11, 12, 1, 2, 3, 4, 5, 6],
    ],
    'Yulaf' => [
        'ekim' => [
            'Ekim–Kasım; soğuk yörede Mart',
            'Mibzerle sıraya ekim',
            '4–5 cm',
            'Sıra arası 15–20 cm',
            '14–18 kg/dönüm',
            'Tahıl üstüne ekmeyin',
        ],
        'su' => [450, 650],
        'aylar' => [10, 11, 12, 1, 2, 3, 4, 5, 6],
    ],
    'Çavdar' => [
        'ekim' => [
            'Eylül–Ekim (güzlük)',
            'Mibzerle sıraya ekim',
            '3–5 cm',
            'Sıra arası 15–18 cm',
            '14–18 kg/dönüm',
            'Tahıl üstüne ekmeyin',
        ],
        'su' => [450, 650],
        'aylar' => [10, 11, 12, 1, 2, 3, 4, 5, 6],
    ],
    'Kanola' => [
        'ekim' => [
            'Eylül–Ekim (güzlük)',
            'Hassas ekim, bastırılmış tohum yatağı',
            '1,5–2 cm',
            'Sıra arası 30–40 cm, sıra üzeri 5–8 cm',
            '0,4–0,6 kg/dönüm',
            'Aynı tarlaya en az 3–4 yıl arayla',
        ],
        'su' => null,
        'aylar' => [10, 11, 12, 1, 2, 3, 4, 5, 6],
    ],
    'Mısır' => [
        'ekim' => [
            'Nisan–Mayıs (toprak 10 °C üstünde)',
            'Pnömatik mibzer',
            '5–7 cm',
            'Sıra arası 70 cm, sıra üzeri 15–20 cm',
            '2–3 kg/dönüm',
            'Baklagil ya da buğdayla dönüşümlü',
        ],
        'su' => [500, 800],
        'aylar' => [5, 6, 7, 8, 9],
    ],
    'Çeltik' => [
        'ekim' => [
            'Mayıs',
            'Tesviyeli tavaya su altında serpme',
            'Toprak yüzeyi',
            'm²’de 400–500 tohum',
            '18–22 kg/dönüm',
            'Aynı tarlaya en çok 2–3 yıl üst üste',
        ],
        'su' => [450, 700],
        'aylar' => [5, 6, 7, 8, 9],
    ],
    'Ayçiçeği' => [
        'ekim' => [
            'Nisan',
            'Pnömatik mibzer',
            '4–6 cm',
            'Sıra arası 70 cm, sıra üzeri 25–35 cm',
            '0,4–0,5 kg/dönüm',
            'Aynı tarlaya 3–4 yıl arayla (orobanş riski)',
        ],
        'su' => [600, 1000],
        'aylar' => [4, 5, 6, 7, 8],
    ],
    'Soya' => [
        'ekim' => [
            'Nisan–Mayıs',
            'Mibzerle sıraya, bakteri aşılamalı',
            '3–5 cm',
            'Sıra arası 60–70 cm, sıra üzeri 4–6 cm',
            '7–9 kg/dönüm',
            '3 yılda bir aynı tarlaya',
        ],
        'su' => [450, 700],
        'aylar' => [5, 6, 7, 8, 9],
    ],
    'Kuru fasulye' => [
        'ekim' => [
            'Nisan sonu–Mayıs',
            'Mibzerle sıraya ekim',
            '4–6 cm',
            'Sıra arası 45–60 cm, sıra üzeri 8–10 cm',
            '8–12 kg/dönüm',
            '3–4 yılda bir aynı tarlaya',
        ],
        'su' => [300, 500],
        'aylar' => [5, 6, 7, 8],
    ],
    'Şeker pancarı' => [
        'ekim' => [
            'Mart–Nisan',
            'Pnömatik mibzer (sözleşmeli ekim)',
            '2–3 cm',
            'Sıra arası 45 cm, sıra üzeri 18–22 cm',
            'Dönümde yaklaşık 10.000 bitki',
            '4 yılda bir aynı tarlaya',
        ],
        'su' => [550, 750],
        'aylar' => [4, 5, 6, 7, 8, 9, 10],
    ],
    'Pamuk' => [
        'ekim' => [
            'Nisan–Mayıs (toprak 15 °C üstünde)',
            'Pnömatik mibzer',
            '3–5 cm',
            'Sıra arası 70 cm, sıra üzeri 10–15 cm',
            '2–2,5 kg/dönüm',
            'Buğday ya da baklagille dönüşümlü',
        ],
        'su' => [700, 1300],
        'aylar' => [5, 6, 7, 8, 9],
    ],
    'Patates' => [
        'ekim' => [
            'Mart–Mayıs',
            'Yumru dikimi, boğaz doldurma',
            '8–12 cm',
            'Sıra arası 70 cm, sıra üzeri 25–35 cm',
            '250–350 kg/dönüm tohumluk yumru',
            '3–4 yılda bir aynı tarlaya',
        ],
        'su' => [500, 700],
        'aylar' => [4, 5, 6, 7, 8],
    ],
    'Domates' => [
        'ekim' => [
            'Nisan–Mayıs (don bittikten sonra)',
            'Fide dikimi',
            'Fide kök boğazına kadar',
            'Sıra arası 100–140 cm, sıra üzeri 30–50 cm',
            '2.000–3.000 fide/dönüm',
            '3–4 yılda bir aynı tarlaya',
        ],
        'su' => [400, 800],
        'aylar' => [5, 6, 7, 8, 9],
    ],
    'Soğan' => [
        'ekim' => [
            'Şubat–Nisan',
            'Tohum ya da arpacık',
            '2–3 cm',
            'Sıra arası 25–30 cm, sıra üzeri 5–10 cm',
            'Tohum 0,4–0,6 kg/dönüm; arpacık 80–120 kg/dönüm',
            '3–4 yılda bir aynı tarlaya',
        ],
        'su' => [350, 550],
        'aylar' => [3, 4, 5, 6, 7, 8],
    ],
    'Yonca' => [
        'ekim' => [
            'Mart–Nisan ya da Eylül',
            'Sık sıraya ekim, bastırma',
            '1–2 cm',
            'Sıra arası 15–20 cm',
            '2–3 kg/dönüm',
            'Çok yıllık (4–5 yıl); söküm sonrası birkaç yıl ara',
        ],
        'su' => [800, 1600],
        'aylar' => [4, 5, 6, 7, 8, 9],
    ],
];

function ekim_rehberi_karti(array $parsel, string $urun): void
{
    $r = REHBER[$urun] ?? null;
    echo '<div class="card"><h2>' . h($urun) . ' ekim rehberi</h2>';
    if (!$r) { echo '<div class="bos">Bu ürün için rehber yok.</div></div>'; return; }

    echo '<table>';
    foreach (['Ne zaman', 'Nasıl', 'Ekim derinliği', 'Ekim sıklığı', 'Tohum miktarı', 'Kaç yılda bir'] as $i => $baslik) {
        echo '<tr><td><b>' . $baslik . '</b></td><td>' . h($r['ekim'][$i]) . '</td></tr>';
    }
    echo '</table>';

    echo '<h3 style="margin-top:14px">Sulama planı (' . h($parsel['ad']) . ', ' . sayi((float) $parsel['alan_da']) . ' dönüm)</h3>';
    $iklim = $r['su'] ? iklim_al($parsel) : null;
    if (!$r['su']) {
        echo '<div class="note w">Bu ürün FAO su ihtiyacı tablosunda yok; il tarım müdürlüğüne danışın.</div>';
    } elseif (!$iklim) {
        echo '<div class="note w">Yağış verisi alınamadı (internet gerekli). Dönemlik su ihtiyacı ' . $r['su'][0] . '–' . $r['su'][1] . ' mm.</div>';
    } else {
        $ihtiyac = array_sum($r['su']) / 2;
        $aylik = $ihtiyac / count($r['aylar']);
        $toplam = 0.0;
        echo '<table><tr><th>Ay</th><th class="num">Yağış (mm)</th><th class="num">Sulama (m³/dönüm)</th><th class="num">Haftalık (m³/dönüm)</th></tr>';
        foreach ($r['aylar'] as $a) {
            $yagis = (float) $iklim['aylik_yagis'][$a - 1];
            $acik = max(0, $aylik - $yagis);          // 1 mm = dönüme 1 m³
            $toplam += $acik;
            echo '<tr><td>' . AYLAR[$a - 1] . '</td><td class="num">' . sayi($yagis, 0) . '</td><td class="num">' . sayi($acik, 0)
               . '</td><td class="num">' . ($acik > 0 ? sayi($acik / 4.3, 0) : 'gerekmez') . '</td></tr>';
        }
        echo '</table><div class="note ok" style="margin-top:8px">Sezonda yaklaşık <b>' . sayi($toplam, 0) . ' m³/dönüm</b>, tarlanın tamamı için <b>'
           . sayi($toplam * (float) $parsel['alan_da'], 0) . ' m³</b> sulama suyu.</div>';
        echo '<div class="sm" style="margin-top:6px">Hesap: FAO dönemlik su ihtiyacı (' . $r['su'][0] . '–' . $r['su'][1]
           . ' mm, ortası) aylara eşit bölünür, son 5 yılın ortalama yağışı düşülür. Sulama kayıpları ve toprağın depoladığı su hesaba katılmaz.</div>';
    }
    echo '<div class="sm" style="margin-top:8px">Ekim bilgileri genel rehberdir; çeşit ve yöreye göre değişir. Uygulamadan önce danışmanınıza ya da il tarım müdürlüğüne doğrulatın.</div></div>';
}
