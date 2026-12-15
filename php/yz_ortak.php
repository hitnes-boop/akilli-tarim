<?php
// Yapay zekâ (Gemini ya da Claude API) ile parsel için ürün verim tahmini. Fiyat ve kâr/zarar üretmez.
declare(strict_types=1);
require_once __DIR__ . '/oneri.php';

const YZ_MODEL = 'claude-sonnet-5-5';       // anahtar sk-ant- ile başlıyorsa Claude kullanılır
const GEMINI_MODEL = 'gemini-3.5-flash-lite'; // diğer anahtarlar Google Gemini sayılır

// API anahtarı: ortam değişkeni ANTHROPIC_API_KEY / GEMINI_API_KEY ya da php/yz_anahtar.php (depoya girmez, bkz. yz_anahtar.ornek.php)
function yz_anahtar(): ?string
{
    $k = getenv('ANTHROPIC_API_KEY') ?: (getenv('GEMINI_API_KEY') ?: '');
    if ($k === '' && is_file(__DIR__ . '/yz_anahtar.php')) $k = (string) (include __DIR__ . '/yz_anahtar.php');
    return trim($k) !== '' ? trim($k) : null;
}

function yz_anahtar_adi(bool $sulu): string { return 'yz-tahmin-' . ($sulu ? '1' : '0'); }

// Önbellekteki tahmin: ['zaman' => ..., 'urunler' => [ad => [...]]] ya da null
function yz_onbellek(int $pid, bool $sulu): ?array
{
    $st = db()->prepare('SELECT ham_json, cekilme_zamani FROM ONBELLEK WHERE kaynak_id = ? AND parsel_id = ? AND anahtar = ?');
    $st->execute([hava_kaynak_id(), $pid, yz_anahtar_adi($sulu)]);
    $r = $st->fetch();
    if (!$r) return null;
    $j = json_decode((string) $r['ham_json'], true);
    return is_array($j) ? ['zaman' => $r['cekilme_zamani'], 'urunler' => $j] : null;
}

// Döner: ['ok' => bool, 'hata' => ?string]
function yz_tahmin_uret(array $parsel, bool $sulu): array
{
    $anahtar = yz_anahtar();
    if (!$anahtar) return ['ok' => false, 'hata' => 'Yapay zekâ anahtarı tanımlı değil (php/yz_anahtar.php).'];
    $iklim = iklim_al($parsel);
    if (!$iklim) return ['ok' => false, 'hata' => 'Konumun iklim verisi alınamadı.'];
    $pid = (int) $parsel['parsel_id'];
    $olcum = toprak_gecmisi($pid)[0] ?? null;
    $m = parsel_merkezi((string) $parsel['sinir_geojson']);
    $sg = soilgrids_onbellek($pid);
    $bun = $sg ? toprak_bunye($sg['kil'] !== null ? (float) $sg['kil'] : null, $sg['kum'] !== null ? (float) $sg['kum'] : null, $sg['silt'] !== null ? (float) $sg['silt'] : null) : null;
    $urunler = db()->query('SELECT ad FROM URUN ORDER BY ad')->fetchAll(PDO::FETCH_COLUMN);

    $baglam = [
        'konum' => trim(($parsel['il'] ?? '') . ' / ' . ($parsel['ilce'] ?? ''), ' /'),
        'enlem_boylam' => $m ? [round($m[0], 3), round($m[1], 3)] : null,
        'alan_donum' => (float) $parsel['alan_da'],
        'sulama' => $sulu ? 'sulama yapılabiliyor' : 'susuz, yalnızca yağışa dayalı',
        'son_5_yil_yillik_yagis_mm' => round((float) $iklim['yagis']),
        'aylik_ortalama_sicaklik_C_Oca_Ara' => array_map(fn($x) => round((float) $x, 1), $iklim['sicaklik']),
        'aylik_yagis_mm_Oca_Ara' => array_map(fn($x) => round((float) $x), $iklim['aylik_yagis']),
        'toprak_bunye_ve_organik_karbon' => $bun ? ['bunye' => $bun, 'organik_karbon_g_kg' => $sg['soc']] : 'bilinmiyor',
        'toprak' => $olcum ? array_filter(['ph' => $olcum['ph'], 'nem_yuzde' => $olcum['nem'], 'tuz' => $olcum['tuz'], 'fosfor' => $olcum['fosfor']], fn($x) => $x !== null) : 'ölçüm yok',
        'urunler' => $urunler,
    ];
    $istek = "Aşağıdaki Türkiye'deki tarla için her ürünün dönüm başına verimini (kg/dönüm) bu konum, iklim ve sulama durumunda gerçekçi olarak tahmin et. "
           . "Fiyat, gelir, kâr veya zarar yazma. Ürün o bölgede yetişmiyorsa veya ekonomik değilse verim_min ve verim_max 0 olsun ve notta nedenini yaz. "
           . "Yalnızca şu biçimde geçerli JSON döndür, başka metin yazma: "
           . '{"urunler":[{"ad":"<ürün adı aynen>","verim_min":<sayı>,"verim_max":<sayı>,"guven":"düşük|orta|yüksek","not":"<en çok 15 kelime>"}]}' . "\n\n"
           . json_encode($baglam, JSON_UNESCAPED_UNICODE);

    $sistem = 'Sen Türkiye tarımını bilen bir ziraat mühendisisin. Kısa, temkinli ve gerçekçi tahmin yaparsın; emin olmadığında güveni düşük işaretlersin.';
    $gemini = !str_starts_with($anahtar, 'sk-ant-');   // Gemini ya da Claude
    if ($gemini) {
        $adres = 'https://generativelanguage.googleapis.com/v1beta/models/' . GEMINI_MODEL . ':generateContent';
        $baslik = "content-type: application/json\r\nx-goog-api-key: $anahtar\r\n";
        $govde = json_encode(['systemInstruction' => ['parts' => [['text' => $sistem]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $istek]]]],
            'generationConfig' => ['maxOutputTokens' => 6000, 'responseMimeType' => 'application/json']], JSON_UNESCAPED_UNICODE);
    } else {
        $adres = 'https://api.anthropic.com/v1/messages';
        $baslik = "content-type: application/json\r\nx-api-key: $anahtar\r\nanthropic-version: 2023-06-01\r\n";
        $govde = json_encode(['model' => YZ_MODEL, 'max_tokens' => 3000, 'system' => $sistem,
            'messages' => [['role' => 'user', 'content' => $istek]]], JSON_UNESCAPED_UNICODE);
    }
    $ham = @file_get_contents($adres, false, stream_context_create(['http' => [
        'method' => 'POST', 'timeout' => 40, 'ignore_errors' => true, 'content' => $govde, 'header' => $baslik]]));
    if ($ham === false) return ['ok' => false, 'hata' => 'Yapay zekâ servisine ulaşılamadı.'];
    $j = json_decode($ham, true);
    $metin = $gemini ? ($j['candidates'][0]['content']['parts'][0]['text'] ?? null) : ($j['content'][0]['text'] ?? null);
    if (!$metin) return ['ok' => false, 'hata' => 'Yapay zekâ yanıt vermedi' . (isset($j['error']['message']) ? ': ' . $j['error']['message'] : '.')];
    $a = strpos($metin, '{'); $b = strrpos($metin, '}');
    $d = $a !== false && $b !== false ? json_decode(substr($metin, $a, $b - $a + 1), true) : null;
    $sonuc = [];
    foreach (($d['urunler'] ?? []) as $u) {
        $ad = (string) ($u['ad'] ?? '');
        if (!in_array($ad, $urunler, true) || !is_numeric($u['verim_min'] ?? null) || !is_numeric($u['verim_max'] ?? null)) continue;
        $lo = max(0.0, (float) $u['verim_min']); $hi = max($lo, (float) $u['verim_max']);
        $g = in_array($u['guven'] ?? '', ['düşük', 'orta', 'yüksek'], true) ? $u['guven'] : 'düşük';
        $sonuc[$ad] = ['min' => $lo, 'max' => $hi, 'guven' => $g, 'not' => mb_substr((string) ($u['not'] ?? ''), 0, 160)];
    }
    if (count($sonuc) < 3) return ['ok' => false, 'hata' => 'Yapay zekâ yanıtı okunamadı, tekrar deneyin.'];
    db()->prepare('INSERT OR REPLACE INTO ONBELLEK (kaynak_id, parsel_id, anahtar, ham_json, cekilme_zamani) VALUES (?, ?, ?, ?, ?)')
        ->execute([hava_kaynak_id(), $pid, yz_anahtar_adi($sulu), json_encode($sonuc, JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s')]);
    return ['ok' => true, 'hata' => null];
}
