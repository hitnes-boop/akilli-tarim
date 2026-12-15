<?php
// CSV içe aktarma kuralları (M4): TMO fiyat, TÜİK verim, FAO gereksinim
declare(strict_types=1);

// Kaynağın türü dosyanın biçimini belirler; başlık birebir aynı olmalıdır
const CSV_BASLIK = [
    'Fiyat'      => ['urun', 'fiyat', 'birim', 'tarih'],
    'Verim'      => ['urun', 'il', 'yil', 'verim_kg_da'],
    'Gereksinim' => ['urun', 'ph_min', 'ph_max', 'nem_min', 'nem_max', 'tuz_max', 'fosfor_min'],
];
const CSV_SEVIYE = ['Düşük', 'Orta', 'Yüksek'];

function csv_tarih_gecerli(string $t): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $t);
    return $d && $d->format('Y-m-d') === $t;
}

// Ondalık ayraç nokta; geçersizse null
function csv_sayi(string $v): ?float
{
    return is_numeric($v) && is_finite((float) $v) ? (float) $v : null;
}

// Önce günceller; güncellenen satır yoksa ekler. Döner: ['guncellenen'] ya da ['eklenen']
function csv_guncelle_ya_da_ekle(PDO $pdo, string $guncelle, array $guncelle_deger, string $ekle, array $ekle_deger): array
{
    $st = $pdo->prepare($guncelle);
    $st->execute($guncelle_deger);
    if ($st->rowCount() > 0) return ['guncellenen'];
    $pdo->prepare($ekle)->execute($ekle_deger);
    return ['eklenen'];
}

// Aşağıdaki üç satır işleyicisi satırı doğrular ve yazar.
// Döner: ['eklenen'] | ['guncellenen'] | ['reddedilen', neden]

function csv_fiyat_satiri(PDO $pdo, array $s, int $urun_id, int $kaynak_id): array
{
    $fiyat = csv_sayi($s['fiyat']);
    if ($fiyat === null || $fiyat <= 0)  return ['reddedilen', 'fiyat sıfırdan büyük bir sayı olmalı'];
    if ($s['birim'] !== 'TL/ton')        return ['reddedilen', 'birim TL/ton olmalı'];
    if (!csv_tarih_gecerli($s['tarih'])) return ['reddedilen', 'tarih YYYY-AA-GG olmalı'];

    // Aynı ürün ve tarih tek satır kalmalı: v_ekim_kar en son tarihli fiyatı bekliyor
    return csv_guncelle_ya_da_ekle($pdo,
        'UPDATE FIYAT SET fiyat_tl_ton = ?, kaynak_id = ? WHERE urun_id = ? AND tarih = ?',
        [$fiyat, $kaynak_id, $urun_id, $s['tarih']],
        'INSERT INTO FIYAT (urun_id, kaynak_id, fiyat_tl_ton, tarih) VALUES (?, ?, ?, ?)',
        [$urun_id, $kaynak_id, $fiyat, $s['tarih']]);
}

function csv_verim_satiri(PDO $pdo, array $s, int $urun_id, int $kaynak_id): array
{
    $yil = filter_var($s['yil'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1950, 'max_range' => 2100]]);
    $verim = csv_sayi($s['verim_kg_da']);
    if ($s['il'] === '')                return ['reddedilen', 'il boş olamaz'];
    if ($yil === false)                 return ['reddedilen', 'yıl geçersiz'];
    if ($verim === null || $verim <= 0) return ['reddedilen', 'verim sıfırdan büyük bir sayı olmalı'];

    return csv_guncelle_ya_da_ekle($pdo,
        'UPDATE VERIM SET verim_kg_da = ?, kaynak_id = ? WHERE urun_id = ? AND il = ? AND yil = ?',
        [$verim, $kaynak_id, $urun_id, $s['il'], $yil],
        'INSERT INTO VERIM (urun_id, kaynak_id, il, yil, verim_kg_da) VALUES (?, ?, ?, ?, ?)',
        [$urun_id, $kaynak_id, $s['il'], $yil, $verim]);
}

function csv_gereksinim_satiri(PDO $pdo, array $s, int $urun_id, int $kaynak_id): array
{
    $d = [];
    $hata = null;
    // pH ve nem: boş olabilir, doluysa 0 ile üst sınır arasında bir sayı
    foreach (['ph_min' => 14, 'ph_max' => 14, 'nem_min' => 100, 'nem_max' => 100] as $ad => $ust) {
        $d[$ad] = $s[$ad] === '' ? null : csv_sayi($s[$ad]);
        if ($s[$ad] !== '' && ($d[$ad] === null || $d[$ad] < 0 || $d[$ad] > $ust)) $hata = "$ad geçersiz";
    }
    foreach (['ph', 'nem'] as $ad) {
        if ($d[$ad . '_min'] !== null && $d[$ad . '_max'] !== null && $d[$ad . '_min'] > $d[$ad . '_max']) {
            $hata = $ad . '_min, ' . $ad . '_max değerinden büyük';
        }
    }
    // tuz ve fosfor: boş olabilir, doluysa Düşük / Orta / Yüksek
    foreach (['tuz_max', 'fosfor_min'] as $ad) {
        $d[$ad] = $s[$ad] === '' ? null : $s[$ad];
        if ($d[$ad] !== null && !in_array($d[$ad], CSV_SEVIYE, true)) $hata = "$ad Düşük/Orta/Yüksek olmalı";
    }
    if ($hata !== null) return ['reddedilen', $hata];

    // Yeni ürün eklenmez (dosyada kategori yok); yalnızca gereksinimler güncellenir
    $pdo->prepare('UPDATE URUN SET ph_min = ?, ph_max = ?, nem_min = ?, nem_max = ?, tuz_max = ?, fosfor_min = ?, kaynak_id = ?
                    WHERE urun_id = ?')
        ->execute([...array_values($d), $kaynak_id, $urun_id]);
    return ['guncellenen'];
}

/**
 * Dosya bozuksa (kodlama, başlık) InvalidArgumentException atar ve hiçbir şey yazmaz.
 * Hatalı satırlar tek tek reddedilir. İşlemi (transaction) çağıran yönetir.
 * @return array{eklenen:int, guncellenen:int, reddedilen:string[]}
 */
function csv_aktar(PDO $pdo, string $icerik, int $kaynak_id, string $tur): array
{
    if (!isset(CSV_BASLIK[$tur])) throw new InvalidArgumentException('Bu kaynak türü için CSV aktarımı yok.');
    if (!mb_check_encoding($icerik, 'UTF-8')) throw new InvalidArgumentException('Dosya UTF-8 olmalı.');
    $icerik = preg_replace('/^\xEF\xBB\xBF/', '', $icerik); // Excel'in eklediği BOM

    $akis = fopen('php://temp', 'r+');
    fwrite($akis, $icerik);
    rewind($akis);
    $oku = fn() => fgetcsv($akis, null, ',', '"', '');

    $beklenen = CSV_BASLIK[$tur];
    $baslik = $oku();
    if ($baslik === false || array_map(fn($s) => trim((string) $s), $baslik) !== $beklenen) {
        throw new InvalidArgumentException('Başlık satırı farklı. Beklenen: ' . implode(',', $beklenen));
    }

    $satir_isleyici = ['Fiyat' => 'csv_fiyat_satiri', 'Verim' => 'csv_verim_satiri', 'Gereksinim' => 'csv_gereksinim_satiri'][$tur];
    $urunler = $pdo->query('SELECT ad, urun_id FROM URUN')->fetchAll(PDO::FETCH_KEY_PAIR);
    $sonuc = ['eklenen' => 0, 'guncellenen' => 0, 'reddedilen' => []];
    $satir_no = 1;

    while (($alanlar = $oku()) !== false) {
        $satir_no++;
        if ($alanlar === [null]) continue; // boş satır
        if (count($alanlar) !== count($beklenen)) {
            $sonuc['reddedilen'][] = "Satır $satir_no: sütun sayısı yanlış";
            continue;
        }
        $s = array_combine($beklenen, array_map(fn($v) => trim((string) $v), $alanlar));
        $urun_id = $urunler[$s['urun']] ?? null;
        if ($urun_id === null) {
            $sonuc['reddedilen'][] = "Satır $satir_no: bilinmeyen ürün \"" . $s['urun'] . '"';
            continue;
        }

        [$durum, $neden] = $satir_isleyici($pdo, $s, $urun_id, $kaynak_id) + [1 => null];
        if ($durum === 'reddedilen') $sonuc['reddedilen'][] = "Satır $satir_no: $neden";
        else $sonuc[$durum]++;
    }
    fclose($akis);
    return $sonuc;
}
