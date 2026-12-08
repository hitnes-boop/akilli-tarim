<?php
// SoilGrids'ten tahmini toprak pH'ı (POST: parsel_id).
// Laboratuvar ölçümü varsa tahmin kaydedilmez; öneri puanında ölçümün önüne geçmesin.
declare(strict_types=1);
require_once __DIR__ . '/hava.php';     // parsel_merkezi()

$k = rol_gerekli('Çiftçi');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: panel.php'); exit; }

$pid = filter_var($_POST['parsel_id'] ?? null, FILTER_VALIDATE_INT);
$st = db()->prepare('SELECT * FROM PARSEL WHERE parsel_id = :p AND kullanici_id = :k');
$st->execute([':p' => is_int($pid) ? $pid : 0, ':k' => $k['id']]);
$parsel = $st->fetch();
if (!$parsel) { header('Location: panel.php'); exit; }

$kid = (int) db()->query("SELECT kaynak_id FROM KAYNAK WHERE tur = 'Toprak' ORDER BY kaynak_id LIMIT 1")->fetchColumn();
$don = function (string $sonuc, ?float $ph = null) use ($pid): never {
    header('Location: detay-toprak.php?id=' . $pid . '&servis=' . $sonuc . ($ph !== null ? '&ph=' . $ph : ''));
    exit;
};

$m = parsel_merkezi((string) $parsel['sinir_geojson']);
$ham = false;
if ($m) {
    $url = 'https://rest.isric.org/soilgrids/v2.0/properties/query?lat=' . round($m[0], 4) . '&lon=' . round($m[1], 4)
         . '&property=phh2o&depth=0-5cm&depth=5-15cm&depth=15-30cm&value=mean';
    $ham = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 12]]));
}
$katmanlar = $ham !== false ? (json_decode($ham, true)['properties']['layers'][0] ?? null) : null;
if (!$katmanlar) {
    db()->prepare("UPDATE KAYNAK SET durum = 'Erişilemiyor' WHERE kaynak_id = ?")->execute([$kid]);
    $don('hata');
}

// 0–30 cm kalınlık ağırlıklı ortalama; SoilGrids pH değerini 10 ile çarpılmış verir
$toplam = 0.0;
$kalinlik = 0;
foreach ($katmanlar['depths'] as $d) {
    if (($d['values']['mean'] ?? null) === null) continue;
    $c = $d['range']['bottom_depth'] - $d['range']['top_depth'];
    $toplam += $d['values']['mean'] * $c;
    $kalinlik += $c;
}
if ($kalinlik === 0) $don('bos');           // ör. yerleşim alanı: tahmin yok
$ph = round($toplam / $kalinlik / ($katmanlar['unit_measure']['d_factor'] ?? 10), 1);

db()->prepare("UPDATE KAYNAK SET durum = 'Çalışıyor', son_basari = ? WHERE kaynak_id = ?")->execute([date('Y-m-d'), $kid]);

$st = db()->prepare("SELECT COUNT(*) FROM TOPRAK_OLCUM WHERE parsel_id = ? AND yontem = 'Laboratuvar'");
$st->execute([$pid]);
if ((int) $st->fetchColumn() > 0) $don('lab', $ph);

db()->prepare('DELETE FROM TOPRAK_OLCUM WHERE parsel_id = ? AND kaynak_id = ? AND olcum_tarihi = ?')->execute([$pid, $kid, date('Y-m-d')]);
db()->prepare("INSERT INTO TOPRAK_OLCUM (parsel_id, kaynak_id, yontem, ph, olcum_tarihi) VALUES (?, ?, 'Tahmini', ?, ?)")
    ->execute([$pid, $kid, $ph, date('Y-m-d')]);
$don('tamam', $ph);
