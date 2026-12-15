# Ürün çeşitlerini, iklim isteklerini, Türkiye ortalama verimlerini ve pancar fiyatını ekler.
# Kullanım: python urun_ekle.py [veritabani.db ...]   (tekrar çalıştırmak zararsızdır)
import os, sqlite3, sys

HERE = os.path.dirname(os.path.abspath(__file__))
TABLO = """CREATE TABLE IF NOT EXISTS URUN_IKLIM (
    urun_id INTEGER PRIMARY KEY REFERENCES URUN(urun_id),
    sic_opt_min REAL NOT NULL, sic_opt_max REAL NOT NULL, sic_min REAL NOT NULL, sic_max REAL NOT NULL,
    yagis_opt_min REAL NOT NULL, yagis_min REAL NOT NULL, gun_min INTEGER NOT NULL,
    kaynak_id INTEGER NOT NULL REFERENCES KAYNAK(kaynak_id))"""
# ad, kategori, sıcaklık opt min/max, mutlak min/max, yağış opt/mutlak min, en kısa süre (gün), pH opt min/max
# Kaynak: FAO ECOCROP
URUNLER = [
    ('Buğday', 'Tahıl', 15, 23, 5, 27, 750, 300, 90, 6, 7),
    ('Arpa', 'Tahıl', 15, 20, 2, 40, 500, 200, 90, 6.5, 7.5),
    ('Mısır', 'Tahıl', 18, 33, 10, 47, 600, 400, 65, 5, 7),
    ('Çeltik', 'Tahıl', 20, 30, 10, 36, 1500, 1000, 80, 5.5, 7),
    ('Yulaf', 'Tahıl', 16, 20, 5, 30, 600, 250, 110, 5, 6),
    ('Çavdar', 'Tahıl', 15, 20, 3, 31, 600, 400, 110, 5.5, 6),
    ('Ayçiçeği', 'Yağlı Tohum', 17, 34, 5, 45, 600, 300, 70, 6, 7.5),
    ('Soya', 'Yağlı Tohum', 20, 33, 10, 38, 600, 450, 75, 5.5, 6.5),
    ('Kanola', 'Yağlı Tohum', 15, 25, 5, 41, 500, 400, 85, 6.5, 7.6),
    ('Kuru fasulye', 'Baklagil', 16, 25, 7, 32, 500, 300, 50, 5.5, 7.5),
    ('Şeker pancarı', 'Diğer', 15, 25, 4, 35, 600, 500, 160, 6, 7),
    ('Pamuk', 'Diğer', 22, 36, 15, 42, 750, 450, 150, 6, 7.5),
    ('Patates', 'Diğer', 15, 25, 7, 30, 500, 250, 90, 5, 6.2),
    ('Domates', 'Diğer', 20, 27, 7, 35, 600, 400, 70, 5.5, 6.8),
    ('Soğan', 'Diğer', 12, 25, 4, 30, 350, 300, 85, 6, 7),
    ('Yonca', 'Diğer', 21, 27, 5, 45, 600, 350, 100, 6.5, 7.5),
]
# Türkiye ortalaması, 2024, kg/dönüm. Kaynak: Our World in Data (FAO verisi)
VERIMLER = {'Buğday': 300, 'Arpa': 254, 'Mısır': 1026, 'Patates': 3525, 'Çeltik': 791, 'Soya': 412,
            'Kuru fasulye': 304, 'Domates': 8017, 'Şeker pancarı': 7093, 'Kanola': 318}
KAYNAKLAR = {
    'iklim': ('FAO ECOCROP ürün istekleri', 'https://raw.githubusercontent.com/OpenCLIM/ecocrop/main/EcoCrop_DB.csv', 'Gereksinim'),
    'verim': ('Our World in Data ürün verimleri (FAO)', 'https://ourworldindata.org/crop-yields', 'Verim'),
    'pancar': ('Türkşeker 2026-2027 pancar fiyatı (basın haberi)', 'https://www.yeniakit.com.tr/haber/ureticiler-2026-2027-alim-fiyatini-merakla-bekliyordu-seker-pancarinda-fiyat-ton-basina-3720-lira-2027962.html', 'Fiyat'),
}

for yol in sys.argv[1:] or [os.path.join(HERE, 'akilli_tarim_v1.db'), os.path.join(HERE, 'demo_temiz.db')]:
    d = sqlite3.connect(yol)
    d.execute('PRAGMA foreign_keys = ON')
    d.execute(TABLO)
    kid = {}
    for a, (ad, url, tur) in KAYNAKLAR.items():
        d.execute("INSERT OR IGNORE INTO KAYNAK (ad, url, tur, son_basari) VALUES (?, ?, ?, '2026-12-08')", (ad, url, tur))
        kid[a] = d.execute('SELECT kaynak_id FROM KAYNAK WHERE ad = ?', (ad,)).fetchone()[0]
    for ad, kat, o1, o2, m1, m2, y_opt, y_min, gun, ph1, ph2 in URUNLER:
        # Var olan ürünlerin pH ve tuz değerleri korunur
        d.execute('INSERT OR IGNORE INTO URUN (ad, kategori, ph_min, ph_max, kaynak_id) VALUES (?, ?, ?, ?, ?)', (ad, kat, ph1, ph2, kid['iklim']))
        uid = d.execute('SELECT urun_id FROM URUN WHERE ad = ?', (ad,)).fetchone()[0]
        d.execute('INSERT OR REPLACE INTO URUN_IKLIM VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', (uid, o1, o2, m1, m2, y_opt, y_min, gun, kid['iklim']))
        if ad in VERIMLER:
            d.execute("INSERT OR IGNORE INTO VERIM (urun_id, kaynak_id, il, yil, verim_kg_da) VALUES (?, ?, 'Türkiye', 2024, ?)", (uid, kid['verim'], VERIMLER[ad]))
        if ad == 'Şeker pancarı' and not d.execute('SELECT 1 FROM FIYAT WHERE urun_id = ?', (uid,)).fetchone():
            d.execute("INSERT INTO FIYAT (urun_id, kaynak_id, fiyat_tl_ton, tarih) VALUES (?, ?, 3720, '2026-12-08')", (uid, kid['pancar']))
    d.commit()
    print(os.path.basename(yol), *(d.execute('SELECT COUNT(*) FROM ' + t).fetchone()[0] for t in ('URUN', 'URUN_IKLIM', 'VERIM', 'FIYAT')))
    d.close()
