# Akıllı Tarım: geliştirme raporu (8 Aralık 2026)

## 1. Canlı uydu verisi (NDVI), Python
- `python/ndvi_cek.py`: Earth Search kataloğundan son 120 günün Sentinel-2 L2A görüntülerini bulur, parselin
  kırmızı ve yakın kızılötesi bantlarını okur, bulutlu pikselleri (SCL) atar, ortalama NDVI hesaplar,
  en çok 4 tarihi `NDVI_OLCUM` tablosuna yazar.
- `php/ndvi_guncelle.php`: Uydu ve Hava sayfasındaki "Uydu verisini güncelle" düğmesi bu betiği çalıştırır.
- Gerekli: `pip install -r python/requirements.txt`
- Denendi: Çumra senaryo parseli için 4 tarih geldi (son: 16.11.2026, NDVI 0,12).

## 2. Toprak servisi (SoilGrids), PHP
- `php/toprak_servisi.php`: parsel merkezinin 0–30 cm tahmini pH değerini çeker.
- Laboratuvar ölçümü varsa tahmin kaydedilmez, yalnızca gösterilir.
- Denendi: Çumra 7,4 (kaydedilmedi, laboratuvar var), Kuzey tarla 7,6 (tahmin olarak kaydedildi).
- SoilGrids yalnızca pH için kullanılır; nem, tuz ve fosfor tahmini yoktur.

## 3. Harita kütüphanesi projede
- Leaflet 1.9.4: `php/vendor/leaflet/` (cdnjs'den). Sayfalar artık dış adresten kütüphane yüklemez.
- İnternet kapalıyken parsel çizme ve sınır gösterme çalışır; arka plandaki harita karoları boş kalır.

## 4. Grafikler Chart.js ile
- Chart.js 4.4.1: `php/vendor/chartjs/` (cdnjs'den).
- NDVI zaman serisi, 10 yıllık verim ve gider dağılımı Chart.js ile çizilir. Kâr senaryo çubukları HTML ile kaldı.

## Test
43 uçtan uca testin 43'ü geçti (proje kopyasında). İnternet kapalı benzetiminde JavaScript hatası yok.

## İnternet gerektirenler
Harita karoları, "Uydu verisini güncelle", "Havayı güncelle", "Tahmini pH getir". İnternet yoksa kayıtlı veri gösterilir.

## Dikkat
- Uydu güncellemesi 1 dakika kadar sürebilir; PHP'nin yerel sunucusu bu sırada başka istek işlemez.
- Demo bilgisayarında Python ve rasterio kurulu olmalıdır.
- `demo_baslat.bat` veritabanını sıfırlar; canlı çekilen veriler de silinir.

## Sonradan eklenenler

- Yönetici rolü ve paneli (admin@ornek.com, parola 1234); kaynak durumu ve CSV içe aktarma yalnızca yöneticide.
- Parsel konumuna göre 16 ürün için uygunluk, verim, fiyat ve tahmini gelir; susuz/sulu seçeneği.
- Ekim rehberi ve sulama planı; çiftçinin kendi verim ve fiyat tahmini.
- Dikkat: ekim rehberindeki zaman, derinlik, sıklık, tohum ve münavebe bilgileri doğrulanmamış genel bilgidir. "tahmini" işaretli fiyat ve verimlerin kaynağı yoktur; "piyasa haberi" işaretliler resmî değildir.
- Var olan bir veritabanını güncellemek için sırasıyla: yonetici_ekle.py, urun_ekle.py, tahmin_ekle.py, fiyat_ekle.py.
