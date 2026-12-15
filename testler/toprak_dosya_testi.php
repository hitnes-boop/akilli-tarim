<?php
// Toprak raporu dosyası okuma testi (veritabanı gerektirmez).
// Çalıştırma (proje kök klasöründen): php testler/toprak_dosya_testi.php
declare(strict_types=1);
require_once __DIR__ . '/../php/toprak_rapor.php';

$basarisiz = 0;
function sonuc(string $ad, bool $tamam): void
{
    global $basarisiz;
    if (!$tamam) $basarisiz++;
    echo ($tamam ? 'OK   ' : 'HATA ') . $ad . PHP_EOL;
}
$oku = fn(string $govde) => toprak_raporu_oku("Parametre;Değer;Birim\nAnaliz tarihi;01.11.2026;\n" . $govde);

$r = toprak_raporu_oku((string) file_get_contents(__DIR__ . '/../php/toprak_ornek.csv'));
sonuc('örnek dosya hatasız okunur', !$r['hatalar']);
sonuc('örnek dosyanın değerleri', $r['olcum'] === ['olcum_tarihi' => '2026-11-05', 'ph' => 7.6, 'nem' => null, 'tuz' => 'Düşük', 'fosfor' => 'Orta']);

foreach ([['0,15', 'Düşük'], ['0,16', 'Orta'], ['0,35', 'Orta'], ['0,36', 'Yüksek']] as [$v, $beklenen]) {
    sonuc("toplam tuz % $v → $beklenen", $oku("Toplam tuz;$v;%")['olcum']['tuz'] === $beklenen);
}
foreach ([['1,9', 'Düşük'], ['3', 'Orta'], ['5', 'Yüksek']] as [$v, $beklenen]) {
    sonuc("EC $v dS/m → $beklenen", $oku("EC;$v;dS/m")['olcum']['tuz'] === $beklenen);
}
foreach ([['5,9', 'Düşük'], ['6', 'Orta'], ['9', 'Orta'], ['9,1', 'Yüksek']] as [$v, $beklenen]) {
    sonuc("P2O5 $v kg/da → $beklenen", $oku("Fosfor (P2O5);$v;kg/da")['olcum']['fosfor'] === $beklenen);
}
sonuc('suyla doygunluk nem sayılmaz', $oku("pH;7;\nSuyla doygunluk;55;%")['olcum']['nem'] === null);
sonuc('ppm fosfor reddedilir', (bool) $oku("Fosfor;10;ppm")['hatalar']);
sonuc('pH 15 reddedilir', (bool) $oku("pH;15;")['hatalar']);
sonuc('aynı parametre iki kez reddedilir', (bool) $oku("pH;7;\npH;8;")['hatalar']);
sonuc('yanlış başlık reddedilir', (bool) toprak_raporu_oku("a;b\n1;2")['hatalar']);
sonuc('ileri tarih reddedilir', (bool) toprak_raporu_oku("Parametre;Değer\nTarih;01.01.2099\npH;7")['hatalar']);
sonuc('tarihsiz dosya reddedilir', (bool) toprak_raporu_oku("Parametre;Değer\npH;7")['hatalar']);
$w = iconv('UTF-8', 'Windows-1254', "Parametre;Değer;Birim\r\nAnaliz tarihi;01.11.2026;\r\nFosfor (P2O5);2;kg/da\r\n");
sonuc('Windows-1254 dosyası okunur', toprak_raporu_oku($w)['olcum']['fosfor'] === 'Düşük');

echo PHP_EOL . ($basarisiz === 0 ? 'Tüm testler geçti.' : $basarisiz . ' test başarısız.') . PHP_EOL;
exit($basarisiz === 0 ? 0 : 1);
