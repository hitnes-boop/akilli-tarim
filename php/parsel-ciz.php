<?php
// parsel-ciz: prototip/parsel-ciz.html dosyasından dönüştürüldü (harita ve koordinat girişi)
declare(strict_types=1);
require_once __DIR__ . '/yerlesim.php';

$k = rol_gerekli('Çiftçi');

const PARSEL_HATALARI = [
    'ad'    => 'Parsel adı boş olamaz (en çok 80 karakter).',
    'alan'  => 'Çizilen alan çok küçük ya da geçersiz.',
    'sinir' => 'Sınır geçerli bir GeoJSON Polygon olmalı.',
    'var'   => 'Bu adda bir parseliniz zaten var.',
];

// İl → ilçeler (kaynak: turkiyeapi.dev, 13.12.2026'da indirildi)
$iller = json_decode((string) file_get_contents(__DIR__ . '/il_ilce.json'), true) ?: [];
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="simge.svg">
<title>Akıllı Tarım · Yeni Tarla</title>
<link rel="stylesheet" href="../prototip/assets/stil.css">
<link rel="stylesheet" href="tam-ekran.css">
<link rel="stylesheet" href="vendor/leaflet/leaflet.css">
</head>
<body class="">
<div class="app">
<?php yan_menu($k, 'parsel-ciz'); ?>
<div class="main"><?php ust_bar($k, 'Yeni Tarla Ekle'); ?>
<div class="body"><div class="row" style="grid-template-columns:1.9fr 1fr;align-items:stretch">
<div id="harita" style="height:430px;border-radius:10px;border:1px solid var(--girdi);z-index:0"></div>
<div class="card"><h2>Parsel bilgisi</h2>
<form class="f" method="post" action="parsel_ekle.php">
<div><label for="ad">Parsel adı</label><input class="in" id="ad" name="ad" required maxlength="80" style="width:100%"></div>
<div><label for="il">İl</label><select class="in" id="il" name="il" style="width:100%"><option value="">İl seçin</option></select></div>
<div><label for="ilce">İlçe</label><select class="in" id="ilce" name="ilce" style="width:100%" disabled><option value="">Önce il seçin</option></select>
<div class="note w" id="konumHata" role="alert" style="display:none;margin-top:6px"></div></div>
<div><div class="sm">Alan (kesin değer kayıtta sunucuda hesaplanır)</div>
<b id="alan" style="font:bold 20px Georgia">—</b><div class="sm" id="koseSayisi">0 köşe</div></div>
<div><label for="koordinat">Koordinatla çiz (her satıra bir köşe: enlem, boylam)</label>
<textarea class="in" id="koordinat" rows="5" style="width:100%" placeholder="37.57000, 32.85000&#10;37.57000, 32.85370&#10;37.57300, 32.85370&#10;37.57300, 32.85000"></textarea>
<div class="sm">Köşeleri tarlanın çevresini dolaşır sırayla yazın. Haritaya tıklayarak da çizebilirsiniz.</div>
<button class="btn g" type="button" id="ciz" style="margin-top:6px;cursor:pointer">Haritada çiz</button>

<div class="note e" id="koordinatHata" role="alert" style="display:none;margin-top:6px"></div></div>
<div><label>Köşe listesi</label><div class="sm" id="koseListe">Haritada köşelere tıklayın (en az 3).</div></div>
<input type="hidden" id="sinir" name="sinir_geojson">
<div style="display:flex;gap:6px"><button class="btn g" type="button" id="geri" style="flex:1;cursor:pointer">Son köşeyi geri al</button>
<button class="btn g" type="button" id="temizle" style="flex:1;cursor:pointer">Temizle</button></div>
<button class="btn" type="submit" id="kaydet" style="text-align:center;cursor:pointer" disabled>Parseli kaydet</button>
<?php if (isset($_GET['hata'])): ?><div class="note e" role="alert"><?= h(PARSEL_HATALARI[$_GET['hata']] ?? 'Parsel kaydedilemedi.') ?></div><?php endif; ?>
</form></div></div></div></div></div>
<script src="vendor/leaflet/leaflet.js"></script>
<script>
(function () {
  var harita = L.map('harita').setView([37.57, 32.85], 14);   // Çumra
  var osm = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '© OpenStreetMap'});
  var uydu = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {maxZoom: 19, maxNativeZoom: 17, attribution: 'Esri World Imagery'}).addTo(harita);
  L.control.layers({'Harita': osm, 'Uydu': uydu}).addTo(harita);

  var noktalar = [], isaretler = [], cokgen = null;

  var iller = <?= json_encode($iller, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var ilSecim = document.getElementById('il'), ilceSecim = document.getElementById('ilce');
  var konumlar = {}, konumSira = 0;   // aynı yer ikinci kez sorulmaz; geç gelen eski yanıt yok sayılır

  function sirala(adlar) { return adlar.slice().sort(function (a, b) { return a.localeCompare(b, 'tr'); }); }
  function secenekler(secim, ilkMetin, adlar) {
    secim.innerHTML = '';
    secim.add(new Option(ilkMetin, ''));
    sirala(adlar).forEach(function (ad) { secim.add(new Option(ad, ad)); });
  }

  // Seçilen il ya da ilçeye kayar (konum: OpenStreetMap Nominatim)
  function konumaGit(il, ilce) {
    var sira = ++konumSira, hata = document.getElementById('konumHata');
    hata.style.display = 'none';
    if (!il) return;
    var sorgu = (ilce && ilce !== 'Merkez' ? ilce + ', ' : '') + il;
    function git(k) { if (sira === konumSira) harita.fitBounds([[+k[0], +k[2]], [+k[1], +k[3]]], {maxZoom: 13}); }
    if (konumlar[sorgu]) return git(konumlar[sorgu]);
    fetch('https://nominatim.openstreetmap.org/search?format=jsonv2&limit=1&countrycodes=tr&accept-language=tr&q=' + encodeURIComponent(sorgu))
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
      .then(function (sonuc) {
        if (!sonuc.length) throw new Error('yok');
        konumlar[sorgu] = sonuc[0].boundingbox;   // [güney, kuzey, batı, doğu]
        git(konumlar[sorgu]);
      })
      .catch(function () {
        if (sira !== konumSira) return;
        hata.textContent = 'Konum bulunamadı; haritayı elle kaydırabilirsiniz.';
        hata.style.display = '';
      });
  }

  secenekler(ilSecim, 'İl seçin', Object.keys(iller));
  ilSecim.addEventListener('change', function () {
    var il = ilSecim.value;
    secenekler(ilceSecim, il ? 'İlçe seçin' : 'Önce il seçin', il ? iller[il] : []);
    ilceSecim.disabled = !il;
    konumaGit(il, '');
  });
  ilceSecim.addEventListener('change', function () { konumaGit(ilSecim.value, ilceSecim.value); });

  // Alan: yerel düzlemsel yaklaşım (php/parsel_ekle.php ile aynı formül), dönüm = 1000 m²
  function alanDonum(p) {
    if (p.length < 3) return 0;
    var R = 6371008.8, lat0 = p.reduce(function (t, q) { return t + q[0]; }, 0) / p.length * Math.PI / 180;
    var xy = p.map(function (q) { return [q[1] * Math.PI / 180 * R * Math.cos(lat0), q[0] * Math.PI / 180 * R]; });
    var t = 0;
    for (var i = 0; i < xy.length; i++) { var j = (i + 1) % xy.length; t += xy[i][0] * xy[j][1] - xy[j][0] * xy[i][1]; }
    return Math.abs(t) / 2 / 1000;
  }

  function guncelle() {
    if (cokgen) { harita.removeLayer(cokgen); cokgen = null; }
    if (noktalar.length >= 3) cokgen = L.polygon(noktalar, {color: '#2F6B45', fillColor: '#E3A93B', fillOpacity: 0.35}).addTo(harita);
    var d = alanDonum(noktalar);
    document.getElementById('alan').textContent = noktalar.length >= 3 ? d.toLocaleString('tr-TR', {maximumFractionDigits: 1}) + ' dönüm' : '—';
    document.getElementById('koseSayisi').textContent = noktalar.length + ' köşe';
    document.getElementById('koseListe').innerHTML = noktalar.length ? noktalar.map(function (q, i) {
      return (i + 1) + ') ' + q[0].toFixed(5) + ' N ' + q[1].toFixed(5) + ' E';
    }).join('<br>') : 'Haritada köşelere tıklayın (en az 3).';
    var gecerli = noktalar.length >= 3 && d > 0;
    document.getElementById('kaydet').disabled = !gecerli;
    // GeoJSON: [boylam, enlem], halka kapalı olmalı
    var halka = noktalar.map(function (q) { return [+q[1].toFixed(6), +q[0].toFixed(6)]; });
    if (halka.length) halka.push(halka[0]);
    document.getElementById('sinir').value = gecerli ? JSON.stringify({type: 'Polygon', coordinates: [halka]}) : '';
  }

  function koseEkle(q) {
    noktalar.push(q);
    isaretler.push(L.circleMarker(q, {radius: 5, color: '#12281E', fillColor: '#E3A93B', fillOpacity: 1}).addTo(harita));
  }
  function temizle() {
    noktalar = []; isaretler.forEach(function (m) { harita.removeLayer(m); }); isaretler = []; guncelle();
  }

  // "enlem, boylam" satırları. Nokta varsa ondalık ayraç noktadır, yoksa virgül (37,57 32,85)
  function koordinatOku(metin) {
    var sonuc = [];
    var satirlar = metin.split(/[\n;]+/);
    for (var i = 0; i < satirlar.length; i++) {
      var satir = satirlar[i].replace(/^\s*\d+\)/, '').trim();   // köşe listesinden kopyalanan "1)" atılır
      if (!satir) continue;
      var sayilar = satir.match(satir.indexOf('.') >= 0 ? /-?\d+(\.\d+)?/g : /-?\d+(,\d+)?/g) || [];
      var q = sayilar.map(function (v) { return parseFloat(v.replace(',', '.')); });
      if (q.length !== 2 || Math.abs(q[0]) > 90 || Math.abs(q[1]) > 180) {
        return {hata: (i + 1) + '. satır okunamadı. Örnek: 37.57000, 32.85000'};
      }
      sonuc.push(q);
    }
    var ilk = sonuc[0], son = sonuc[sonuc.length - 1];
    if (sonuc.length > 3 && ilk[0] === son[0] && ilk[1] === son[1]) sonuc.pop();   // kapanış noktası
    if (sonuc.length < 3) return {hata: 'En az 3 köşe yazın.'};
    if (sonuc.length > 500) return {hata: 'En çok 500 köşe girilebilir.'};
    if (alanDonum(sonuc) === 0) return {hata: 'Köşeler bir alan oluşturmuyor.'};
    return {noktalar: sonuc};
  }

  document.getElementById('ciz').addEventListener('click', function () {
    var r = koordinatOku(document.getElementById('koordinat').value);
    var hata = document.getElementById('koordinatHata');
    hata.style.display = r.hata ? '' : 'none';
    hata.textContent = r.hata || '';
    if (r.hata) return;
    temizle();
    r.noktalar.forEach(koseEkle);
    guncelle();
    harita.fitBounds(L.latLngBounds(noktalar), {padding: [30, 30]});
  });

  harita.on('click', function (e) {
    koseEkle([e.latlng.lat, e.latlng.lng]);
    guncelle();
  });
  document.getElementById('geri').addEventListener('click', function () {
    if (noktalar.length) { noktalar.pop(); harita.removeLayer(isaretler.pop()); guncelle(); }
  });
  document.getElementById('temizle').addEventListener('click', temizle);
})();
</script>
</body></html>
