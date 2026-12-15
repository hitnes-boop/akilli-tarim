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

    $urunler = $pdo->query('SELECT ad, urun_id FROM URUN')->fetchAll(PDO::FETCH_KEY_PAIR);
    $sonuc = ['eklenen' => 0, 'guncellenen' => 0, 'reddedilen' => []];
    $satir_no = 1;

    while (($alanlar = $oku()) !== false) {
        $satir_no++;
        if ($alanlar === [null]) continue; // boş satır
        $reddet = function (string $neden) use (&$sonuc, $satir_no): void {
            $sonuc['reddedilen'][] = "Satır $satir_no: $neden";
        };
        if (count($alanlar) !== count($beklenen)) { $reddet('sütun sayısı yanlış'); continue; }
        $s = array_combine($beklenen, array_map(fn($v) => trim((string) $v), $alanlar));
        $urun_id = $urunler[$s['urun']] ?? null;
        if ($urun_id === null) { $reddet('bilinmeyen ürün "' . $s['urun'] . '"'); continue; }

        if ($tur === 'Fiyat') {
            $fiyat = csv_sayi($s['fiyat']);
            if ($fiyat === null || $fiyat <= 0)   { $reddet('fiyat sıfırdan büyük bir sayı olmalı'); continue; }
            if ($s['birim'] !== 'TL/ton')         { $reddet('birim TL/ton olmalı'); continue; }
            if (!csv_tarih_gecerli($s['tarih']))  { $reddet('tarih YYYY-AA-GG olmalı'); continue; }

            // Aynı ürün ve tarih tek satır kalmalı: v_ekim_kar en son tarihli fiyatı bekliyor
            $st = $pdo->prepare('UPDATE FIYAT SET fiyat_tl_ton = ?, kaynak_id = ? WHERE urun_id = ? AND tarih = ?');
            $st->execute([$fiyat, $kaynak_id, $urun_id, $s['tarih']]);
            if ($st->rowCount() > 0) { $sonuc['guncellenen']++; continue; }
            $pdo->prepare('INSERT INTO FIYAT (urun_id, kaynak_id, fiyat_tl_ton, tarih) VALUES (?, ?, ?, ?)')
                ->execute([$urun_id, $kaynak_id, $fiyat, $s['tarih']]);
            $sonuc['eklenen']++;
        } elseif ($tur === 'Verim') {
            $yil = filter_var($s['yil'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1950, 'max_range' => 2100]]);
            $verim = csv_sayi($s['verim_kg_da']);
            if ($s['il'] === '')                  { $reddet('il boş olamaz'); continue; }
            if ($yil === false)                   { $reddet('yıl geçersiz'); continue; }
            if ($verim === null || $verim <= 0)   { $reddet('verim sıfırdan büyük bir sayı olmalı'); continue; }

            $st = $pdo->prepare('UPDATE VERIM SET verim_kg_da = ?, kaynak_id = ? WHERE urun_id = ? AND il = ? AND yil = ?');
            $st->execute([$verim, $kaynak_id, $urun_id, $s['il'], $yil]);
            if ($st->rowCount() > 0) { $sonuc['guncellenen']++; continue; }
            $pdo->prepare('INSERT INTO VERIM (urun_id, kaynak_id, il, yil, verim_kg_da) VALUES (?, ?, ?, ?, ?)')
                ->execute([$urun_id, $kaynak_id, $s['il'], $yil, $verim]);
            $sonuc['eklenen']++;
        } else {
            $d = [];
            $hata = null;
            foreach (['ph_min' => 14, 'ph_max' => 14, 'nem_min' => 100, 'nem_max' => 100] as $ad => $ust) {
                $d[$ad] = $s[$ad] === '' ? null : csv_sayi($s[$ad]);
                if ($s[$ad] !== '' && ($d[$ad] === null || $d[$ad] < 0 || $d[$ad] > $ust)) $hata = "$ad geçersiz";
            }
            foreach (['ph', 'nem'] as $ad) {
                if ($d[$ad . '_min'] !== null && $d[$ad . '_max'] !== null && $d[$ad . '_min'] > $d[$ad . '_max']) {
                    $hata = $ad . '_min, ' . $ad . '_max değerinden büyük';
                }
            }
            foreach (['tuz_max', 'fosfor_min'] as $ad) {
                $d[$ad] = $s[$ad] === '' ? null : $s[$ad];
                if ($d[$ad] !== null && !in_array($d[$ad], CSV_SEVIYE, true)) $hata = "$ad Düşük/Orta/Yüksek olmalı";
            }
            if ($hata !== null) { $reddet($hata); continue; }

            // Yeni ürün eklenmez (dosyada kategori yok); yalnızca gereksinimler güncellenir
            $pdo->prepare('UPDATE URUN SET ph_min = ?, ph_max = ?, nem_min = ?, nem_max = ?, tuz_max = ?, fosfor_min = ?, kaynak_id = ?
                            WHERE urun_id = ?')
                ->execute([...array_values($d), $kaynak_id, $urun_id]);
            $sonuc['guncellenen']++;
        }
    }
    fclose($akis);
    return $sonuc;
}
