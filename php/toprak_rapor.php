<?php
// Toprak analiz raporu dosyasını (CSV: Parametre;Değer;Birim) okur — veritabanına yazmaz
declare(strict_types=1);

/*
 * Sınır değerlerin kaynağı: Ateş ve Turan, "Bingöl İli Merkez İlçesi Tarım Topraklarının Bazı Özellikleri ve
 * Verimlilik Düzeyleri", Türkiye Tarımsal Araştırmalar Dergisi 2(2):108-113, Tablo 2
 *   toplam tuz %  : Richards (1954)            0,00-0,15 tuzsuz · 0,15-0,35 hafif · 0,35 üstü orta/çok tuzlu
 *   P2O5 kg/da    : Ülgen ve Yurtsever (1995)  0-6 çok az/az · 6-9 orta · 9 üstü yüksek/çok yüksek
 * EC (dS/m = mS/cm) : OGM sınır değerler tablosu  <2 tuzsuz · 2-4 hafif · 4 üstü orta/çok tuzlu
 * Kaynaktaki sınıfların uygulamadaki üç düzeye (Düşük/Orta/Yüksek) indirilmesi bu projenin kararıdır.
 */
const RAPOR_SINIR = [
    'tuz_yuzde' => [0.15, 0.35],
    'tuz_ec'    => [2.0, 4.0],
    'fosfor'    => [6.0, 9.0],
];
const RAPOR_KAYNAK = 'Tuz: Richards (1954) / OGM; fosfor: Ülgen ve Yurtsever (1995)';

// Türkçe harfleri sadeleştirip küçültür: "Toplam Tuz (%)" → "toplam tuz (%)"
function rapor_sade(string $s): string
{
    $s = strtr($s, ['İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ş' => 's', 'ş' => 's', 'Ğ' => 'g', 'ğ' => 'g',
                    'Ü' => 'u', 'ü' => 'u', 'Ö' => 'o', 'ö' => 'o', 'Ç' => 'c', 'ç' => 'c', '₂' => '2', '₅' => '5']);
    return trim(mb_strtolower($s));
}

// Ondalık ayraç virgül ya da nokta; binlik ayracı kabul edilmez
function rapor_sayi(string $v): ?float
{
    $v = str_replace(',', '.', trim($v));
    return preg_match('/^-?\d+(\.\d+)?$/', $v) ? (float) $v : null;
}

function rapor_tarih(string $v): ?string
{
    foreach (['!d.m.Y', '!Y-m-d', '!d/m/Y'] as $bicim) {
        $t = DateTime::createFromFormat($bicim, $v);
        $h = DateTime::getLastErrors();
        if ($t && ($h === false || $h['warning_count'] + $h['error_count'] === 0) && (int) $t->format('Y') >= 1990) {
            return $t > new DateTime('today') ? null : $t->format('Y-m-d');
        }
    }
    return null;
}

// Parametre adından hangi ölçüm alanı olduğunu bulur; tanınmazsa null
function rapor_alan_adi(string $s): ?string
{
    return match (true) {
        str_contains($s, 'tarih')                                   => 'olcum_tarihi',
        str_contains($s, 'doygunluk'), str_contains($s, 'saturasyon') => 'doygunluk',
        (bool) preg_match('/^ph\b/', $s)                            => 'ph',
        str_contains($s, 'tuz'), (bool) preg_match('/^ec\b/', $s)   => 'tuz',
        str_contains($s, 'fosfor'), str_contains($s, 'p2o5')        => 'fosfor',
        (bool) preg_match('/^nem\b/', $s)                           => 'nem',
        default                                                     => null,
    };
}

// Tuz ya da fosfor değerini Düşük / Orta / Yüksek düzeyine çevirir.
// Döner: [düzey, null] ya da birim yanlışsa [null, hata metni]
function rapor_duzey(string $alan, float $x, string $birim): array
{
    if ($alan === 'tuz') {
        if ($birim === '%' && $x <= 100) {
            $tur = 'tuz_yuzde';
        } elseif (in_array($birim, ['ds/m', 'ds.m-1', 'dsm-1', 'ms/cm', 'ms.cm-1', 'mscm-1'], true)) {
            $tur = 'tuz_ec';
        } else {
            return [null, 'tuz birimi % ya da dS/m (mS/cm) olmalı.'];
        }
    } else {
        if ($birim !== 'kg/da') return [null, 'fosfor P2O5 olarak kg/da biriminde olmalı.'];
        $tur = 'fosfor';
    }
    [$dusuk, $orta] = RAPOR_SINIR[$tur];
    // Tuzda sınır değer alt sınıfta, fosforda 6 "Orta" sınıfında sayılır
    $alt = $alan === 'fosfor' ? $x < $dusuk : $x <= $dusuk;
    return [$alt ? 'Düşük' : ($x <= $orta ? 'Orta' : 'Yüksek'), null];
}

/**
 * @return array{olcum:array, satirlar:array<array{string,string,string}>, hatalar:string[]}
 *         hatalar boş değilse dosya kaydedilmemelidir. satirlar: [parametre, dosyadaki değer, yapılan işlem]
 */
function toprak_raporu_oku(string $icerik): array
{
    $olcum = ['olcum_tarihi' => null, 'ph' => null, 'nem' => null, 'tuz' => null, 'fosfor' => null];
    $satirlar = [];
    $hatalar = [];

    // Türkçe Excel "CSV" kaydederken çoğunlukla Windows-1254 kullanır
    if (!mb_check_encoding($icerik, 'UTF-8')) {
        $icerik = (string) iconv('Windows-1254', 'UTF-8//IGNORE', $icerik);
    }
    $icerik = preg_replace('/^\xEF\xBB\xBF/', '', $icerik);
    $ham = preg_split('/\r\n|\r|\n/', $icerik);
    if (count($ham) > 60) {
        return ['olcum' => $olcum, 'satirlar' => [], 'hatalar' => ['Dosya en çok 60 satır olabilir (tek bir analiz raporu).']];
    }
    $ayrac = str_contains($ham[0], ';') ? ';' : (str_contains($ham[0], "\t") ? "\t" : ',');
    $baslik = array_map(fn($s) => rapor_sade((string) $s), str_getcsv($ham[0], $ayrac, '"', ''));
    if (array_slice($baslik, 0, 2) !== ['parametre', 'deger']) {
        return ['olcum' => $olcum, 'satirlar' => [], 'hatalar' => ['İlk satır "Parametre;Değer;Birim" olmalı. Örnek dosyayı indirip doldurun.']];
    }

    $gorulen = [];
    foreach (array_slice($ham, 1, null, true) as $i => $satir) {
        if (trim($satir, " ;,\t") === '') continue;
        $a = array_map(fn($s) => trim((string) $s), str_getcsv($satir, $ayrac, '"', ''));
        $no = $i + 1;
        if (count($a) > 3 && implode('', array_slice($a, 3)) !== '') {
            $hatalar[] = "Satır $no: fazla sütun var (virgüllü sayılar için ayraç noktalı virgül olmalı).";
            continue;
        }
        [$ad, $deger, $birim] = array_pad($a, 3, '');
        if ($deger === '') continue;

        $s = rapor_sade($ad);
        $b = str_replace(' ', '', rapor_sade($birim));
        $alan = rapor_alan_adi($s);
        $gosterim = trim($deger . ' ' . $birim);

        if ($alan === null || $alan === 'doygunluk') {
            $satirlar[] = [$ad, $gosterim, $alan === null ? 'Kullanılmıyor' : 'Kullanılmıyor (toprak nemi değildir)'];
            continue;
        }
        if (isset($gorulen[$alan])) {
            $hatalar[] = "Satır $no: \"$ad\" ikinci kez yazılmış.";
            continue;
        }
        $gorulen[$alan] = true;

        if ($alan === 'olcum_tarihi') {
            $t = rapor_tarih($deger);
            if ($t === null) { $hatalar[] = "Satır $no: tarih GG.AA.YYYY olmalı ve ileri bir tarih olmamalı."; continue; }
            $olcum[$alan] = $t;
            $satirlar[] = [$ad, $deger, 'Ölçüm tarihi'];
            continue;
        }

        $x = rapor_sayi($deger);
        if ($x === null || $x < 0) { $hatalar[] = "Satır $no: \"$ad\" için geçerli bir sayı yazın."; continue; }

        if ($alan === 'ph' || $alan === 'nem') {
            $ust = $alan === 'ph' ? 14 : 100;
            if ($x > $ust) { $hatalar[] = "Satır $no: $ad 0 ile $ust arasında olmalı."; continue; }
            $olcum[$alan] = $x;
            $satirlar[] = [$ad, $gosterim, $alan === 'ph' ? 'pH' : 'Nem %'];
            continue;
        }

        // tuz ya da fosfor: birim denetlenir, değer Düşük / Orta / Yüksek düzeyine çevrilir
        [$duzey, $birim_hatasi] = rapor_duzey($alan, $x, $b);
        if ($birim_hatasi !== null) { $hatalar[] = "Satır $no: $birim_hatasi"; continue; }
        $olcum[$alan] = $duzey;
        $satirlar[] = [$ad, $gosterim, ($alan === 'tuz' ? 'Tuz: ' : 'Fosfor: ') . $duzey];
    }

    if (!$hatalar) {
        if ($olcum['olcum_tarihi'] === null) $hatalar[] = 'Analiz tarihi satırı eksik.';
        if ($olcum['ph'] === null && $olcum['nem'] === null && $olcum['tuz'] === null && $olcum['fosfor'] === null) {
            $hatalar[] = 'Dosyada pH, tuz, fosfor ya da nem değeri yok.';
        }
    }
    return ['olcum' => $olcum, 'satirlar' => $satirlar, 'hatalar' => $hatalar];
}
