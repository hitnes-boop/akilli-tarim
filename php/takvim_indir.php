<?php
// Yapılmamış işleri telefon takvimine aktarılan .ics dosyası olarak verir; her işte alarm vardır
declare(strict_types=1);
require_once __DIR__ . '/gorev_ortak.php';

$k = rol_gerekli('Çiftçi');
gorev_tablosu();
$st = db()->prepare('SELECT g.*, p.ad AS parsel FROM GOREV g JOIN PARSEL p ON p.parsel_id = g.parsel_id
    WHERE p.kullanici_id = ? AND g.yapildi = 0 ORDER BY g.tarih');
$st->execute([$k['id']]);

// iCalendar metninde \ ; , ve satır sonu kaçışlanır
$kacis = fn(string $s): string => str_replace(["\\", ';', ',', "\r", "\n"], ["\\\\", '\;', '\,', '', '\n'], $s);
$satirlar = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Akilli Tarim//TR', 'CALSCALE:GREGORIAN'];
foreach ($st->fetchAll() as $g) {
    $gun = str_replace('-', '', $g['tarih']);
    $baslik = $kacis($g['tur'] . ' · ' . $g['parsel']);
    array_push($satirlar, 'BEGIN:VEVENT', 'UID:gorev-' . $g['gorev_id'] . '@akilli-tarim', 'DTSTAMP:' . gmdate('Ymd\THis\Z'),
        'DTSTART:' . $gun . 'T080000', 'DTEND:' . $gun . 'T090000', 'SUMMARY:' . $baslik, 'DESCRIPTION:' . $kacis((string) $g['aciklama']),
        'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:' . $baslik, 'TRIGGER:-PT0M', 'END:VALARM',
        'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:Yarın: ' . $baslik, 'TRIGGER:-P1D', 'END:VALARM', 'END:VEVENT');
}
$satirlar[] = 'END:VCALENDAR';

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="tarla-alarmlari.ics"');
echo implode("\r\n", $satirlar) . "\r\n";
