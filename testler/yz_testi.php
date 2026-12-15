<?php
// Yapay zekâ tahmini yardımcı fonksiyonları testi: API anahtarı ve internet GEREKTİRMEZ.
// Çalıştırma (proje kök klasöründen): php testler/yz_testi.php
// Yalnızca yanıtı ayıklayan ve gizliliği denetleyen fonksiyonlar sınanır; veritabanına yazılmaz.
declare(strict_types=1);
require_once __DIR__ . '/../php/yz_ortak.php';

$basarisiz = 0;
function sonuc(string $ad, bool $tamam): void
{
    global $basarisiz;
    if (!$tamam) $basarisiz++;
    echo ($tamam ? 'OK   ' : 'HATA ') . $ad . PHP_EOL;
}

$urunler = ['Arpa', 'Buğday', 'Mısır'];

// ---- yz_yaniti_ayikla: yapay zekânın metnini doğrular
$temiz = '{"urunler":[{"ad":"Buğday","verim_min":250,"verim_max":320,"guven":"orta","not":"Konya için uygun"}]}';
$s = yz_yaniti_ayikla($temiz, $urunler);
sonuc('geçerli yanıt okunur', ($s['Buğday']['min'] ?? null) === 250.0 && $s['Buğday']['max'] === 320.0 && $s['Buğday']['guven'] === 'orta');

$s = yz_yaniti_ayikla("Tabii, işte sonuç:\n```json\n" . $temiz . "\n```\nUmarım yardımcı olur.", $urunler);
sonuc('yanıt metnin içine gömülü olsa da JSON bulunur', isset($s['Buğday']));

$s = yz_yaniti_ayikla('{"urunler":[{"ad":"Buğday","verim_min":300,"verim_max":200,"guven":"orta","not":""}]}', $urunler);
sonuc('en çok < en az ise en çok en aza eşitlenir', $s['Buğday']['min'] === 300.0 && $s['Buğday']['max'] === 300.0);

$s = yz_yaniti_ayikla('{"urunler":[{"ad":"Buğday","verim_min":-50,"verim_max":100,"guven":"orta","not":""}]}', $urunler);
sonuc('negatif verim 0 yapılır', $s['Buğday']['min'] === 0.0);

$s = yz_yaniti_ayikla('{"urunler":[{"ad":"Muz","verim_min":1,"verim_max":2,"guven":"yüksek","not":""}]}', $urunler);
sonuc('listede olmayan ürün atlanır', $s === []);

$s = yz_yaniti_ayikla('{"urunler":[{"ad":"Arpa","verim_min":"çok","verim_max":2,"guven":"yüksek","not":""}]}', $urunler);
sonuc('sayı olmayan verim atlanır', $s === []);

$s = yz_yaniti_ayikla('{"urunler":[{"ad":"Arpa","verim_min":10,"verim_max":20,"guven":"kesin","not":""}]}', $urunler);
sonuc('bilinmeyen güven düzeyi "düşük" olur', $s['Arpa']['guven'] === 'düşük');

$s = yz_yaniti_ayikla('{"urunler":[{"ad":"Arpa","verim_min":10,"verim_max":20,"guven":"orta","not":"' . str_repeat('a', 400) . '"}]}', $urunler);
sonuc('not en çok 160 karakter olur', mb_strlen($s['Arpa']['not']) === 160);

sonuc('bozuk JSON boş sonuç verir', yz_yaniti_ayikla('bu bir JSON değil', $urunler) === []);
sonuc('boş metin boş sonuç verir', yz_yaniti_ayikla('', $urunler) === []);

// ---- gizlilik: yapay zekâya kullanıcı adı, e-posta ve parsel adı gitmez
$parsel = db()->query('SELECT p.*, k.ad AS sahip_adi, k.email FROM PARSEL p JOIN KULLANICI k ON k.kullanici_id = p.kullanici_id ORDER BY p.parsel_id LIMIT 1')->fetch();
$iklim = ['sicaklik' => array_fill(0, 12, 12.0), 'aylik_yagis' => array_fill(0, 12, 30.0), 'yagis' => 360.0];
$baglam = yz_baglam($parsel, $iklim, false, $urunler);
$istek = yz_istek_metni($baglam);
sonuc('istekte kullanıcı adı yok', !str_contains($istek, (string) $parsel['sahip_adi']));
sonuc('istekte e-posta yok', !str_contains($istek, (string) $parsel['email']));
sonuc('istekte parselin adı yok', !str_contains($istek, (string) $parsel['ad']));
sonuc('istekte konum (il/ilçe), alan ve ürün listesi var', str_contains($istek, (string) $parsel['il']) && str_contains($istek, 'alan_donum') && str_contains($istek, 'Buğday'));
sonuc('istek "fiyat, kâr yazma" kuralını içerir', str_contains($istek, 'Fiyat, gelir, kâr'));

// ---- anahtar yoksa güvenli hata
if (yz_anahtar() === null) {
    $r = yz_tahmin_uret($parsel, false);
    sonuc('anahtar yoksa tahmin üretilmez ve açık bir hata döner', $r['ok'] === false && str_contains((string) $r['hata'], 'anahtar'));
} else {
    echo 'ATLANDI anahtar tanımlı olduğu için "anahtar yok" denemesi yapılmadı (gerçek servise gidilirdi)' . PHP_EOL;
}

echo PHP_EOL . ($basarisiz === 0 ? 'Tüm testler geçti.' : $basarisiz . ' test başarısız.') . PHP_EOL;
exit($basarisiz === 0 ? 0 : 1);
