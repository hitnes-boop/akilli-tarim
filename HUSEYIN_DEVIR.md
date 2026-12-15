# Akıllı Tarım: Hüseyin için devir notu (1 Aralık 2026)

İşe başlamadan önce bu notu okuyun. **Sergi 15 Aralık; kod 12 Aralık'ta donacak.**

## Proje
PHP 8 + SQLite (PDO) web uygulaması. Roller: Çiftçi, Danışman. Backend `php/`, veritabanı
`veritabani/akilli_tarim_v1.db` (şema: `veritabani/schema_v1.sql`), ortak stil `prototip/assets/stil.css`.

## Kurulum (Windows)
```bash
git clone https://github.com/hitnes-boop/akilli-tarim.git
cd akilli-tarim
git checkout m3-ekim-maliyet   # bu dal main'e birleştirildiyse main yeterli
php -c php/php.ini -S localhost:8082 -t .
```
Tarayıcı: http://localhost:8082/php/index.php · Demo hesaplar README'de.

## Durum
- Çalışıyor ve tarayıcıda denendi: giriş, kayıt, panel, parsel çizme/silme, toprak ölçümü, ürün puanı,
  NDVI kartı, parsel sınırı haritası, ekim, gider, hasat, kâr, senaryolar, kâr grafiği.
- Örnek (sabit) içerikte: `raporlar.php`, `kaynaklar.php`, `danisman.php`, `detay-uydu.php` içindeki Hava ve Veri durumu kartları.
- NDVI ve hava canlı servisten gelmiyor; örnek kayıt.

## Hüseyin'in işleri (M2 ve M4), sırayla
| Tarih | İş |
|---|---|
| 30.11–02.12 | `kaynaklar.php`: KAYNAK tablosundan durum ve tohum kartları (TOHUM_CESIDI); "Veri durumu" kartı. Ana Sayfa uyarıları (don, münavebe)* |
| 03–05.12 | Paylaşım (PAYLASIM) ve danışman notu (DANISMAN_NOTU); `danisman.php` yalnızca paylaşılan parselleri göstermeli |
| 07–09.12 | Grafikler: 10 yıllık verim (VERIM) ve gider dağılımı (EKIM_GIDER); NDVI grafiği hazır. v0.5: 09.12 |
| 10–11.12 | Demo veritabanını tek komutla sıfırlayan betik, README |
| 11–12.12 | Başka bilgisayarda kurulum testi, uçtan uca test (Enes ile) |

\* Uyarılar formda M1'de (Enes); yük dengesi için önerildi, Enes ile teyit edin. Uyarılar `panel.php` değiştirmeyi gerektirir,
bunu ayrı bir `uyarilar.php` fonksiyonu olarak yazın, Enes tek satırla panele bağlasın.

Zaman yetmezse en son paylaşım/danışman notu, sonra CSV içe aktarma bırakılır. Yarım özelliği menüden gizleyin.

## Dosya sahipliği (çakışma olmasın)
- **Hüseyin:** `olcum.php`, `detay-uydu.php`, `detay-toprak.php`, `toprak_ekle.php`, `kaynaklar.php`, `danisman.php` ve yeni dosyalar.
- **Enes (dokunmayın):** `panel.php`, `parsel*`, `ekim*`, `maliyet.php`, `gider_kaydet.php`, `hasat_ekle.php`, `senaryo.php`, `raporlar.php`.
- **Ortak (değişiklik gerekiyorsa yazıp haber verin):** `yerlesim.php`, `db.php`, `config.php`, `oturum.php`, `stil.css`, şema.

## Kod kuralları
- Sayfa başında `rol_gerekli()` / `giris_gerekli()`; parsel için `parsel_sec()`; ortak menü `yan_menu()`, üst çubuk `ust_bar()` (`yerlesim.php`).
- Sorgular PDO hazırlıklı ifade; çıktı `h()` ile kaçışlanır.
- Her sorguda sahiplik: Çiftçi yalnızca kendi parseli; Danışman yalnızca PAYLASIM ile paylaşılan parsel.
- Yazma işlemleri POST ile ayrı dosyada; doğrulama sunucuda; sonra yönlendirme (`?hata=` / `?tamam=1`).
- Veritabanı şemasını değiştirmeyin. Kaynaksız veri eklemeyin, uydurma fiyat/verim girmeyin (ör. Ayçiçeği fiyatı kayıtlı değil).
- Testten önce `.db` dosyasını yedekleyin, testten sonra geri koyun.

## Çalışma düzeni (Git)
- Her iş için ayrı dal açın (örn. `m4-kaynaklar`), `main`'den değil güncel koddan başlayın:
  `git checkout main && git pull && git checkout -b m4-kaynaklar`
- Bitince `git push -u origin m4-kaynaklar` ve Pull Request açın; Enes inceleyip birleştirir.
- Test sonrası değişen `veritabani/akilli_tarim_v1.db` dosyasını commit etmeyin
  (`git restore veritabani/akilli_tarim_v1.db`).
- Testler: `php -c php/php.ini testler/toprak_testi.php` ve `testler/parsel_testi.php`
- Tüm sayfalarda `stil.css` ardından `tam-ekran.css` bağlanır.
