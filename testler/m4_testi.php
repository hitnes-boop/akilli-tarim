<?php
// M4 kuralları testi: CSV içe aktarma, paylaşım ve danışman erişimi.
// Çalıştırma (proje kök klasöründen): php testler/m4_testi.php
// Testler bir işlem içinde çalışır ve sonunda geri alınır, veritabanı değişmez.
declare(strict_types=1);
require_once __DIR__ . '/../php/db.php';
require_once __DIR__ . '/../php/csv_aktar.php';
require_once __DIR__ . '/../php/paylasim.php';

$pdo = db();
$pdo->beginTransaction();
$basarisiz = 0;

function sonuc(string $ad, bool $tamam): void
{
    global $basarisiz;
    if (!$tamam) $basarisiz++;
    echo ($tamam ? 'OK   ' : 'HATA ') . $ad . PHP_EOL;
}

function reddedilmeli(string $ad, callable $islem): void
{
    try {
        $islem();
        sonuc($ad, false);
    } catch (PDOException | InvalidArgumentException) {
        sonuc($ad, true);
    }
}

$say = fn(string $t): int => (int) $pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn();
$kaynak = fn(string $tur): int => (int) $pdo->query("SELECT kaynak_id FROM KAYNAK WHERE tur = '$tur' LIMIT 1")->fetchColumn();

// ---- CSV içe aktarma
$once = $say('FIYAT');
reddedilmeli('yanlış başlıklı dosya tümüyle reddedilir', fn() => csv_aktar($pdo, "urun,fiyat\nBuğday,1\n", $kaynak('Fiyat'), 'Fiyat'));
reddedilmeli('UTF-8 olmayan dosya', fn() => csv_aktar($pdo, "urun,fiyat,birim,tarih\nBu\xF0day,1,TL/ton,2026-01-01\n", $kaynak('Fiyat'), 'Fiyat'));
reddedilmeli('CSV almayan kaynak türü', fn() => csv_aktar($pdo, "urun\n", $kaynak('Hava'), 'Hava'));
sonuc('reddedilen dosyalar kayıt eklemez', $say('FIYAT') === $once);

$csv = "\xEF\xBB\xBFurun,fiyat,birim,tarih\r\nBuğday,17000,TL/ton,2099-01-01\r\nNohut,100,TL/ton,2099-01-01\r\n"
     . "Arpa,-5,TL/ton,2099-01-01\r\nArpa,100,TL/kg,2099-01-01\r\nArpa,100,TL/ton,01.01.2099\r\n";
$s = csv_aktar($pdo, $csv, $kaynak('Fiyat'), 'Fiyat');
sonuc('BOM ve CRLF kabul edilir; 1 eklenir, 4 satır reddedilir', $s['eklenen'] === 1 && count($s['reddedilen']) === 4);
$s = csv_aktar($pdo, $csv, $kaynak('Fiyat'), 'Fiyat');
sonuc('aynı ürün ve tarih ikinci kez eklenmez, güncellenir', $s['guncellenen'] === 1 && $say('FIYAT') === $once + 1);

$s = csv_aktar($pdo, "urun,il,yil,verim_kg_da\nArpa,Ankara,2025,200\nArpa,Ankara,2025,210\nArpa,,2025,200\n", $kaynak('Verim'), 'Verim');
sonuc('verim: ekle, güncelle, boş ili reddet', [$s['eklenen'], $s['guncellenen'], count($s['reddedilen'])] === [1, 1, 1]);

$s = csv_aktar($pdo, "urun,ph_min,ph_max,nem_min,nem_max,tuz_max,fosfor_min\nBuğday,6,7,,,Düşük,\nArpa,8,6,,,,\nArpa,6,7,,,Çok,\n",
    $kaynak('Gereksinim'), 'Gereksinim');
sonuc('gereksinim: 1 güncellenir, ters aralık ve bilinmeyen seviye reddedilir', $s['guncellenen'] === 1 && count($s['reddedilen']) === 2);

// ---- paylaşım ve danışman erişimi
$ekle = $pdo->prepare("INSERT INTO KULLANICI (ad, email, parola_tuz, parola_hash, rol) VALUES ('T', ?, 't', 'h', ?)");
$ekle->execute(['m4-ciftci@ornek.test', 'Çiftçi']);
$ciftci = (int) $pdo->lastInsertId();
$ekle->execute(['m4-danisman@ornek.test', 'Danışman']);
$danisman = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO PARSEL (kullanici_id, ad, alan_da, sinir_geojson) VALUES ($ciftci, 'M4', 1, '{}')");
$parsel = (int) $pdo->lastInsertId();

// Hata veren hazır ifade yeniden kullanılamadığı için her denemede baştan hazırlanır
$paylas = fn(int $p, int $d) => $pdo->prepare('INSERT INTO PAYLASIM (parsel_id, danisman_id) VALUES (?, ?)')->execute([$p, $d]);
sonuc('paylaşılmadan önce danışman hiçbir parsel görmez', paylasilan_parseller($pdo, $danisman) === []);
reddedilmeli('çiftçiyle paylaşım (tetikleyici)', fn() => $paylas($parsel, $ciftci));
$paylas($parsel, $danisman);
$paylasim = (int) $pdo->lastInsertId();
reddedilmeli('aynı danışmanla ikinci paylaşım (UNIQUE)', fn() => $paylas($parsel, $danisman));
sonuc('danışman yalnızca paylaşılan parseli görür', array_column(paylasilan_parseller($pdo, $danisman), 'parsel_id') === [$parsel]);
reddedilmeli('boş not (CHECK)', fn() => $pdo->exec("INSERT INTO DANISMAN_NOTU (paylasim_id, metin) VALUES ($paylasim, '  ')"));
$pdo->exec("INSERT INTO DANISMAN_NOTU (paylasim_id, metin) VALUES ($paylasim, 'deneme')");
sonuc('not parsel için listelenir', count(parsel_notlari($pdo, $parsel)) === 1 && count(parsel_notlari($pdo, $parsel, $danisman)) === 1);
sonuc('başka danışman notu görmez', parsel_notlari($pdo, $parsel, $danisman + 1000) === []);

$pdo->rollBack();
echo PHP_EOL . ($basarisiz === 0 ? 'Tüm testler geçti.' : $basarisiz . ' test başarısız.') . PHP_EOL;
exit($basarisiz === 0 ? 0 : 1);
