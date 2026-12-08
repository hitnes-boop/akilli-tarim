<?php
// Çiftçinin kendi verim ve fiyat beklentisi (POST: ekim_id, verim, fiyat). Boş bırakılan kayıtlı veriden gelir.
declare(strict_types=1);
require_once __DIR__ . '/ekim_ortak.php';

$k = rol_gerekli('Çiftçi');
$e = $_SERVER['REQUEST_METHOD'] === 'POST' ? sahip_ekim($k, (int) ($_POST['ekim_id'] ?? 0)) : null;
if (!$e) { header('Location: panel.php'); exit; }

$git = 'maliyet.php?id=' . (int) $e['parsel_id'] . '&ekim=' . (int) $e['ekim_id'];
$deger = [];
foreach (['verim', 'fiyat'] as $a) {
    $s = str_replace(',', '.', trim((string) ($_POST[$a] ?? '')));
    if ($s !== '' && (!is_numeric($s) || (float) $s <= 0 || (float) $s > 10000000)) {
        header('Location: ' . $git . '&tahmin=hata');
        exit;
    }
    $deger[$a] = $s === '' ? null : (float) $s;
}
db()->prepare('INSERT OR REPLACE INTO EKIM_TAHMIN (ekim_id, verim_kg_da, fiyat_tl_ton) VALUES (?, ?, ?)')
    ->execute([$e['ekim_id'], $deger['verim'], $deger['fiyat']]);
header('Location: ' . $git . '&tahmin=tamam');
