<?php
// Yapay zekâ (Google Gemini API) ile parsel için ürün verim tahmini. Fiyat ve kâr/zarar üretmez.
declare(strict_types=1);
require_once __DIR__ . '/oneri.php';

const GEMINI_MODEL = 'gemini-3.5-flash-lite';
const GEMINI_YEDEK = 'gemini-3.1-flash-lite';   // ilk model yoğunsa bu denenir

// API anahtarı: ortam değişkeni GEMINI_API_KEY ya da php/yz_anahtar.php (depoya girmez, bkz. yz_anahtar.ornek.php)
function yz_anahtar(): ?string
{
    $k = getenv('GEMINI_API_KEY') ?: '';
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

// Yapay zekâya gönderilecek parsel bilgisi: konum, iklim, toprak ve ürün listesi (isim ve e-posta gönderilmez)
function yz_baglam(array $parsel, array $iklim, bool $sulu, array $urunler): array
{
    $pid = (int) $parsel['parsel_id'];
    $olcum = toprak_gecmisi($pid)[0] ?? null;
    $merkez = parsel_merkezi((string) $parsel['sinir_geojson']);
    $sg = soilgrids_onbellek($pid);
    $bunye = $sg ? toprak_bunye($sg['kil'] !== null ? (float) $sg['kil'] : null, $sg['kum'] !== null ? (float) $sg['kum'] : null, $sg['silt'] !== null ? (float) $sg['silt'] : null) : null;

    return [
        'konum' => trim(($parsel['il'] ?? '') . ' / ' . ($parsel['ilce'] ?? ''), ' /'),
        'enlem_boylam' => $merkez ? [round($merkez[0], 3), round($merkez[1], 3)] : null,
        'alan_donum' => (float) $parsel['alan_da'],
        'sulama' => $sulu ? 'sulama yapılabiliyor' : 'susuz, yalnızca yağışa dayalı',
        'son_5_yil_yillik_yagis_mm' => round((float) $iklim['yagis']),
        'aylik_ortalama_sicaklik_C_Oca_Ara' => array_map(fn($x) => round((float) $x, 1), $iklim['sicaklik']),
        'aylik_yagis_mm_Oca_Ara' => array_map(fn($x) => round((float) $x), $iklim['aylik_yagis']),
        'toprak_bunye_ve_organik_karbon' => $bunye ? ['bunye' => $bunye, 'organik_karbon_g_kg' => $sg['soc']] : 'bilinmiyor',
        'toprak' => $olcum ? array_filter(['ph' => $olcum['ph'], 'nem_yuzde' => $olcum['nem'], 'tuz' => $olcum['tuz'], 'fosfor' => $olcum['fosfor']], fn($x) => $x !== null) : 'ölçüm yok',
        'urunler' => $urunler,
    ];
}

// Yapay zekâya söylenen istek metni
function yz_istek_metni(array $baglam): string
{
    return "Aşağıdaki Türkiye'deki tarla için her ürünün dönüm başına verimini (kg/dönüm) bu konum, iklim ve sulama durumunda gerçekçi olarak tahmin et. "
         . "Fiyat, gelir, kâr veya zarar yazma. Ürün o bölgede yetişmiyorsa veya ekonomik değilse verim_min ve verim_max 0 olsun ve notta nedenini yaz. "
         . "Yalnızca şu biçimde geçerli JSON döndür, başka metin yazma: "
         . '{"urunler":[{"ad":"<ürün adı aynen>","verim_min":<sayı>,"verim_max":<sayı>,"guven":"düşük|orta|yüksek","not":"<en çok 15 kelime>"}]}' . "\n\n"
         . json_encode($baglam, JSON_UNESCAPED_UNICODE);
}

// Gemini'ye isteği gönderir (model başına en çok 30 sn bekler). Döner: servisin yanıtı (dizi) ya da ulaşılamazsa null
function yz_servisi_cagir(string $anahtar, string $istek, ?array $resim = null, ?string $sistem_metni = null): ?array
{
    $sistem = $sistem_metni ?? 'Sen Türkiye tarımını bilen bir ziraat mühendisisin. Kısa, temkinli ve gerçekçi tahmin yaparsın; emin olmadığında güveni düşük işaretlersin.';
    $parcalar = [['text' => $istek]];
    if ($resim) $parcalar[] = ['inline_data' => ['mime_type' => $resim['mime'], 'data' => $resim['veri']]];
    $govde = json_encode(['systemInstruction' => ['parts' => [['text' => $sistem]]],
        'contents' => [['role' => 'user', 'parts' => $parcalar]],
        'generationConfig' => ['maxOutputTokens' => 6000, 'responseMimeType' => 'application/json']], JSON_UNESCAPED_UNICODE);
    $j = [];
    foreach ([GEMINI_MODEL, GEMINI_YEDEK] as $model) {
        // GEMINI_ADRES ortam değişkeni yalnızca testlerde (sahte sunucu) kullanılır; normalde Google'ın adresi
        $adres = getenv('GEMINI_ADRES') ?: 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent';
        $ham = @file_get_contents($adres, false, stream_context_create(['http' => [
            'method' => 'POST', 'timeout' => 30, 'ignore_errors' => true, 'content' => $govde,
            'header' => "content-type: application/json\r\nx-goog-api-key: $anahtar\r\n"]]));
        if ($ham === false) return null;
        $j = json_decode($ham, true);
        $j = is_array($j) ? $j : [];
        if (!in_array($j['error']['code'] ?? 0, [429, 500, 503], true)) break;   // yoğunluk değilse yedeğe geçme
    }
    return $j;
}

// Yapay zekâ metnindeki JSON'u okur ve her ürünü doğrular: ürün listede mi, sayılar geçerli mi, güven düşük/orta/yüksek mi.
// Döner: [ürün adı => ['min', 'max', 'guven', 'not']]
function yz_yaniti_ayikla(string $metin, array $urunler): array
{
    $bas = strpos($metin, '{');
    $son = strrpos($metin, '}');
    $d = $bas !== false && $son !== false ? json_decode(substr($metin, $bas, $son - $bas + 1), true) : null;
    $sonuc = [];
    foreach (($d['urunler'] ?? []) as $u) {
        $ad = (string) ($u['ad'] ?? '');
        if (!in_array($ad, $urunler, true) || !is_numeric($u['verim_min'] ?? null) || !is_numeric($u['verim_max'] ?? null)) continue;
        $en_az = max(0.0, (float) $u['verim_min']);
        $en_cok = max($en_az, (float) $u['verim_max']);
        $guven = in_array($u['guven'] ?? '', ['düşük', 'orta', 'yüksek'], true) ? $u['guven'] : 'düşük';
        $sonuc[$ad] = ['min' => $en_az, 'max' => $en_cok, 'guven' => $guven, 'not' => mb_substr((string) ($u['not'] ?? ''), 0, 160)];
    }
    return $sonuc;
}

// Döner: ['ok' => bool, 'hata' => ?string]
function yz_tahmin_uret(array $parsel, bool $sulu): array
{
    $anahtar = yz_anahtar();
    if (!$anahtar) return ['ok' => false, 'hata' => 'Yapay zekâ anahtarı tanımlı değil (php/yz_anahtar.php).'];
    $iklim = iklim_al($parsel);
    if (!$iklim) return ['ok' => false, 'hata' => 'Konumun iklim verisi alınamadı.'];

    $urunler = db()->query('SELECT ad FROM URUN ORDER BY ad')->fetchAll(PDO::FETCH_COLUMN);
    $yanit = yz_servisi_cagir($anahtar, yz_istek_metni(yz_baglam($parsel, $iklim, $sulu, $urunler)));
    if ($yanit === null) return ['ok' => false, 'hata' => 'Yapay zekâ servisine ulaşılamadı.'];

    $metin = $yanit['candidates'][0]['content']['parts'][0]['text'] ?? null;
    if (!$metin) return ['ok' => false, 'hata' => 'Yapay zekâ yanıt vermedi' . (isset($yanit['error']['message']) ? ': ' . $yanit['error']['message'] : '.')];

    $sonuc = yz_yaniti_ayikla($metin, $urunler);
    if (count($sonuc) < 3) return ['ok' => false, 'hata' => 'Yapay zekâ yanıtı okunamadı, tekrar deneyin.'];

    db()->prepare('INSERT OR REPLACE INTO ONBELLEK (kaynak_id, parsel_id, anahtar, ham_json, cekilme_zamani) VALUES (?, ?, ?, ?, ?)')
        ->execute([hava_kaynak_id(), (int) $parsel['parsel_id'], yz_anahtar_adi($sulu), json_encode($sonuc, JSON_UNESCAPED_UNICODE), date('Y-m-d H:i:s')]);
    return ['ok' => true, 'hata' => null];
}
