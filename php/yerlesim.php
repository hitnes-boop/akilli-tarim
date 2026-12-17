<?php
// Ortak sayfa parçaları: yan menü, üst çubuk, parsel seçimi
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/oturum.php';

const LOGO_SVG = '<svg width="20" height="20" viewBox="0 0 28 28"><rect width="28" height="28" rx="7" fill="#E3A93B"/><path d="M8 20C8 12 14 8 21 8c0 7-4 13-12 13M8 21l7-7" fill="none" stroke="#12281E" stroke-width="2.4" stroke-linecap="round"/></svg>';

const ALT_SAYFALAR = [
    'detay-uydu'   => 'Uydu ve hava',
    'detay-toprak' => 'Toprak ve Ürün Önerisi',
    'gubre'        => 'Gübre reçetesi',
    'ekim'         => 'Ekim ve hasat',
    'maliyet'      => 'Maliyet ve kâr',
    'raporlar'     => 'Raporlar',
    'gorevler'     => 'İş takvimi',
    'gunluk'       => 'Tarla günlüğü',
    'hastalik'     => 'Hastalık tanıma',
];

// Menü simgeleri (24×24 çizgi)
const IKONLAR = [
    'ev' => 'M3 11l9-8 9 8M5 10v10h14V10', 'arti' => 'M12 5v14M5 12h14', 'tarla' => 'M3 7l6-3 6 3 6-3v13l-6 3-6-3-6 3zM9 4v13M15 7v13',
    'filiz' => 'M12 21V11M12 11C12 7 9 5 5 5c0 4 3 6 7 6M12 14c0-4 3-6 7-6 0 4-3 6-7 6', 'veri' => 'M4 19V5M4 19h16M8 16v-5M12 16V8M16 16v-8',
    'kisi' => 'M12 12a4 4 0 100-8 4 4 0 000 8zM4 21c0-4 4-6 8-6s8 2 8 6', 'liste' => 'M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01',
];

function ikon(string $ad): string
{
    return '<svg class="ik" viewBox="0 0 24 24" aria-hidden="true"><path d="' . IKONLAR[$ad] . '"/></svg>';
}

function sayi(?float $v, int $ondalik = 1): string
{
    return $v === null ? '—' : number_format($v, $ondalik, ',', '.');
}

function parsel_listesi(array $k): array
{
    $st = db()->prepare(
        'SELECT parsel_id, ad, alan_da FROM PARSEL WHERE kullanici_id = :k ORDER BY ad'
    );
    $st->execute([':k' => $k['id']]);
    return $st->fetchAll();
}

// ?id= ile seçili parsel; yoksa ilk parsel. Başkasının parseli → panele döner.
function parsel_sec(array $k): array
{
    $liste = parsel_listesi($k);
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    foreach ($liste as $p) {
        if ($id === false || $id === null ? $p === $liste[0] : (int) $p['parsel_id'] === $id) {
            $st = db()->prepare('SELECT il, ilce, sinir_geojson FROM PARSEL WHERE parsel_id = :p AND kullanici_id = :k');
            $st->execute([':p' => $p['parsel_id'], ':k' => $k['id']]);
            return $p + $st->fetch();
        }
    }
    header('Location: panel.php');
    exit;
}

function kaynak_ozeti(): array
{
    return db()->query(
        "SELECT COUNT(*) AS toplam, COALESCE(SUM(durum = 'Çalışıyor'), 0) AS calisan FROM KAYNAK"
    )->fetch();
}

function yan_menu(array $k, string $aktif, ?array $parsel = null): void
{
    $on = fn(bool $b): string => $b ? 'on' : '';
    echo '<nav class="side"><div class="logo">' . LOGO_SVG . h(UYGULAMA_ADI) . '</div>';
    echo '<div class="sec">GENEL</div>';

    if ($k['rol'] === 'Yönetici') {
        echo '<a href="yonetim.php" class="' . $on($aktif === 'yonetim') . '"><b>' . ikon('liste') . 'Yönetim Paneli</b><small>Kullanıcılar ve parseller</small></a>';
    } elseif ($k['rol'] === 'Danışman') {
        echo '<a href="danisman.php" class="' . $on($aktif === 'danisman') . '"><b>' . ikon('liste') . 'Paylaşılan Parseller</b></a>';
    } else {
        echo '<a href="panel.php" class="' . $on($aktif === 'panel') . '"><b>' . ikon('ev') . 'Ana Sayfa</b><small>Bugün yapılacaklar</small></a>';
        echo '<a href="parsel-ciz.php" class="' . $on($aktif === 'parsel-ciz') . '"><b>' . ikon('arti') . 'Yeni Tarla Ekle</b><small>Haritada çiz</small></a>';
        echo '<a href="stok.php" class="' . $on($aktif === 'stok') . '"><b>' . ikon('liste') . 'Depom</b></a>';
        echo '<a href="bildirim.php" class="' . $on($aktif === 'bildirim') . '"><b>' . ikon('veri') . 'Telefon bildirimi</b></a>';
        

        $liste = parsel_listesi($k);
        echo '<div class="sec">TARLALARIM (' . count($liste) . ')</div>';
        foreach ($liste as $p) {
            $secili = $parsel !== null && (int) $p['parsel_id'] === (int) $parsel['parsel_id'];
            $id = (int) $p['parsel_id'];
            echo '<a href="detay-uydu.php?id=' . $id . '" class="' . $on($secili) . '"><b>' . ikon('tarla') . h($p['ad']) . '</b>'
               . '<small>' . sayi((float) $p['alan_da']) . ' dönüm</small></a>';
            if ($secili) {
                echo '<div class="alt">';
                foreach (ALT_SAYFALAR as $anahtar => $etiket) {
                    echo '<a href="' . $anahtar . '.php?id=' . $id . '" class="' . $on($aktif === $anahtar) . '">' . h($etiket) . '</a>';
                }
                echo '</div>';
            }
        }
    }

    echo '<div class="sec">BİLGİ</div>';
    echo '<a href="tohumlar.php" class="' . $on($aktif === 'tohumlar') . '"><b>' . ikon('filiz') . 'Ata Tohumları</b></a>';
    echo '<a href="hesap.php" class="' . $on($aktif === 'hesap') . '"><b>' . ikon('kisi') . 'Hesabım</b></a>';
    if ($k['rol'] === 'Yönetici') {
        $kaynak = kaynak_ozeti();
        echo '<a href="kaynaklar.php" class="' . $on($aktif === 'kaynaklar') . '"><b>' . ikon('veri') . 'Veriler Nereden Geliyor?</b>'
           . '<small>' . (int) $kaynak['calisan'] . ' / ' . (int) $kaynak['toplam'] . ' kaynak çalışıyor</small></a>';
    }
    echo '<div class="rol">Rol: ' . h($k['rol']) . '</div></nav>';
}

// $baslik güvenilir HTML değil, düz metindir; burada kaçışlanır
function ust_bar(array $k, string $baslik): void
{
    $kelimeler = preg_split('/\s+/u', trim($k['ad']));
    $ilk = '';
    foreach (array_slice($kelimeler, 0, 2) as $w) {
        $ilk .= mb_strtoupper(mb_substr($w, 0, 1));
    }
    echo '<div class="top"><h1>' . h($baslik) . '</h1>'
       . '<button type="button" class="kolay" data-kolay="oku" title="Sayfayı sesli oku">🔊 Sesli oku</button>'
       . '<button type="button" class="kolay" data-kolay="buyut" title="Yazıları büyüt ya da küçült">A+ Büyük yazı</button><script src="kolay.js"></script>'
       . '<span style="font-size:11.5px">' . h($k['ad']) . '</span><span class="av">' . h($ilk) . '</span>'
       . '<form method="post" action="cikis.php" style="display:inline"><button class="cik" type="submit">Çıkış</button></form></div>';
}

// Parsel sınırını gösteren harita kartı (detay sayfaları)
function parsel_harita(array $parsel): void
{
    $geo = json_decode((string) ($parsel['sinir_geojson'] ?? ''), true);
    $konum = trim(($parsel['il'] ?? '') . ' / ' . ($parsel['ilce'] ?? ''), ' /');
    echo '<link rel="stylesheet" href="vendor/leaflet/leaflet.css">';
    echo '<div class="card"><h2>Parsel sınırı</h2>';
    echo '<div class="sm" style="margin-bottom:6px">' . h($parsel['ad']) . ' · ' . sayi((float) $parsel['alan_da']) . ' dönüm'
       . ($konum !== '' ? ' · ' . h($konum) : '') . '</div>';
    if (!is_array($geo)) {
        echo '<div class="note w">Bu parselin sınırı okunamadı.</div></div>';
        return;
    }
    echo '<div id="parselHarita" style="height:240px;border-radius:10px;border:1px solid var(--girdi);z-index:0"></div></div>';
    $json = json_encode($geo, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
    echo <<<HTML
<script src="vendor/leaflet/leaflet.js"></script>
<script>
(function () {
  var harita = L.map('parselHarita', {scrollWheelZoom: false});
  var osm = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '© OpenStreetMap'});
  var uydu = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {maxZoom: 19, maxNativeZoom: 17, attribution: 'Esri World Imagery'}).addTo(harita);
  L.control.layers({'Harita': osm, 'Uydu': uydu}).addTo(harita);
  var kat = L.geoJSON($json, {style: {color: '#2F6B45', fillColor: '#E3A93B', fillOpacity: 0.35, weight: 3}}).addTo(harita);
  harita.fitBounds(kat.getBounds(), {padding: [20, 20]});
})();
</script>
HTML;
}

// Chart.js grafiği (vendor/chartjs); kütüphane sayfada bir kez yüklenir
function grafik_ciz(string $id, array $ayar, int $yukseklik = 220): void
{
    static $yuklendi = false;
    if (!$yuklendi) {
        echo '<script src="vendor/chartjs/chart.umd.js"></script>';
        $yuklendi = true;
    }
    $ayar['options'] = ($ayar['options'] ?? []) + ['maintainAspectRatio' => false, 'animation' => false];
    echo '<div style="position:relative;height:' . $yukseklik . 'px"><canvas id="' . h($id) . '"></canvas></div>';
    echo '<script>new Chart(document.getElementById(' . json_encode($id) . '), '
       . json_encode($ayar, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . ');</script>';
}
