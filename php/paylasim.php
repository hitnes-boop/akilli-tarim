<?php
// Danışman paylaşımı ve notları (M4): PAYLASIM, DANISMAN_NOTU
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/oturum.php';

const NOT_AZAMI = 1000;
const PAYLASIM_MESAJ = [
    'tamam'  => ['ok', 'Parsel danışmanla paylaşıldı.'],
    'kaldirildi' => ['ok', 'Paylaşım kaldırıldı.'],
    'yok'    => ['e', 'Bu e-postayla kayıtlı bir danışman bulunamadı.'],
    'zaten'  => ['w', 'Parsel bu danışmanla zaten paylaşılmış.'],
];

// Danışmana paylaşılan parseller
function paylasilan_parseller(PDO $pdo, int $danisman_id): array
{
    $st = $pdo->prepare(
        'SELECT y.paylasim_id, y.paylasim_tarihi, p.parsel_id, p.ad, p.il, p.ilce, p.alan_da, p.sinir_geojson,
                k.ad AS sahibi
           FROM PAYLASIM y
           JOIN PARSEL p ON p.parsel_id = y.parsel_id
           JOIN KULLANICI k ON k.kullanici_id = p.kullanici_id
          WHERE y.danisman_id = ? ORDER BY y.paylasim_tarihi DESC, y.paylasim_id DESC'
    );
    $st->execute([$danisman_id]);
    return $st->fetchAll();
}

function parsel_notlari(PDO $pdo, int $parsel_id, ?int $danisman_id = null): array
{
    $st = $pdo->prepare(
        'SELECT n.metin, n.tarih, k.ad AS danisman
           FROM DANISMAN_NOTU n
           JOIN PAYLASIM y ON y.paylasim_id = n.paylasim_id
           JOIN KULLANICI k ON k.kullanici_id = y.danisman_id
          WHERE y.parsel_id = :p AND (:d IS NULL OR y.danisman_id = :d)
          ORDER BY n.tarih DESC, n.not_id DESC'
    );
    $st->bindValue(':p', $parsel_id, PDO::PARAM_INT);
    $st->bindValue(':d', $danisman_id, $danisman_id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $st->execute();
    return $st->fetchAll();
}

function not_listesi(array $notlar, bool $adli): void
{
    if (!$notlar) {
        echo '<div class="sm">Henüz not yok.</div>';
        return;
    }
    foreach ($notlar as $n) {
        // Tarih veritabanında UTC (datetime('now'))
        $t = date_create($n['tarih'], new DateTimeZone('UTC'))->setTimezone(new DateTimeZone('Europe/Istanbul'));
        echo '<div style="margin:4px 0;padding:5px 8px;background:#fff;border:1px solid var(--cizgi);border-radius:6px">'
           . '<span class="sm">' . h($t->format('d.m.Y H:i') . ($adli ? ' · ' . $n['danisman'] : '')) . '</span><br>'
           . nl2br(h($n['metin'])) . '</div>';
    }
}

// Çiftçinin rapor sayfasındaki paylaşım kartı; $parsel sahiplik denetiminden geçmiş olmalı
function paylasim_karti(array $parsel): void
{
    $pid = (int) $parsel['parsel_id'];
    $st = db()->prepare(
        'SELECT y.paylasim_id, k.ad, k.email FROM PAYLASIM y JOIN KULLANICI k ON k.kullanici_id = y.danisman_id
          WHERE y.parsel_id = ? ORDER BY k.ad'
    );
    $st->execute([$pid]);
    $paylasilan = $st->fetchAll();

    echo '<div class="card" id="paylas"><h2>Parsel raporunu paylaş</h2>'
       . '<form class="f" method="post" action="paylas.php"><input type="hidden" name="parsel_id" value="' . $pid . '">'
       . '<div><label for="d_eposta">Danışman e-postası</label><input class="in" type="email" id="d_eposta" name="eposta" required style="width:100%"></div>'
       . '<button class="btn" type="submit" style="cursor:pointer">Paylaş</button>';
    if ($m = PAYLASIM_MESAJ[$_GET['paylasim'] ?? ''] ?? null) {
        echo '<div class="note ' . $m[0] . '" role="status">' . h($m[1]) . '</div>';
    }
    echo '<div class="sm">Paylaşılan: ' . count($paylasilan) . ' danışman. Danışman yalnızca okur ve not ekler.';
    foreach ($paylasilan as $d) {
        echo '<br>' . h($d['ad']) . ' (' . h($d['email']) . ')';
    }
    echo '</div></form>';
    foreach ($paylasilan as $d) {
        echo '<form method="post" action="paylas.php" style="margin-top:6px"><input type="hidden" name="parsel_id" value="' . $pid . '">'
           . '<input type="hidden" name="paylasim_id" value="' . (int) $d['paylasim_id'] . '">'
           . '<button class="btn s g" name="islem" value="kaldir" style="cursor:pointer">' . h($d['ad']) . ' paylaşımını kaldır</button></form>';
    }
    echo '<h2 style="margin-top:10px">Danışman notları</h2>';
    not_listesi(parsel_notlari(db(), $pid), true);
    echo '</div>';
}
