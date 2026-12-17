<?php
// CSRF jetonu ve giriş deneme sınırı
declare(strict_types=1);

// Her POST isteğinde formdaki jeton oturumdakiyle aynı olmalı; yoksa istek başka bir siteden gelmiş olabilir.
// Sayfa çıktısındaki her POST formuna gizli jeton alanı kendiliğinden eklenir.
function csrf_koru(): void
{
    if (PHP_SAPI === 'cli') return;                       // komut satırı betikleri
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $gelen = $_POST['csrf'] ?? '';
        if (!is_string($gelen) || !hash_equals($_SESSION['csrf'], $gelen)) {
            http_response_code(403);
            exit('<meta charset="utf-8"><p>Form süresi dolmuş ya da gönderilen dosya çok büyük. Geri dönüp sayfayı yenileyin ve tekrar deneyin.</p>');
        }
    }
    $jeton = $_SESSION['csrf'];                            // çıkışta oturum silinse de jeton elde kalır
    ob_start(function (string $sayfa) use ($jeton): string {
        $alan = '<input type="hidden" name="csrf" value="' . $jeton . '">';
        return (string) preg_replace('/<form\b[^>]*method="post"[^>]*>/i', '$0' . $alan, $sayfa);
    });
}

const DENEME_SINIRI = 5;          // bu kadar yanlış parolada
const DENEME_SURESI = 900;        // 15 dakika beklenir

function deneme_tablosu(): void
{
    db()->exec('CREATE TABLE IF NOT EXISTS DENEME (anahtar TEXT PRIMARY KEY, sayi INTEGER NOT NULL, son INTEGER NOT NULL)');
}

// Aynı e-posta + aynı bilgisayar adresi için sayılır
function deneme_anahtari(string $eposta): string
{
    return hash('sha256', $eposta . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
}

function giris_kilitli(string $eposta): bool
{
    deneme_tablosu();
    $st = db()->prepare('SELECT 1 FROM DENEME WHERE anahtar = ? AND sayi >= ? AND son > ?');
    $st->execute([deneme_anahtari($eposta), DENEME_SINIRI, time() - DENEME_SURESI]);
    return (bool) $st->fetchColumn();
}

function giris_hatasi_say(string $eposta): void
{
    // süresi geçmiş kayıtlar silinir, sonra sayaç artırılır
    db()->prepare('DELETE FROM DENEME WHERE son <= ?')->execute([time() - DENEME_SURESI]);
    db()->prepare('INSERT INTO DENEME (anahtar, sayi, son) VALUES (?, 1, ?)
                   ON CONFLICT(anahtar) DO UPDATE SET sayi = sayi + 1, son = excluded.son')->execute([deneme_anahtari($eposta), time()]);
}

function giris_hatalarini_sil(string $eposta): void
{
    db()->prepare('DELETE FROM DENEME WHERE anahtar = ?')->execute([deneme_anahtari($eposta)]);
}
