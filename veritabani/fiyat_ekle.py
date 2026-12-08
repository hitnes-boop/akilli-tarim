# Kalan ürünlerin fiyat ve verimleri. Resmî olmayanların kaynak adı "Haber/piyasa", dayanağı olmayanlar "TAHMİNİ" ile başlar.
# Kullanım: python fiyat_ekle.py [veritabani.db ...]   (tekrar çalıştırmak zararsızdır; tahmin_ekle.py'den sonra)
import os, sqlite3, sys

HERE = os.path.dirname(os.path.abspath(__file__))
T = 'TAHMİNİ (kaynaksız yaklaşık değer)'
# ürün: (TL/ton, tarih, kaynak adı, adres)
FIYAT = {
    'Çeltik': (38000, '2026-10-15', 'Resmî: TMO çeltik fiyatı, Osmancık (basın haberi)', 'https://tekha.com.tr/tmo-2026-yili-celtik-alim-fiyatlarini-belirledi'),
    'Mısır': (13620, '2026-11-24', 'Haber/piyasa: dane mısır fiyatı', 'https://hayvanci.com/fiyatlar/misir'),
    'Pamuk': (38750, '2026-11-30', 'Haber/piyasa: Adana borsası kütlü pamuk', 'https://haldefiyat.com/analiz/pamuk-sezonu-2026-acilis-fiyati-2025-karsilastirmasi'),
    'Yulaf': (16610, '2026-12-02', 'Haber/piyasa: Polatlı borsası yulaf', 'https://borsa.tobb.org.tr/english/'),
    'Çavdar': (15556, '2026-11-20', 'Haber/piyasa: TOBB borsa çavdar', 'https://borsa.tobb.org.tr/english/'),
    'Ayçiçeği': (34000, '2026-09-01', 'Haber/piyasa: ayçiçeği ön alım fiyatı', 'https://sadecetv.com/2026-aycicegi-fiyatinda-yeni-donem'),
    'Domates': (5200, '2026-08-26', 'Haber/piyasa: salçalık domates sözleşme fiyatı', 'https://ticaretgazetesi.com.tr/2026/08/26/salcalik-domateste-fiyat-krizi/'),
    'Patates': (6200, '2026-10-13', 'Haber/piyasa: hal fiyatı alt sınırı (patates, soğan)', 'https://www.cukurovadefteri.com/haller.html'),
    'Soğan': (5000, '2026-10-13', 'Haber/piyasa: hal fiyatı alt sınırı (patates, soğan)', 'https://www.cukurovadefteri.com/haller.html'),
    'Kuru fasulye': (72000, '2026-10-01', 'Haber/piyasa: üretici notu, kuru fasulye', 'https://www.tarimziraat.com/'),
    'Yonca': (17000, '2026-06-01', 'Haber/piyasa: yonca balyası ilanı', 'https://www.tarimziraat.com/fiyat/yonca_balyasi_fiyatlari-a9.html'),
    'Soya': (25000, '2026-12-08', T, ''),
    'Kanola': (30000, '2026-12-08', T, ''),
}
# ürün: (kg/dönüm, yıl, kaynak adı, adres)
VERIM = {
    'Soğan': (4300, 2024, 'TEPGE Kuru Soğan Ürün Raporu 2025', 'https://arastirma.tarimorman.gov.tr/tepge/'),
    'Pamuk': (485, 2025, 'Haber/piyasa: 2025 gider-gelir yazısı (kütlü pamuk)', 'https://www.bismilhaber.com.tr/2025-yili-turkiyede-bitkisel-uretimde-dekar-basina-gider-gelir-analizi-ve-tarim-desteklerinin-etkinligi'),
    'Yulaf': (280, 2024, T, ''),
    'Çavdar': (250, 2024, T, ''),
    'Yonca': (1200, 2024, T, ''),
}

for yol in sys.argv[1:] or [os.path.join(HERE, 'akilli_tarim_v1.db'), os.path.join(HERE, 'demo_temiz.db')]:
    d = sqlite3.connect(yol)
    d.execute('PRAGMA foreign_keys = ON')
    def kaynak(ad, url, tur):
        ad = f'{ad} [{tur.lower()}]'
        d.execute("INSERT OR IGNORE INTO KAYNAK (ad, url, tur, son_basari) VALUES (?, ?, ?, '2026-12-08')", (ad, url, tur))
        return d.execute('SELECT kaynak_id FROM KAYNAK WHERE ad = ?', (ad,)).fetchone()[0]
    uid = dict(d.execute('SELECT ad, urun_id FROM URUN'))
    for u, (f, tarih, ad, url) in FIYAT.items():
        if not d.execute('SELECT 1 FROM FIYAT WHERE urun_id = ?', (uid[u],)).fetchone():
            d.execute('INSERT INTO FIYAT (urun_id, kaynak_id, fiyat_tl_ton, tarih) VALUES (?, ?, ?, ?)', (uid[u], kaynak(ad, url, 'Fiyat'), f, tarih))
    for u, (v, yil, ad, url) in VERIM.items():
        d.execute("INSERT OR IGNORE INTO VERIM (urun_id, kaynak_id, il, yil, verim_kg_da) VALUES (?, ?, 'Türkiye', ?, ?)", (uid[u], kaynak(ad, url, 'Verim'), yil, v))
    d.commit()
    print(os.path.basename(yol), 'eksik fiyat/verim:', d.execute('SELECT COUNT(*) FROM URUN u WHERE NOT EXISTS (SELECT 1 FROM FIYAT f WHERE f.urun_id=u.urun_id) OR NOT EXISTS (SELECT 1 FROM VERIM v WHERE v.urun_id=u.urun_id)').fetchone()[0])
    d.close()
