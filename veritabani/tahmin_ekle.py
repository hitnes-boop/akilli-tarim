# Türkiye 2015-2023 ortalama verimleri, çiftçinin kendi tahmin tablosu ve yedekli kâr görünümü.
# Kullanım: python tahmin_ekle.py [veritabani.db ...]   (tekrar çalıştırmak zararsızdır; urun_ekle.py'den sonra)
import os, sqlite3, sys

HERE = os.path.dirname(os.path.abspath(__file__))
# 2015..2023, ton/hektar. Kaynak: Our World in Data (FAO verisi)
VERIM = {
    'Buğday': (2.8803, 2.707, 2.806, 2.744, 2.7811, 2.9647, 2.6649, 2.9916, 3.2199),
    'Arpa': (2.8832, 2.4815, 2.9359, 2.6911, 2.6565, 2.684, 1.8651, 2.6658, 2.8064),
    'Mısır': (9.3271, 9.4182, 9.2516, 9.6358, 9.4034, 9.4127, 8.9046, 9.3253, 9.3944),
    'Patates': (30.9489, 32.8252, 33.6014, 33.4795, 35.3766, 35.1434, 36.8196, 37.3907, 37.7666),
    'Çeltik': (7.9409, 7.9272, 8.2188, 7.8244, 7.9102, 7.8151, 7.7235, 7.8831, 8.0271),
    'Soya': (4.3999, 4.3219, 4.4206, 4.2621, 4.2499, 4.418, 4.1472, 4.078, 4.207),
    'Kuru fasulye': (2.5122, 2.6539, 2.6651, 2.5948, 2.531, 2.7147, 2.8313, 2.7821, 2.7132),
    'Domates': (67.4613, 69.7338, 71.8415, 71.6882, 74.051, 75.695, 79.2672, 81.9058, 79.9649),
    'Şeker pancarı': (58.4792, 60.8559, 62.408, 59.9801, 58.2246, 68.4581, 58.7636, 65.1781, 69.3554),
    'Kanola': (3.4415, 3.5281, 3.6375, 3.3029, 3.4279, 3.4737, 3.7232, 3.6513, 3.7162),
}
TABLO = """CREATE TABLE IF NOT EXISTS EKIM_TAHMIN (
    ekim_id INTEGER PRIMARY KEY REFERENCES EKIM(ekim_id) ON DELETE CASCADE,
    verim_kg_da REAL CHECK (verim_kg_da > 0),
    fiyat_tl_ton REAL CHECK (fiyat_tl_ton > 0))"""
# Öncelik: çiftçinin girdiği değer > il verisi > Türkiye ortalaması
GORUNUM = """CREATE VIEW v_ekim_kar AS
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
        LEFT JOIN HASAT h ON h.ekim_id = e.ekim_id) x"""

for yol in sys.argv[1:] or [os.path.join(HERE, 'akilli_tarim_v1.db'), os.path.join(HERE, 'demo_temiz.db')]:
    d = sqlite3.connect(yol)
    d.execute(TABLO)
    d.execute('DROP VIEW IF EXISTS v_ekim_kar')
    d.execute(GORUNUM)
    kid = d.execute("SELECT kaynak_id FROM KAYNAK WHERE ad LIKE 'Our World in Data%'").fetchone()[0]
    for ad, seri in VERIM.items():
        uid = d.execute('SELECT urun_id FROM URUN WHERE ad = ?', (ad,)).fetchone()[0]
        for yil, v in enumerate(seri, 2015):
            d.execute("INSERT OR IGNORE INTO VERIM (urun_id, kaynak_id, il, yil, verim_kg_da) VALUES (?, ?, 'Türkiye', ?, ?)", (uid, kid, yil, round(v * 100)))
    # Ayçiçeği: TEPGE (Tarım ve Orman Bakanlığı) raporları, 2020/21 - 2024/25 sezonları, kg/dönüm
    url = 'https://arastirma.tarimorman.gov.tr/tepge/Belgeler/PDF%20Durum-Tahmin%20Raporlar%C4%B1/2025%20Durum-Tahmin%20Raporlar%C4%B1/Ay%C3%A7i%C3%A7e%C4%9Fi%20Durum%20Tahmin%20Raporu%202025-416%20TEPGE.pdf'
    d.execute("INSERT OR IGNORE INTO KAYNAK (ad, url, tur, son_basari) VALUES ('TEPGE Ayçiçeği Durum-Tahmin Raporu', ?, 'Verim', '2026-12-08')", (url,))
    tepge = d.execute("SELECT kaynak_id FROM KAYNAK WHERE ad LIKE 'TEPGE%'").fetchone()[0]
    uid = d.execute("SELECT urun_id FROM URUN WHERE ad = 'Ayçiçeği'").fetchone()[0]
    for yil, v in enumerate((284, 268, 260, 231, 225), 2020):
        d.execute("INSERT OR IGNORE INTO VERIM (urun_id, kaynak_id, il, yil, verim_kg_da) VALUES (?, ?, 'Türkiye', ?, ?)", (uid, tepge, yil, v))
    d.commit()
    print(os.path.basename(yol), d.execute('SELECT COUNT(*) FROM VERIM').fetchone()[0])
    d.close()
