BEGIN TRANSACTION;
CREATE TABLE DANISMAN_NOTU (
    not_id       INTEGER PRIMARY KEY,
    paylasim_id  INTEGER NOT NULL REFERENCES PAYLASIM(paylasim_id) ON DELETE CASCADE,
    metin        TEXT NOT NULL CHECK (length(trim(metin)) > 0),
    tarih        TEXT NOT NULL DEFAULT (datetime('now'))
);
INSERT INTO "DANISMAN_NOTU" VALUES(1,1,'Gübre dozu için bölge tarım müdürlüğüne danışın.','2026-11-02 09:30:00');
INSERT INTO "DANISMAN_NOTU" VALUES(2,1,'Fosfor “Orta”; ekimden önce toprak analizi yeniden doğrulansın.','2026-11-02 14:20:00');
CREATE TABLE EKIM (
    ekim_id      INTEGER PRIMARY KEY,
    parsel_id    INTEGER NOT NULL REFERENCES PARSEL(parsel_id) ON DELETE CASCADE,
    urun_id      INTEGER NOT NULL REFERENCES URUN(urun_id),
    sezon_yil    INTEGER NOT NULL CHECK (sezon_yil BETWEEN 2000 AND 2100),
    ekim_tarihi  TEXT,
    durum        TEXT NOT NULL DEFAULT 'Planlandı' CHECK (durum IN ('Planlandı','Ekildi','Hasat edildi','İptal')),
    UNIQUE (parsel_id, urun_id, sezon_yil)
);
INSERT INTO "EKIM" VALUES(1,1,2,2025,'2025-10-25','Hasat edildi');
INSERT INTO "EKIM" VALUES(2,3,1,2025,'2025-10-30','Hasat edildi');
INSERT INTO "EKIM" VALUES(3,1,1,2026,'2026-10-28','Ekildi');
INSERT INTO "EKIM" VALUES(4,2,3,2026,NULL,'Planlandı');
INSERT INTO "EKIM" VALUES(5,3,1,2026,'2026-11-02','Ekildi');
INSERT INTO "EKIM" VALUES(6,4,2,2026,NULL,'Planlandı');
CREATE TABLE EKIM_GIDER (
    ekim_id   INTEGER NOT NULL REFERENCES EKIM(ekim_id) ON DELETE CASCADE,
    kalem_id  INTEGER NOT NULL REFERENCES KALEM(kalem_id),
    tutar     REAL NOT NULL CHECK (tutar >= 0),          -- TL/dönüm
    PRIMARY KEY (ekim_id, kalem_id)
);
INSERT INTO "EKIM_GIDER" VALUES(1,1,380.0);
INSERT INTO "EKIM_GIDER" VALUES(1,2,420.0);
INSERT INTO "EKIM_GIDER" VALUES(1,3,300.0);
INSERT INTO "EKIM_GIDER" VALUES(1,4,350.0);
INSERT INTO "EKIM_GIDER" VALUES(1,5,400.0);
INSERT INTO "EKIM_GIDER" VALUES(1,6,400.0);
INSERT INTO "EKIM_GIDER" VALUES(2,1,420.0);
INSERT INTO "EKIM_GIDER" VALUES(2,2,450.0);
INSERT INTO "EKIM_GIDER" VALUES(2,3,320.0);
INSERT INTO "EKIM_GIDER" VALUES(2,4,360.0);
INSERT INTO "EKIM_GIDER" VALUES(2,5,420.0);
INSERT INTO "EKIM_GIDER" VALUES(2,6,430.0);
INSERT INTO "EKIM_GIDER" VALUES(3,1,500.0);
INSERT INTO "EKIM_GIDER" VALUES(3,2,500.0);
INSERT INTO "EKIM_GIDER" VALUES(3,3,500.0);
INSERT INTO "EKIM_GIDER" VALUES(3,4,500.0);
INSERT INTO "EKIM_GIDER" VALUES(3,5,500.0);
INSERT INTO "EKIM_GIDER" VALUES(3,6,500.0);
INSERT INTO "EKIM_GIDER" VALUES(5,1,450.0);
INSERT INTO "EKIM_GIDER" VALUES(5,2,480.0);
INSERT INTO "EKIM_GIDER" VALUES(5,3,400.0);
INSERT INTO "EKIM_GIDER" VALUES(5,4,420.0);
INSERT INTO "EKIM_GIDER" VALUES(5,5,480.0);
INSERT INTO "EKIM_GIDER" VALUES(5,6,470.0);
INSERT INTO "EKIM_GIDER" VALUES(4,1,650.0);
INSERT INTO "EKIM_GIDER" VALUES(4,2,520.0);
INSERT INTO "EKIM_GIDER" VALUES(4,3,300.0);
INSERT INTO "EKIM_GIDER" VALUES(4,4,400.0);
INSERT INTO "EKIM_GIDER" VALUES(4,5,400.0);
INSERT INTO "EKIM_GIDER" VALUES(4,6,330.0);
CREATE TABLE EKIM_TAHMIN (
    ekim_id INTEGER PRIMARY KEY REFERENCES EKIM(ekim_id) ON DELETE CASCADE,
    verim_kg_da REAL CHECK (verim_kg_da > 0),
    fiyat_tl_ton REAL CHECK (fiyat_tl_ton > 0));
CREATE TABLE FIYAT (
    fiyat_id      INTEGER PRIMARY KEY,
    urun_id       INTEGER NOT NULL REFERENCES URUN(urun_id),
    kaynak_id     INTEGER NOT NULL REFERENCES KAYNAK(kaynak_id),
    fiyat_tl_ton  REAL NOT NULL CHECK (fiyat_tl_ton > 0),
    tarih         TEXT NOT NULL
);
INSERT INTO "FIYAT" VALUES(1,1,1,16500.0,'2026-06-09');
INSERT INTO "FIYAT" VALUES(2,2,1,12750.0,'2026-06-09');
INSERT INTO "FIYAT" VALUES(3,11,13,3720.0,'2026-12-08');
INSERT INTO "FIYAT" VALUES(4,5,15,38000.0,'2026-10-15');
INSERT INTO "FIYAT" VALUES(5,4,16,13620.0,'2026-11-24');
INSERT INTO "FIYAT" VALUES(6,12,17,38750.0,'2026-11-30');
INSERT INTO "FIYAT" VALUES(7,6,18,16610.0,'2026-12-02');
INSERT INTO "FIYAT" VALUES(8,7,19,15556.0,'2026-11-20');
INSERT INTO "FIYAT" VALUES(9,3,20,34000.0,'2026-09-01');
INSERT INTO "FIYAT" VALUES(10,14,21,5200.0,'2026-08-26');
INSERT INTO "FIYAT" VALUES(11,13,22,6200.0,'2026-10-13');
INSERT INTO "FIYAT" VALUES(12,15,22,5000.0,'2026-10-13');
INSERT INTO "FIYAT" VALUES(13,10,23,72000.0,'2026-10-01');
INSERT INTO "FIYAT" VALUES(14,16,24,17000.0,'2026-06-01');
INSERT INTO "FIYAT" VALUES(15,8,25,25000.0,'2026-12-08');
INSERT INTO "FIYAT" VALUES(16,9,25,30000.0,'2026-12-08');
CREATE TABLE HASAT (                                      -- EKIM ile 1:1
    ekim_id             INTEGER PRIMARY KEY REFERENCES EKIM(ekim_id) ON DELETE CASCADE,
    hasat_tarihi        TEXT NOT NULL,
    miktar_kg           REAL NOT NULL CHECK (miktar_kg > 0),
    satis_fiyati_tl_kg  REAL NOT NULL CHECK (satis_fiyati_tl_kg >= 0)
);
INSERT INTO "HASAT" VALUES(1,'2026-06-18',32500.0,11.9);
INSERT INTO "HASAT" VALUES(2,'2026-06-25',21200.0,15.8);
CREATE TABLE KALEM (
    kalem_id INTEGER PRIMARY KEY,
    ad       TEXT NOT NULL UNIQUE
);
INSERT INTO "KALEM" VALUES(1,'Tohum');
INSERT INTO "KALEM" VALUES(2,'Gübre');
INSERT INTO "KALEM" VALUES(3,'İlaç');
INSERT INTO "KALEM" VALUES(4,'Sulama');
INSERT INTO "KALEM" VALUES(5,'İşçilik');
INSERT INTO "KALEM" VALUES(6,'Makine');
CREATE TABLE KAYNAK (
    kaynak_id   INTEGER PRIMARY KEY,
    ad          TEXT NOT NULL UNIQUE,
    url         TEXT NOT NULL,
    tur         TEXT NOT NULL CHECK (tur IN ('Fiyat','Verim','Gereksinim','Uydu','Hava','Toprak','Konum','Tohum')),
    son_basari  TEXT,
    durum       TEXT NOT NULL DEFAULT 'Çalışıyor' CHECK (durum IN ('Çalışıyor','Önbellekte','Erişilemiyor'))
);
INSERT INTO "KAYNAK" VALUES(1,'TMO 2026 Hububat Alım Fiyatları','https://www.tmo.gov.tr/Upload/Document/alim/2023/hubmudalimfyt.pdf','Fiyat','2026-06-09','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(2,'TÜİK MEDAS Bitkisel Üretim','https://biruni.tuik.gov.tr/medas/?kn=92&locale=tr','Verim','2026-11-01','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(3,'FAO BEFS RA Bitki Kataloğu','https://openknowledge.fao.org/server/api/core/bitstreams/ea76cc59-b73f-454b-8765-6aa5882a1a7f/content','Gereksinim','2026-11-01','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(4,'Open-Meteo','https://open-meteo.com/','Hava','2026-11-02','Önbellekte');
INSERT INTO "KAYNAK" VALUES(5,'Earth Search (Sentinel-2)','https://earth-search.aws.element84.com/v1/search','Uydu','2026-11-01','Erişilemiyor');
INSERT INTO "KAYNAK" VALUES(6,'SoilGrids','https://rest.isric.org/soilgrids/v2.0/docs','Toprak','2026-11-01','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(7,'Nominatim (OpenStreetMap)','https://www.openstreetmap.org/copyright','Konum','2026-11-01','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(8,'Karabak vd. 2019, Toprak Su Dergisi','https://dergipark.org.tr/en/download/article-file/873425','Tohum','2026-11-01','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(9,'Özkan ve Deniz 2025, Gaziantep Üniversitesi Sosyal Bilimler Dergisi','https://dergipark.org.tr/en/download/article-file/4491167','Tohum','2026-11-01','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(10,'Yücel, Karakılçık Buğdayı Rehberi, Buğday Derneği','https://iklimdostuciftlikler.bugday.org/kaynaklar/hatay/Hatay%20-%20Karak%C4%B1l%C3%A7%C4%B1k%20Bu%C4%9Fday%C4%B1.pdf','Tohum','2026-11-01','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(11,'FAO ECOCROP ürün istekleri','https://raw.githubusercontent.com/OpenCLIM/ecocrop/main/EcoCrop_DB.csv','Gereksinim','2026-12-08','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(12,'Our World in Data ürün verimleri (FAO)','https://ourworldindata.org/crop-yields','Verim','2026-12-08','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(13,'Türkşeker 2026-2027 pancar fiyatı (basın haberi)','https://www.yeniakit.com.tr/haber/ureticiler-2026-2027-alim-fiyatini-merakla-bekliyordu-seker-pancarinda-fiyat-ton-basina-3720-lira-2027962.html','Fiyat','2026-12-08','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(14,'TEPGE Ayçiçeği Durum-Tahmin Raporu','https://arastirma.tarimorman.gov.tr/tepge/Belgeler/PDF%20Durum-Tahmin%20Raporlar%C4%B1/2025%20Durum-Tahmin%20Raporlar%C4%B1/Ay%C3%A7i%C3%A7e%C4%9Fi%20Durum%20Tahmin%20Raporu%202025-416%20TEPGE.pdf','Verim','2026-12-08','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(15,'Resmî: TMO çeltik fiyatı, Osmancık (basın haberi) [fiyat]','https://tekha.com.tr/tmo-2026-yili-celtik-alim-fiyatlarini-belirledi','Fiyat','2026-12-08','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(16,'Haber/piyasa: dane mısır fiyatı [fiyat]','https://hayvanci.com/fiyatlar/misir','Fiyat','2026-12-08','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(17,'Haber/piyasa: Adana borsası kütlü pamuk [fiyat]','https://haldefiyat.com/analiz/pamuk-sezonu-2026-acilis-fiyati-2025-karsilastirmasi','Fiyat','2026-12-08','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(18,'Haber/piyasa: Polatlı borsası yulaf [fiyat]','https://borsa.tobb.org.tr/english/','Fiyat','2026-12-08','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(19,'Haber/piyasa: TOBB borsa çavdar [fiyat]','https://borsa.tobb.org.tr/english/','Fiyat','2026-12-08','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(20,'Haber/piyasa: ayçiçeği ön alım fiyatı [fiyat]','https://sadecetv.com/2026-aycicegi-fiyatinda-yeni-donem','Fiyat','2026-12-08','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(21,'Haber/piyasa: salçalık domates sözleşme fiyatı [fiyat]','https://ticaretgazetesi.com.tr/2026/08/26/salcalik-domateste-fiyat-krizi/','Fiyat','2026-12-08','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(22,'Haber/piyasa: hal fiyatı alt sınırı (patates, soğan) [fiyat]','https://www.cukurovadefteri.com/haller.html','Fiyat','2026-12-08','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(23,'Haber/piyasa: üretici notu, kuru fasulye [fiyat]','https://www.tarimziraat.com/','Fiyat','2026-12-08','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(24,'Haber/piyasa: yonca balyası ilanı [fiyat]','https://www.tarimziraat.com/fiyat/yonca_balyasi_fiyatlari-a9.html','Fiyat','2026-12-08','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(25,'TAHMİNİ (kaynaksız yaklaşık değer) [fiyat]','','Fiyat','2026-12-08','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(26,'TEPGE Kuru Soğan Ürün Raporu 2025 [verim]','https://arastirma.tarimorman.gov.tr/tepge/','Verim','2026-12-08','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(27,'Haber/piyasa: 2025 gider-gelir yazısı (kütlü pamuk) [verim]','https://www.bismilhaber.com.tr/2025-yili-turkiyede-bitkisel-uretimde-dekar-basina-gider-gelir-analizi-ve-tarim-desteklerinin-etkinligi','Verim','2026-12-08','Çalışıyor');
INSERT INTO "KAYNAK" VALUES(28,'TAHMİNİ (kaynaksız yaklaşık değer) [verim]','','Verim','2026-12-08','Çalışıyor');
CREATE TABLE "KULLANICI" (
    kullanici_id  INTEGER PRIMARY KEY,
    ad            TEXT NOT NULL,
    email         TEXT NOT NULL UNIQUE,
    parola_tuz    TEXT NOT NULL,
    parola_hash   TEXT NOT NULL,
    rol           TEXT NOT NULL CHECK (rol IN ('Çiftçi','Danışman','Yönetici')),
    aktif         INTEGER NOT NULL DEFAULT 1 CHECK (aktif IN (0, 1)),
    kayit_tarihi  TEXT NOT NULL DEFAULT (datetime('now'))
);
INSERT INTO "KULLANICI" VALUES(1,'Mehmet Usta','mehmet@ornek.com','e3710d3c57e0a4e94f1bbc4024b68cf9','61fa96114a053a1cfc4b21bad9fc13c934a12adfb6b0f2480b8703443e252cd6','Çiftçi',1,'2026-11-18 21:07:46');
INSERT INTO "KULLANICI" VALUES(2,'Ali Çiftçi','ali@ornek.com','0f8015185baf908d356cd5cdeff08ffa','74e029bab9a9b720f989726f0cec07f3c4dbd9804da80fcc438f74a19ea7583f','Çiftçi',1,'2026-11-18 21:07:46');
INSERT INTO "KULLANICI" VALUES(3,'Zeynep Danışman','zeynep.danisman@ornek.com','08fc7fe073143796aa7ae32a27f364f4','3e264029f7df9acc3094e32071296915107218cdba35805a56e1c5b840976de8','Danışman',1,'2026-11-18 21:07:46');
INSERT INTO "KULLANICI" VALUES(4,'Sistem Yöneticisi','admin@ornek.com','6cac81979016c00e877494a4f319b412','023105ef8bce5640a1f0656c9d37fd78ab852914be0197fcbbbde9e4c4ca3585','Yönetici',1,'2026-12-08 11:57:01');
CREATE TABLE NDVI_OLCUM (
    ndvi_id         INTEGER PRIMARY KEY,
    parsel_id       INTEGER NOT NULL REFERENCES PARSEL(parsel_id) ON DELETE CASCADE,
    kaynak_id       INTEGER NOT NULL REFERENCES KAYNAK(kaynak_id),
    goruntu_tarihi  TEXT NOT NULL,
    ort_ndvi        REAL NOT NULL CHECK (ort_ndvi BETWEEN -1 AND 1),
    bulut_orani     REAL NOT NULL CHECK (bulut_orani BETWEEN 0 AND 100),
    UNIQUE (parsel_id, goruntu_tarihi)
);
INSERT INTO "NDVI_OLCUM" VALUES(1,1,5,'2026-09-24',0.33,6.0);
INSERT INTO "NDVI_OLCUM" VALUES(2,1,5,'2026-10-04',0.27,12.0);
INSERT INTO "NDVI_OLCUM" VALUES(3,1,5,'2026-10-14',0.22,3.0);
INSERT INTO "NDVI_OLCUM" VALUES(4,1,5,'2026-10-24',0.1852,1.36);
INSERT INTO "NDVI_OLCUM" VALUES(5,2,5,'2026-10-14',0.19,5.0);
INSERT INTO "NDVI_OLCUM" VALUES(6,3,5,'2026-10-24',0.24,2.0);
CREATE TABLE ONBELLEK (                                   -- dış servis yanıtları (hava, uydu, toprak)
    onbellek_id     INTEGER PRIMARY KEY,
    kaynak_id       INTEGER NOT NULL REFERENCES KAYNAK(kaynak_id),
    parsel_id       INTEGER REFERENCES PARSEL(parsel_id) ON DELETE CASCADE,
    anahtar         TEXT NOT NULL,
    ham_json        TEXT NOT NULL,
    cekilme_zamani  TEXT NOT NULL,
    UNIQUE (kaynak_id, parsel_id, anahtar)
);
INSERT INTO "ONBELLEK" VALUES(1,4,1,'tahmin-7gun','{"gunler": [{"tarih": "2026-11-03", "min": 4, "maks": 17, "yagis": 0}, {"tarih": "2026-11-04", "min": 3, "maks": 16, "yagis": 0}, {"tarih": "2026-11-05", "min": 2, "maks": 15, "yagis": 1}, {"tarih": "2026-11-06", "min": 1, "maks": 14, "yagis": 0}, {"tarih": "2026-11-07", "min": -1, "maks": 12, "yagis": 0}, {"tarih": "2026-11-08", "min": 0, "maks": 11, "yagis": 2}, {"tarih": "2026-11-09", "min": 2, "maks": 13, "yagis": 0}]}','2026-11-02 22:10:00');
CREATE TABLE PARSEL (
    parsel_id       INTEGER PRIMARY KEY,
    kullanici_id    INTEGER NOT NULL REFERENCES KULLANICI(kullanici_id) ON DELETE CASCADE,
    ad              TEXT NOT NULL,
    il              TEXT,
    ilce            TEXT,
    alan_da         REAL NOT NULL CHECK (alan_da > 0),
    sinir_geojson   TEXT NOT NULL,
    olusturma_tarihi TEXT NOT NULL DEFAULT (datetime('now')),
    UNIQUE (kullanici_id, ad)
);
INSERT INTO "PARSEL" VALUES(1,1,'Çumra senaryo parseli','Konya','Çumra',109.4,'{"type": "Polygon", "coordinates": [[[32.85, 37.57], [32.8537, 37.57], [32.8537, 37.573], [32.85, 37.573], [32.85, 37.57]]]}','2026-11-18 21:07:46');
INSERT INTO "PARSEL" VALUES(2,1,'Kuzey tarla','Konya','Karatay',120.0,'{"type": "Polygon", "coordinates": [[[32.585, 37.905], [32.589, 37.905], [32.589, 37.9082], [32.585, 37.9082], [32.585, 37.905]]]}','2026-11-18 21:07:46');
INSERT INTO "PARSEL" VALUES(3,2,'Dere kenarı','Konya','Çumra',80.5,'{"type": "Polygon", "coordinates": [[[32.87, 37.585], [32.8733, 37.585], [32.8733, 37.5877], [32.87, 37.5877], [32.87, 37.585]]]}','2026-11-18 21:07:46');
INSERT INTO "PARSEL" VALUES(4,2,'Bağ yanı','Hatay','Antakya',45.0,'{"type": "Polygon", "coordinates": [[[36.16, 36.215], [36.162499999999994, 36.215], [36.162499999999994, 36.217000000000006], [36.16, 36.217000000000006], [36.16, 36.215]]]}','2026-11-18 21:07:46');
CREATE TABLE PAYLASIM (
    paylasim_id      INTEGER PRIMARY KEY,
    parsel_id        INTEGER NOT NULL REFERENCES PARSEL(parsel_id) ON DELETE CASCADE,
    danisman_id      INTEGER NOT NULL REFERENCES KULLANICI(kullanici_id) ON DELETE CASCADE,
    paylasim_tarihi  TEXT NOT NULL DEFAULT (datetime('now')),
    UNIQUE (parsel_id, danisman_id)
);
INSERT INTO "PAYLASIM" VALUES(1,1,3,'2026-11-01 10:00:00');
INSERT INTO "PAYLASIM" VALUES(2,3,3,'2026-11-01 10:05:00');
CREATE TABLE TOHUM_CESIDI (
    tohum_id   INTEGER PRIMARY KEY,
    urun_id    INTEGER NOT NULL REFERENCES URUN(urun_id),
    kaynak_id  INTEGER NOT NULL REFERENCES KAYNAK(kaynak_id),
    ad         TEXT NOT NULL,
    bolge      TEXT,
    aciklama   TEXT
);
INSERT INTO "TOHUM_CESIDI" VALUES(1,1,8,'Siyez buğdayı','Kastamonu / İhsangazi','Yerel bir buğday çeşidi; kaynaktaki 2014 anketinde ortalama verim 228 kg/da. Üretilenin %68''i hayvan beslemede ve %32''si bulgur yapımında kullanılıyor.');
INSERT INTO "TOHUM_CESIDI" VALUES(2,1,9,'Kavılca buğdayı','Bölge bilgisi bu kaynakta doğrulanmadı','Triticum dicoccum; kaynakta siyez ve dinkel ile birlikte ilkel buğday çeşitleri arasında sayılıyor. Yerel buğday çeşitlerinin üretim alanlarının giderek daraldığı belirtiliyor.');
INSERT INTO "TOHUM_CESIDI" VALUES(3,1,10,'Karakılçık buğdayı','Hatay','Yerel buğday çeşidi; adını siyah renkli başaklarından alıyor. İri ve sert taneli. Heterojen yapısı nedeniyle resmî tescilden geçmemiş.');
CREATE TABLE TOPRAK_OLCUM (
    olcum_id      INTEGER PRIMARY KEY,
    parsel_id     INTEGER NOT NULL REFERENCES PARSEL(parsel_id) ON DELETE CASCADE,
    kaynak_id     INTEGER REFERENCES KAYNAK(kaynak_id),
    yontem        TEXT NOT NULL CHECK (yontem IN ('Laboratuvar','Tahmini')),
    ph            REAL CHECK (ph BETWEEN 0 AND 14),
    nem           REAL CHECK (nem BETWEEN 0 AND 100),
    tuz           TEXT CHECK (tuz IN ('Düşük','Orta','Yüksek')),
    fosfor        TEXT CHECK (fosfor IN ('Düşük','Orta','Yüksek')),
    olcum_tarihi  TEXT NOT NULL
);
INSERT INTO "TOPRAK_OLCUM" VALUES(1,1,6,'Tahmini',7.1,20.0,'Düşük',NULL,'2026-10-01');
INSERT INTO "TOPRAK_OLCUM" VALUES(2,1,NULL,'Laboratuvar',6.4,22.0,'Düşük','Orta','2026-10-20');
INSERT INTO "TOPRAK_OLCUM" VALUES(3,2,6,'Tahmini',7.6,17.0,'Orta',NULL,'2026-10-05');
INSERT INTO "TOPRAK_OLCUM" VALUES(4,3,NULL,'Laboratuvar',6.4,25.0,'Düşük','Yüksek','2026-10-08');
CREATE TABLE URUN (
    urun_id     INTEGER PRIMARY KEY,
    ad          TEXT NOT NULL UNIQUE,
    kategori    TEXT NOT NULL CHECK (kategori IN ('Tahıl','Baklagil','Yağlı Tohum','Diğer')),
    ph_min REAL, ph_max REAL, nem_min REAL, nem_max REAL,
    tuz_max     TEXT CHECK (tuz_max IN ('Düşük','Orta','Yüksek')),
    fosfor_min  TEXT CHECK (fosfor_min IN ('Düşük','Orta','Yüksek')),
    kaynak_id   INTEGER NOT NULL REFERENCES KAYNAK(kaynak_id),
    CHECK (ph_min <= ph_max)
);
INSERT INTO "URUN" VALUES(1,'Buğday','Tahıl',6.0,7.0,NULL,NULL,'Düşük',NULL,3);
INSERT INTO "URUN" VALUES(2,'Arpa','Tahıl',6.5,7.5,NULL,NULL,'Düşük',NULL,3);
INSERT INTO "URUN" VALUES(3,'Ayçiçeği','Yağlı Tohum',6.0,7.5,NULL,NULL,'Düşük',NULL,3);
INSERT INTO "URUN" VALUES(4,'Mısır','Tahıl',5.0,7.0,NULL,NULL,NULL,NULL,11);
INSERT INTO "URUN" VALUES(5,'Çeltik','Tahıl',5.5,7.0,NULL,NULL,NULL,NULL,11);
INSERT INTO "URUN" VALUES(6,'Yulaf','Tahıl',5.0,6.0,NULL,NULL,NULL,NULL,11);
INSERT INTO "URUN" VALUES(7,'Çavdar','Tahıl',5.5,6.0,NULL,NULL,NULL,NULL,11);
INSERT INTO "URUN" VALUES(8,'Soya','Yağlı Tohum',5.5,6.5,NULL,NULL,NULL,NULL,11);
INSERT INTO "URUN" VALUES(9,'Kanola','Yağlı Tohum',6.5,7.6,NULL,NULL,NULL,NULL,11);
INSERT INTO "URUN" VALUES(10,'Kuru fasulye','Baklagil',5.5,7.5,NULL,NULL,NULL,NULL,11);
INSERT INTO "URUN" VALUES(11,'Şeker pancarı','Diğer',6.0,7.0,NULL,NULL,NULL,NULL,11);
INSERT INTO "URUN" VALUES(12,'Pamuk','Diğer',6.0,7.5,NULL,NULL,NULL,NULL,11);
INSERT INTO "URUN" VALUES(13,'Patates','Diğer',5.0,6.2,NULL,NULL,NULL,NULL,11);
INSERT INTO "URUN" VALUES(14,'Domates','Diğer',5.5,6.8,NULL,NULL,NULL,NULL,11);
INSERT INTO "URUN" VALUES(15,'Soğan','Diğer',6.0,7.0,NULL,NULL,NULL,NULL,11);
INSERT INTO "URUN" VALUES(16,'Yonca','Diğer',6.5,7.5,NULL,NULL,NULL,NULL,11);
CREATE TABLE URUN_IKLIM (
    urun_id INTEGER PRIMARY KEY REFERENCES URUN(urun_id),
    sic_opt_min REAL NOT NULL, sic_opt_max REAL NOT NULL, sic_min REAL NOT NULL, sic_max REAL NOT NULL,
    yagis_opt_min REAL NOT NULL, yagis_min REAL NOT NULL, gun_min INTEGER NOT NULL,
    kaynak_id INTEGER NOT NULL REFERENCES KAYNAK(kaynak_id));
INSERT INTO "URUN_IKLIM" VALUES(1,15.0,23.0,5.0,27.0,750.0,300.0,90,11);
INSERT INTO "URUN_IKLIM" VALUES(2,15.0,20.0,2.0,40.0,500.0,200.0,90,11);
INSERT INTO "URUN_IKLIM" VALUES(3,17.0,34.0,5.0,45.0,600.0,300.0,70,11);
INSERT INTO "URUN_IKLIM" VALUES(4,18.0,33.0,10.0,47.0,600.0,400.0,65,11);
INSERT INTO "URUN_IKLIM" VALUES(5,20.0,30.0,10.0,36.0,1500.0,1000.0,80,11);
INSERT INTO "URUN_IKLIM" VALUES(6,16.0,20.0,5.0,30.0,600.0,250.0,110,11);
INSERT INTO "URUN_IKLIM" VALUES(7,15.0,20.0,3.0,31.0,600.0,400.0,110,11);
INSERT INTO "URUN_IKLIM" VALUES(8,20.0,33.0,10.0,38.0,600.0,450.0,75,11);
INSERT INTO "URUN_IKLIM" VALUES(9,15.0,25.0,5.0,41.0,500.0,400.0,85,11);
INSERT INTO "URUN_IKLIM" VALUES(10,16.0,25.0,7.0,32.0,500.0,300.0,50,11);
INSERT INTO "URUN_IKLIM" VALUES(11,15.0,25.0,4.0,35.0,600.0,500.0,160,11);
INSERT INTO "URUN_IKLIM" VALUES(12,22.0,36.0,15.0,42.0,750.0,450.0,150,11);
INSERT INTO "URUN_IKLIM" VALUES(13,15.0,25.0,7.0,30.0,500.0,250.0,90,11);
INSERT INTO "URUN_IKLIM" VALUES(14,20.0,27.0,7.0,35.0,600.0,400.0,70,11);
INSERT INTO "URUN_IKLIM" VALUES(15,12.0,25.0,4.0,30.0,350.0,300.0,85,11);
INSERT INTO "URUN_IKLIM" VALUES(16,21.0,27.0,5.0,45.0,600.0,350.0,100,11);
CREATE TABLE VERIM (
    verim_id     INTEGER PRIMARY KEY,
    urun_id      INTEGER NOT NULL REFERENCES URUN(urun_id),
    kaynak_id    INTEGER NOT NULL REFERENCES KAYNAK(kaynak_id),
    il           TEXT NOT NULL,
    yil          INTEGER NOT NULL,
    verim_kg_da  REAL NOT NULL CHECK (verim_kg_da > 0),
    UNIQUE (urun_id, il, yil)
);
INSERT INTO "VERIM" VALUES(1,1,2,'Konya',2016,261.0);
INSERT INTO "VERIM" VALUES(2,1,2,'Konya',2017,284.0);
INSERT INTO "VERIM" VALUES(3,1,2,'Konya',2018,300.0);
INSERT INTO "VERIM" VALUES(4,1,2,'Konya',2019,309.0);
INSERT INTO "VERIM" VALUES(5,1,2,'Konya',2020,307.0);
INSERT INTO "VERIM" VALUES(6,1,2,'Konya',2021,276.0);
INSERT INTO "VERIM" VALUES(7,1,2,'Konya',2022,335.0);
INSERT INTO "VERIM" VALUES(8,1,2,'Konya',2023,386.0);
INSERT INTO "VERIM" VALUES(9,1,2,'Konya',2024,323.0);
INSERT INTO "VERIM" VALUES(10,1,2,'Konya',2025,263.0);
INSERT INTO "VERIM" VALUES(11,2,2,'Konya',2016,270.0);
INSERT INTO "VERIM" VALUES(12,2,2,'Konya',2017,328.0);
INSERT INTO "VERIM" VALUES(13,2,2,'Konya',2018,314.0);
INSERT INTO "VERIM" VALUES(14,2,2,'Konya',2019,330.0);
INSERT INTO "VERIM" VALUES(15,2,2,'Konya',2020,326.0);
INSERT INTO "VERIM" VALUES(16,2,2,'Konya',2021,234.0);
INSERT INTO "VERIM" VALUES(17,2,2,'Konya',2022,317.0);
INSERT INTO "VERIM" VALUES(18,2,2,'Konya',2023,348.0);
INSERT INTO "VERIM" VALUES(19,2,2,'Konya',2024,287.0);
INSERT INTO "VERIM" VALUES(20,2,2,'Konya',2025,214.0);
INSERT INTO "VERIM" VALUES(21,1,12,'Türkiye',2024,300.0);
INSERT INTO "VERIM" VALUES(22,2,12,'Türkiye',2024,254.0);
INSERT INTO "VERIM" VALUES(23,4,12,'Türkiye',2024,1026.0);
INSERT INTO "VERIM" VALUES(24,5,12,'Türkiye',2024,791.0);
INSERT INTO "VERIM" VALUES(25,8,12,'Türkiye',2024,412.0);
INSERT INTO "VERIM" VALUES(26,9,12,'Türkiye',2024,318.0);
INSERT INTO "VERIM" VALUES(27,10,12,'Türkiye',2024,304.0);
INSERT INTO "VERIM" VALUES(28,11,12,'Türkiye',2024,7093.0);
INSERT INTO "VERIM" VALUES(29,13,12,'Türkiye',2024,3525.0);
INSERT INTO "VERIM" VALUES(30,14,12,'Türkiye',2024,8017.0);
INSERT INTO "VERIM" VALUES(31,1,12,'Türkiye',2015,288.0);
INSERT INTO "VERIM" VALUES(32,1,12,'Türkiye',2016,271.0);
INSERT INTO "VERIM" VALUES(33,1,12,'Türkiye',2017,281.0);
INSERT INTO "VERIM" VALUES(34,1,12,'Türkiye',2018,274.0);
INSERT INTO "VERIM" VALUES(35,1,12,'Türkiye',2019,278.0);
INSERT INTO "VERIM" VALUES(36,1,12,'Türkiye',2020,296.0);
INSERT INTO "VERIM" VALUES(37,1,12,'Türkiye',2021,266.0);
INSERT INTO "VERIM" VALUES(38,1,12,'Türkiye',2022,299.0);
INSERT INTO "VERIM" VALUES(39,1,12,'Türkiye',2023,322.0);
INSERT INTO "VERIM" VALUES(40,2,12,'Türkiye',2015,288.0);
INSERT INTO "VERIM" VALUES(41,2,12,'Türkiye',2016,248.0);
INSERT INTO "VERIM" VALUES(42,2,12,'Türkiye',2017,294.0);
INSERT INTO "VERIM" VALUES(43,2,12,'Türkiye',2018,269.0);
INSERT INTO "VERIM" VALUES(44,2,12,'Türkiye',2019,266.0);
INSERT INTO "VERIM" VALUES(45,2,12,'Türkiye',2020,268.0);
INSERT INTO "VERIM" VALUES(46,2,12,'Türkiye',2021,187.0);
INSERT INTO "VERIM" VALUES(47,2,12,'Türkiye',2022,267.0);
INSERT INTO "VERIM" VALUES(48,2,12,'Türkiye',2023,281.0);
INSERT INTO "VERIM" VALUES(49,4,12,'Türkiye',2015,933.0);
INSERT INTO "VERIM" VALUES(50,4,12,'Türkiye',2016,942.0);
INSERT INTO "VERIM" VALUES(51,4,12,'Türkiye',2017,925.0);
INSERT INTO "VERIM" VALUES(52,4,12,'Türkiye',2018,964.0);
INSERT INTO "VERIM" VALUES(53,4,12,'Türkiye',2019,940.0);
INSERT INTO "VERIM" VALUES(54,4,12,'Türkiye',2020,941.0);
INSERT INTO "VERIM" VALUES(55,4,12,'Türkiye',2021,890.0);
INSERT INTO "VERIM" VALUES(56,4,12,'Türkiye',2022,933.0);
INSERT INTO "VERIM" VALUES(57,4,12,'Türkiye',2023,939.0);
INSERT INTO "VERIM" VALUES(58,13,12,'Türkiye',2015,3095.0);
INSERT INTO "VERIM" VALUES(59,13,12,'Türkiye',2016,3283.0);
INSERT INTO "VERIM" VALUES(60,13,12,'Türkiye',2017,3360.0);
INSERT INTO "VERIM" VALUES(61,13,12,'Türkiye',2018,3348.0);
INSERT INTO "VERIM" VALUES(62,13,12,'Türkiye',2019,3538.0);
INSERT INTO "VERIM" VALUES(63,13,12,'Türkiye',2020,3514.0);
INSERT INTO "VERIM" VALUES(64,13,12,'Türkiye',2021,3682.0);
INSERT INTO "VERIM" VALUES(65,13,12,'Türkiye',2022,3739.0);
INSERT INTO "VERIM" VALUES(66,13,12,'Türkiye',2023,3777.0);
INSERT INTO "VERIM" VALUES(67,5,12,'Türkiye',2015,794.0);
INSERT INTO "VERIM" VALUES(68,5,12,'Türkiye',2016,793.0);
INSERT INTO "VERIM" VALUES(69,5,12,'Türkiye',2017,822.0);
INSERT INTO "VERIM" VALUES(70,5,12,'Türkiye',2018,782.0);
INSERT INTO "VERIM" VALUES(71,5,12,'Türkiye',2019,791.0);
INSERT INTO "VERIM" VALUES(72,5,12,'Türkiye',2020,782.0);
INSERT INTO "VERIM" VALUES(73,5,12,'Türkiye',2021,772.0);
INSERT INTO "VERIM" VALUES(74,5,12,'Türkiye',2022,788.0);
INSERT INTO "VERIM" VALUES(75,5,12,'Türkiye',2023,803.0);
INSERT INTO "VERIM" VALUES(76,8,12,'Türkiye',2015,440.0);
INSERT INTO "VERIM" VALUES(77,8,12,'Türkiye',2016,432.0);
INSERT INTO "VERIM" VALUES(78,8,12,'Türkiye',2017,442.0);
INSERT INTO "VERIM" VALUES(79,8,12,'Türkiye',2018,426.0);
INSERT INTO "VERIM" VALUES(80,8,12,'Türkiye',2019,425.0);
INSERT INTO "VERIM" VALUES(81,8,12,'Türkiye',2020,442.0);
INSERT INTO "VERIM" VALUES(82,8,12,'Türkiye',2021,415.0);
INSERT INTO "VERIM" VALUES(83,8,12,'Türkiye',2022,408.0);
INSERT INTO "VERIM" VALUES(84,8,12,'Türkiye',2023,421.0);
INSERT INTO "VERIM" VALUES(85,10,12,'Türkiye',2015,251.0);
INSERT INTO "VERIM" VALUES(86,10,12,'Türkiye',2016,265.0);
INSERT INTO "VERIM" VALUES(87,10,12,'Türkiye',2017,267.0);
INSERT INTO "VERIM" VALUES(88,10,12,'Türkiye',2018,259.0);
INSERT INTO "VERIM" VALUES(89,10,12,'Türkiye',2019,253.0);
INSERT INTO "VERIM" VALUES(90,10,12,'Türkiye',2020,271.0);
INSERT INTO "VERIM" VALUES(91,10,12,'Türkiye',2021,283.0);
INSERT INTO "VERIM" VALUES(92,10,12,'Türkiye',2022,278.0);
INSERT INTO "VERIM" VALUES(93,10,12,'Türkiye',2023,271.0);
INSERT INTO "VERIM" VALUES(94,14,12,'Türkiye',2015,6746.0);
INSERT INTO "VERIM" VALUES(95,14,12,'Türkiye',2016,6973.0);
INSERT INTO "VERIM" VALUES(96,14,12,'Türkiye',2017,7184.0);
INSERT INTO "VERIM" VALUES(97,14,12,'Türkiye',2018,7169.0);
INSERT INTO "VERIM" VALUES(98,14,12,'Türkiye',2019,7405.0);
INSERT INTO "VERIM" VALUES(99,14,12,'Türkiye',2020,7569.0);
INSERT INTO "VERIM" VALUES(100,14,12,'Türkiye',2021,7927.0);
INSERT INTO "VERIM" VALUES(101,14,12,'Türkiye',2022,8191.0);
INSERT INTO "VERIM" VALUES(102,14,12,'Türkiye',2023,7996.0);
INSERT INTO "VERIM" VALUES(103,11,12,'Türkiye',2015,5848.0);
INSERT INTO "VERIM" VALUES(104,11,12,'Türkiye',2016,6086.0);
INSERT INTO "VERIM" VALUES(105,11,12,'Türkiye',2017,6241.0);
INSERT INTO "VERIM" VALUES(106,11,12,'Türkiye',2018,5998.0);
INSERT INTO "VERIM" VALUES(107,11,12,'Türkiye',2019,5822.0);
INSERT INTO "VERIM" VALUES(108,11,12,'Türkiye',2020,6846.0);
INSERT INTO "VERIM" VALUES(109,11,12,'Türkiye',2021,5876.0);
INSERT INTO "VERIM" VALUES(110,11,12,'Türkiye',2022,6518.0);
INSERT INTO "VERIM" VALUES(111,11,12,'Türkiye',2023,6936.0);
INSERT INTO "VERIM" VALUES(112,9,12,'Türkiye',2015,344.0);
INSERT INTO "VERIM" VALUES(113,9,12,'Türkiye',2016,353.0);
INSERT INTO "VERIM" VALUES(114,9,12,'Türkiye',2017,364.0);
INSERT INTO "VERIM" VALUES(115,9,12,'Türkiye',2018,330.0);
INSERT INTO "VERIM" VALUES(116,9,12,'Türkiye',2019,343.0);
INSERT INTO "VERIM" VALUES(117,9,12,'Türkiye',2020,347.0);
INSERT INTO "VERIM" VALUES(118,9,12,'Türkiye',2021,372.0);
INSERT INTO "VERIM" VALUES(119,9,12,'Türkiye',2022,365.0);
INSERT INTO "VERIM" VALUES(120,9,12,'Türkiye',2023,372.0);
INSERT INTO "VERIM" VALUES(121,3,14,'Türkiye',2020,284.0);
INSERT INTO "VERIM" VALUES(122,3,14,'Türkiye',2021,268.0);
INSERT INTO "VERIM" VALUES(123,3,14,'Türkiye',2022,260.0);
INSERT INTO "VERIM" VALUES(124,3,14,'Türkiye',2023,231.0);
INSERT INTO "VERIM" VALUES(125,3,14,'Türkiye',2024,225.0);
INSERT INTO "VERIM" VALUES(126,15,26,'Türkiye',2024,4300.0);
INSERT INTO "VERIM" VALUES(127,12,27,'Türkiye',2025,485.0);
INSERT INTO "VERIM" VALUES(128,6,28,'Türkiye',2024,280.0);
INSERT INTO "VERIM" VALUES(129,7,28,'Türkiye',2024,250.0);
INSERT INTO "VERIM" VALUES(130,16,28,'Türkiye',2024,1200.0);
CREATE INDEX idx_parsel_kullanici      ON PARSEL(kullanici_id);
CREATE INDEX idx_toprak_parsel_tarih   ON TOPRAK_OLCUM(parsel_id, olcum_tarihi DESC);
CREATE INDEX idx_ndvi_parsel_tarih     ON NDVI_OLCUM(parsel_id, goruntu_tarihi DESC);
CREATE INDEX idx_ekim_parsel           ON EKIM(parsel_id, sezon_yil);
CREATE INDEX idx_ekim_urun             ON EKIM(urun_id);
CREATE INDEX idx_verim_urun_il         ON VERIM(urun_id, il);
CREATE INDEX idx_fiyat_urun_tarih      ON FIYAT(urun_id, tarih DESC);
CREATE INDEX idx_paylasim_danisman     ON PAYLASIM(danisman_id);
CREATE INDEX idx_onbellek_parsel       ON ONBELLEK(parsel_id);
CREATE VIEW v_son_toprak AS
SELECT t.*
FROM TOPRAK_OLCUM t
WHERE t.olcum_id = (SELECT t2.olcum_id FROM TOPRAK_OLCUM t2
                    WHERE t2.parsel_id = t.parsel_id
                    ORDER BY t2.olcum_tarihi DESC, t2.olcum_id DESC LIMIT 1);
CREATE VIEW v_parsel_ozet AS
SELECT p.parsel_id, p.ad AS parsel, k.ad AS sahibi, p.il, p.ilce, p.alan_da,
       s.ph AS son_ph,
       (SELECT n.ort_ndvi FROM NDVI_OLCUM n WHERE n.parsel_id = p.parsel_id
         ORDER BY n.goruntu_tarihi DESC LIMIT 1) AS son_ndvi
FROM PARSEL p
JOIN KULLANICI k ON k.kullanici_id = p.kullanici_id
LEFT JOIN v_son_toprak s ON s.parsel_id = p.parsel_id;
CREATE TRIGGER tr_parsel_sahip_rol BEFORE INSERT ON PARSEL
BEGIN
    SELECT RAISE(ABORT, 'Parsel yalnızca Çiftçi rolündeki kullanıcıya eklenebilir')
    WHERE (SELECT rol FROM KULLANICI WHERE kullanici_id = NEW.kullanici_id) <> 'Çiftçi';
END;
CREATE TRIGGER tr_paylasim_danisman_rol BEFORE INSERT ON PAYLASIM
BEGIN
    SELECT RAISE(ABORT, 'Parsel yalnızca Danışman rolündeki kullanıcıyla paylaşılabilir')
    WHERE (SELECT rol FROM KULLANICI WHERE kullanici_id = NEW.danisman_id) <> 'Danışman';
END;
CREATE TRIGGER tr_hasat_durum AFTER INSERT ON HASAT
BEGIN
    UPDATE EKIM SET durum = 'Hasat edildi' WHERE ekim_id = NEW.ekim_id;
END;
CREATE VIEW v_ekim_kar AS
SELECT x.ekim_id, x.parsel, x.urun, x.sezon_yil, x.durum, x.alan_da,
       ROUND(x.gider_da * x.alan_da, 2) AS toplam_gider_tl,
       ROUND(x.alan_da * x.verim * x.fiyat / 1000.0, 2) AS tahmini_gelir_tl,
       ROUND(x.alan_da * x.verim * x.fiyat / 1000.0 - x.gider_da * x.alan_da, 2) AS tahmini_kar_tl,
       ROUND(x.miktar_kg * x.satis_fiyati_tl_kg, 2) AS gerceklesen_gelir_tl,
       ROUND(x.miktar_kg * x.satis_fiyati_tl_kg - x.gider_da * x.alan_da, 2) AS gerceklesen_kar_tl
FROM (SELECT e.ekim_id, p.ad AS parsel, u.ad AS urun, e.sezon_yil, e.durum, p.alan_da, h.miktar_kg, h.satis_fiyati_tl_kg,
             COALESCE((SELECT SUM(tutar) FROM EKIM_GIDER g WHERE g.ekim_id = e.ekim_id), 0) AS gider_da,
             COALESCE(t.verim_kg_da,
                      (SELECT verim_kg_da FROM VERIM v WHERE v.urun_id = e.urun_id AND v.il = p.il ORDER BY yil DESC LIMIT 1),
                      (SELECT verim_kg_da FROM VERIM v WHERE v.urun_id = e.urun_id AND v.il = 'Türkiye' ORDER BY yil DESC LIMIT 1)) AS verim,
             COALESCE(t.fiyat_tl_ton,
                      (SELECT fiyat_tl_ton FROM FIYAT f WHERE f.urun_id = e.urun_id ORDER BY tarih DESC, fiyat_id DESC LIMIT 1)) AS fiyat
        FROM EKIM e
        JOIN PARSEL p ON p.parsel_id = e.parsel_id
        JOIN URUN u ON u.urun_id = e.urun_id
        LEFT JOIN EKIM_TAHMIN t ON t.ekim_id = e.ekim_id
        LEFT JOIN HASAT h ON h.ekim_id = e.ekim_id) x;
COMMIT;
