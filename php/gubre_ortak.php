<?php
// Toprak tahliline göre gübre reçetesi.
// Miktarlar: Güçdemir, İ. 2006. Türkiye Gübre ve Gübreleme Rehberi (Toprak Gübre ve Su Kaynakları Merkez Araştırma
// Enstitüsü, yayın no 213). Çizelgeler php/gubre_tablosu.json dosyasındadır.
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';

const GUBRE_KAYNAK_ADI = 'Tarım ve Orman Bakanlığı, Gübre Tavsiyeleri (Güçdemir 2006)';
const GUBRE_KAYNAK_URL = 'https://www.tarimorman.gov.tr/TAGEM/Belgeler/yayin/TOPRAKSU%20G%C3%9CBRE%20TAVS%C4%B0YE%20%20Verileri.pdf';
const GUZLUK_URUNLER = ['Buğday', 'Arpa', 'Yulaf', 'Çavdar', 'Kanola'];

const BOLGE_ILLERI = [
    'Trakya' => ['Edirne', 'Kırklareli', 'Tekirdağ'],
    'Marmara' => ['İstanbul', 'Kocaeli', 'Sakarya', 'Yalova', 'Bursa', 'Balıkesir', 'Çanakkale', 'Bilecik'],
    'Ege' => ['İzmir', 'Aydın', 'Denizli', 'Muğla', 'Manisa', 'Uşak', 'Kütahya', 'Afyonkarahisar'],
    'Göller' => ['Isparta', 'Burdur'],
    'Akdeniz' => ['Antalya', 'Mersin', 'Adana', 'Hatay', 'Osmaniye', 'Kahramanmaraş'],
    'Orta Anadolu' => ['Ankara', 'Konya', 'Eskişehir', 'Kayseri', 'Sivas', 'Yozgat', 'Kırıkkale', 'Kırşehir', 'Nevşehir', 'Niğde', 'Aksaray', 'Karaman', 'Çankırı'],
    'Karadeniz' => ['Bolu', 'Düzce', 'Zonguldak', 'Bartın', 'Karabük', 'Kastamonu', 'Sinop', 'Samsun', 'Ordu', 'Giresun', 'Trabzon', 'Rize', 'Artvin', 'Gümüşhane', 'Bayburt', 'Tokat', 'Amasya', 'Çorum'],
    'Doğu Anadolu' => ['Erzurum', 'Erzincan', 'Kars', 'Ardahan', 'Iğdır', 'Ağrı', 'Van', 'Muş', 'Bitlis', 'Bingöl', 'Tunceli', 'Elazığ', 'Malatya', 'Hakkari'],
    'Güneydoğu Anadolu' => ['Gaziantep', 'Kilis', 'Şanlıurfa', 'Diyarbakır', 'Mardin', 'Batman', 'Siirt', 'Şırnak', 'Adıyaman'],
];

function il_bolgesi(string $il): ?string
{
    foreach (BOLGE_ILLERI as $bolge => $iller) {
        if (in_array($il, $iller, true)) return $bolge;
    }
    return null;
}

function gubre_tablosu(): array
{
    static $t = null;
    return $t ??= json_decode((string) file_get_contents(__DIR__ . '/gubre_tablosu.json'), true);
}

// Çizelgeden saf madde miktarı (kg/dönüm). Ürün o bölge tablosunda yoksa null.
// $tur: 'N' (organik madde %), 'P' (P2O5 kg/da), 'K' (K2O kg/da)
function gubre_miktari(string $tur, string $bolge, string $urun, bool $sulu, float $tahlil): ?int
{
    $satir = gubre_tablosu()[$tur][$bolge][$urun] ?? null;
    if ($satir === null) return null;
    $degerler = $satir[$sulu ? 'Sulu' : 'Kuru'] ?? null;
    if ($degerler === null) return null;
    $sira = match ($tur) {
        'N' => $tahlil <= 1.0 ? 0 : ($tahlil <= 2.0 ? 1 : ($tahlil <= 3.0 ? 2 : 3)),
        'P' => min(9, max(0, (int) ceil($tahlil) - 1)),
        'K' => $tahlil <= 10 ? 0 : ($tahlil <= 20 ? 1 : ($tahlil <= 25 ? 2 : ($tahlil <= 30 ? 3 : 4))),
    };
    return (int) $degerler[$sira];
}

// Saf maddeyi piyasadaki gübreye çevirir (katsayılar aynı rehberden): DAP = P2O5 × 2,2 · Üre = N × 2,2 · Potasyum sülfat = K2O × 2
// DAP %18 azot da içerdiği için o kadar azot üreden düşülür. Döner: kg/dönüm
function gubre_recetesi(int $n, int $p, int $k): array
{
    $dap = $p * 2.2;
    $dapAzot = $dap * 0.18;
    $ekimAzot = max(0, $n / 2 - $dapAzot);              // azotun yarısı ekimde
    $ustAzot = max(0, $n - $dapAzot - $ekimAzot);       // kalanı üst gübre olarak
    return [
        'ekim' => array_filter(['DAP' => round($dap, 1), 'Üre' => round($ekimAzot * 2.2, 1), 'Potasyum sülfat' => round($k * 2.0, 1)]),
        'ust'  => array_filter(['Üre' => round($ustAzot * 2.2, 1)]),
    ];
}

// Üst gübre zamanı: güzlüklerde kardeşlenme (mart başı), diğerlerinde ekimden yaklaşık 40 gün sonra
function ust_gubre_tarihi(string $urun, string $ekim_tarihi): string
{
    $t = new DateTime($ekim_tarihi);
    if (in_array($urun, GUZLUK_URUNLER, true) && (int) $t->format('n') >= 9) return ((int) $t->format('Y') + 1) . '-03-01';
    return $t->modify('+40 days')->format('Y-m-d');
}

function tahlil_tablosu(): void
{
    db()->exec('CREATE TABLE IF NOT EXISTS TAHLIL (
        parsel_id INTEGER PRIMARY KEY REFERENCES PARSEL(parsel_id) ON DELETE CASCADE,
        organik REAL NOT NULL, fosfor REAL NOT NULL, potasyum REAL NOT NULL, ph REAL,
        urun TEXT NOT NULL, sulu INTEGER NOT NULL, ekim_tarihi TEXT NOT NULL, tarih TEXT NOT NULL)');
}
