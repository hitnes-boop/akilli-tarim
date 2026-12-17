"""Uçtan uca test: çalışan siteye tarayıcı gibi istek gönderir (giriş, parsel, toprak, ekim, gider, hasat, paylaşım, yetki).

Kullanım (site açıkken):
    python testler/uctan_uca_testi.py http://localhost/akilli-tarim
    python testler/uctan_uca_testi.py http://localhost:8090          (php -S ile açtıysanız)

Test kendi açtığı "Test parseli" kaydını sonunda siler; veritabanı eski hâline döner.
Demo veritabanı (demo_baslat.bat ya da demo_temiz.db) gerektirir: mehmet@ornek.com, ali@ornek.com,
zeynep.danisman@ornek.com, admin@ornek.com hesaplarının parolası 1234 olmalıdır.
"""
import http.cookiejar
import re
import sys
import urllib.error
import urllib.parse
import urllib.request

TABAN = (sys.argv[1] if len(sys.argv) > 1 else 'http://localhost:8090').rstrip('/')
PHP = TABAN + '/php/'
PAROLA = '1234'
SINIR = ('{"type":"Polygon","coordinates":[[[32.85,37.57],[32.8537,37.57],[32.8537,37.573],'
         '[32.85,37.573],[32.85,37.57]]]}')


class Yonlendirme(urllib.request.HTTPRedirectHandler):
    """Yönlendirmeyi takip etme: hedef adresi görmek istiyoruz."""
    def redirect_request(self, *a):
        return None


def yeni_oturum():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()), Yonlendirme)


def istek(oturum, yol, veri=None, ham=None, baslik=None):
    """Döner: (durum kodu, yönlendirme adresi, gövde)."""
    if veri is not None:
        veri = {'csrf': jeton(oturum), **veri}
    adres = yol if yol.startswith('http') else PHP + urllib.parse.quote(yol, safe='/?&=.#:')
    govde = ham if ham is not None else (urllib.parse.urlencode(veri).encode() if veri is not None else None)
    try:
        r = oturum.open(urllib.request.Request(adres, govde, baslik or {}), timeout=60)
    except urllib.error.HTTPError as e:
        r = e
    return r.code, r.headers.get('Location'), r.read().decode('utf-8', 'replace')


def jeton(oturum):
    """Sayfadaki formdan CSRF jetonunu okur."""
    for sayfa in ('index.php', 'hesap.php'):
        m = re.search(r'name="csrf" value="([0-9a-f]+)"', istek(oturum, sayfa)[2])
        if m:
            return m.group(1)
    return ''


def giris(eposta):
    o = yeni_oturum()
    istek(o, 'giris.php', {'eposta': eposta, 'parola': PAROLA})
    return o


def dosya_gonder(oturum, yol, alanlar, dosya_adi, icerik):
    sinir = '----test1234567890'
    parcalar = []
    for ad, deger in {'csrf': jeton(oturum), **alanlar}.items():
        parcalar.append(f'--{sinir}\r\nContent-Disposition: form-data; name="{ad}"\r\n\r\n{deger}\r\n'.encode())
    parcalar.append((f'--{sinir}\r\nContent-Disposition: form-data; name="dosya"; filename="{dosya_adi}"\r\n'
                     f'Content-Type: text/csv\r\n\r\n').encode() + icerik + b'\r\n')
    parcalar.append(f'--{sinir}--\r\n'.encode())
    return istek(oturum, yol, ham=b''.join(parcalar), baslik={'Content-Type': 'multipart/form-data; boundary=' + sinir})


def duz(html):
    html = re.sub(r'(?s)<(script|style).*?</\1>', ' ', html)
    return re.sub(r'\s+', ' ', re.sub(r'<[^>]+>', ' ', html))


basarisiz = 0
sayac = 0


def sonuc(ad, tamam, ayrinti=''):
    global basarisiz, sayac
    sayac += 1
    if not tamam:
        basarisiz += 1
    print(('OK   ' if tamam else 'HATA ') + ad + ('' if tamam or not ayrinti else '  -> ' + str(ayrinti)))


# ------------------------------------------------------------------ 1. giriş ve çıkış
print('== Giriş, çıkış, roller')
anonim = yeni_oturum()
kod, yon, _ = istek(anonim, 'panel.php')
sonuc('girişsiz ana sayfa giriş ekranına yönlendirir', kod == 302 and 'index.php' in (yon or ''), (kod, yon))
kod, yon, _ = istek(anonim, 'giris.php', {'eposta': 'mehmet@ornek.com', 'parola': 'yanlis'})
sonuc('yanlış parola reddedilir', kod == 302 and 'hata=1' in (yon or ''), (kod, yon))
kod, yon, _ = istek(anonim, 'giris.php', {'eposta': 'yok@ornek.com', 'parola': PAROLA})
sonuc('kayıtsız e-posta aynı hatayı verir', kod == 302 and 'hata=1' in (yon or ''), (kod, yon))
# CSRF: jetonsuz POST reddedilir
try:
    r = yeni_oturum().open(urllib.request.Request(PHP + 'giris.php', urllib.parse.urlencode({'eposta': 'mehmet@ornek.com', 'parola': PAROLA}).encode()), timeout=30)
    csrf_kodu = r.code
except urllib.error.HTTPError as e:
    csrf_kodu = e.code
sonuc('CSRF jetonu olmayan istek reddedilir', csrf_kodu == 403, csrf_kodu)

# Deneme sınırı: aynı e-postaya 5 yanlış paroladan sonra kilit (var olmayan adresle denenir)
sinir = yeni_oturum()
adres = 'kilit-%d@ornek.com' % int(__import__('time').time())
for _ in range(5):
    istek(sinir, 'giris.php', {'eposta': adres, 'parola': 'yanlis'})
kod, yon, _ = istek(sinir, 'giris.php', {'eposta': adres, 'parola': 'yanlis'})
sonuc('5 yanlış denemeden sonra giriş kilitlenir', 'hata=kilit' in (yon or ''), (kod, yon))
kod, yon, _ = istek(anonim, 'kayit.php', {'ad': 'X', 'eposta': 'x@ornek.com', 'parola': '123456', 'parola2': '123456', 'rol': 'Yönetici'})
sonuc('kayıt formundan Yönetici rolü seçilemez', kod == 302 and 'kayit_hata=rol' in (yon or ''), (kod, yon))
kod, yon, _ = istek(anonim, 'kayit.php', {'ad': 'X', 'eposta': 'mehmet@ornek.com', 'parola': '123456', 'parola2': '123456', 'rol': 'Çiftçi'})
sonuc('kayıtlı e-posta ile ikinci kayıt reddedilir', kod == 302 and 'kayit_hata=var' in (yon or ''), (kod, yon))

mehmet = giris('mehmet@ornek.com')
ali = giris('ali@ornek.com')
zeynep = giris('zeynep.danisman@ornek.com')
admin = giris('admin@ornek.com')
for ad, o, hedef in [('çiftçi', mehmet, 'panel.php'), ('danışman', zeynep, 'danisman.php'), ('yönetici', admin, 'yonetim.php')]:
    kod, _, _ = istek(o, hedef)
    sonuc(f'{ad} kendi ana sayfasını açar', kod == 200, kod)
sonuc('çiftçi danışman sayfasını açamaz (403)', istek(mehmet, 'danisman.php')[0] == 403)
sonuc('çiftçi yönetim sayfasını açamaz (403)', istek(mehmet, 'yonetim.php')[0] == 403)
sonuc('danışman çiftçi sayfasını açamaz (403)', istek(zeynep, 'panel.php')[0] == 403)
sonuc('çiftçi kaynaklar/CSV sayfasını açamaz (403)', istek(mehmet, 'kaynaklar.php')[0] == 403)
sonuc('yönetici kaynaklar sayfasını açar', istek(admin, 'kaynaklar.php')[0] == 200)

# ------------------------------------------------------------------ 2. sayfa taraması
print('== Sayfa taraması (hepsi hatasız açılmalı)')
sayfalar = ['panel.php', 'parsel-ciz.php', 'tohumlar.php', 'detay-uydu.php?id=1', 'detay-toprak.php?id=1', 'detay-toprak.php?id=1&sulama=1',
            'ekim.php?id=1', 'ekim.php?id=1&rehber=Mısır', 'maliyet.php?id=1', 'maliyet.php?id=1&ekim=3', 'raporlar.php?id=1',
            'parsel_raporu.php?id=1', 'gorevler.php?id=1']
kotu = []
for s in sayfalar:
    kod, _, govde = istek(mehmet, s)
    if kod != 200 or re.search(r'Fatal error|Warning:|Uncaught|Parse error', govde):
        kotu.append(s)
sonuc(f'çiftçi sayfalarının {len(sayfalar)} tanesi hatasız açılıyor', not kotu, kotu)
kotu = [s for s in ('danisman.php', 'danisman.php?id=1', 'tohumlar.php') if istek(zeynep, s)[0] != 200]
sonuc('danışman sayfaları açılıyor', not kotu, kotu)
kotu = [s for s in ('yonetim.php', 'kaynaklar.php', 'tohumlar.php') if istek(admin, s)[0] != 200]
sonuc('yönetici sayfaları açılıyor', not kotu, kotu)

# ------------------------------------------------------------------ 3. parsel
print('== Parsel (M1)')
ad = 'Test parseli'
kod, yon, _ = istek(mehmet, 'parsel_ekle.php', {'ad': ad, 'il': 'Konya', 'ilce': 'Çumra', 'sinir_geojson': SINIR})
yeni = re.search(r'id=(\d+)', yon or '')
pid = int(yeni.group(1)) if yeni else None
sonuc('yeni parsel kaydedilir ve toprak ekranına gidilir', kod == 302 and 'detay-toprak.php?id=' in (yon or ''), (kod, yon))
try:
    if pid is None:
        raise SystemExit('Parsel eklenemedi; sonraki testler yapılamaz.')
    kod, yon, _ = istek(mehmet, 'parsel_ekle.php', {'ad': ad, 'il': 'Konya', 'ilce': 'Çumra', 'sinir_geojson': SINIR})
    sonuc('aynı adlı parsel reddedilir', 'hata=var' in (yon or ''), yon)
    kod, yon, _ = istek(mehmet, 'parsel_ekle.php', {'ad': 'Bozuk', 'sinir_geojson': '{"type":"Point"}'})
    sonuc('geçersiz sınır reddedilir', 'hata=sinir' in (yon or ''), yon)
    kod, yon, _ = istek(mehmet, 'parsel_ekle.php', {'ad': '', 'sinir_geojson': SINIR})
    sonuc('boş parsel adı reddedilir', 'hata=ad' in (yon or ''), yon)
    _, _, h = istek(mehmet, 'panel.php')
    sonuc('alan sunucuda hesaplanır (108,8 dönüm)', '108,8' in duz(h))

    # ---------------------------------------------------------------- 4. toprak
    print('== Toprak ve öneri (M2)')
    olcum = {'parsel_id': pid, 'yontem': 'Laboratuvar', 'olcum_tarihi': '2026-12-14', 'ph': '15', 'nem': '22', 'tuz': 'Düşük', 'fosfor': 'Orta'}
    _, yon, _ = istek(mehmet, 'toprak_ekle.php', olcum)
    sonuc('pH 15 reddedilir', 'hata=ph' in (yon or ''), yon)
    olcum['ph'] = '6,4'
    _, yon, _ = istek(mehmet, 'toprak_ekle.php', olcum)
    sonuc('pH 6,4 kaydedilir', 'tamam=1' in (yon or ''), yon)
    olcum['olcum_tarihi'] = '2099-01-01'
    _, yon, _ = istek(mehmet, 'toprak_ekle.php', olcum)
    sonuc('gelecek tarihli ölçüm reddedilir', 'hata=tarih' in (yon or ''), yon)
    _, _, h = istek(mehmet, f'parsel_raporu.php?id={pid}')
    t = duz(h)
    sonuc('ürün puanı: Buğday %100, Arpa %70 (pH 6,4 → −30)', re.search(r'Buğday %100', t) and re.search(r'Arpa %70', t), None)
    with open(__file__.replace('uctan_uca_testi.py', '../ornek_raporlar/1_uygun_toprak.csv'), 'rb') as f:
        csv_uygun = f.read()
    with open(__file__.replace('uctan_uca_testi.py', '../ornek_raporlar/5_hatali_rapor.csv'), 'rb') as f:
        csv_hatali = f.read()
    kod, yon, _ = dosya_gonder(mehmet, 'toprak_yukle.php', {'parsel_id': pid, 'islem': 'oku'}, 'a.csv', csv_hatali)
    _, _, h = istek(mehmet, f'detay-toprak.php?id={pid}')
    sonuc('hatalı toprak CSV\'si kaydedilemez diye reddedilir', 'Dosya kaydedilemez' in duz(h))
    dosya_gonder(mehmet, 'toprak_yukle.php', {'parsel_id': pid, 'islem': 'oku'}, 'a.csv', csv_uygun)
    _, _, h = istek(mehmet, f'detay-toprak.php?id={pid}')
    sonuc('uygun CSV önce ön izlemede gösterilir', 'Önizleme' in duz(h) and 'Onayla ve kaydet' in duz(h))
    _, yon, _ = istek(mehmet, 'toprak_yukle.php', {'parsel_id': pid, 'islem': 'kaydet'})
    sonuc('ön izleme onaylanınca kaydedilir', 'rapor=tamam' in (yon or ''), yon)

    # ---------------------------------------------------------------- 5. ekim, gider, hasat
    print('== Ekim, gider, hasat, kâr (M3)')
    _, _, h = istek(mehmet, f'ekim.php?id={pid}')
    bugday = re.search(r'<option value="(\d+)">Buğday</option>', h)
    urun = bugday.group(1) if bugday else '1'
    ekim = {'parsel_id': pid, 'urun_id': urun, 'sezon_yil': '2026', 'ekim_tarihi': '2026-10-15', 'durum': 'Ekildi'}
    _, yon, _ = istek(mehmet, 'ekim_ekle.php', ekim)
    sonuc('ekim kaydedilir', 'tamam=1' in (yon or ''), yon)
    _, yon, _ = istek(mehmet, 'ekim_ekle.php', ekim)
    sonuc('aynı parsel, ürün, sezon ikinci kez eklenmez', 'hata=var' in (yon or ''), yon)
    _, yon, _ = istek(mehmet, 'ekim_ekle.php', dict(ekim, sezon_yil='1999'))
    sonuc('geçersiz sezon reddedilir', 'hata=sezon' in (yon or ''), yon)
    _, _, h = istek(mehmet, f'ekim.php?id={pid}')
    eid = re.search(r'name="ekim_id"[^>]*>\s*<option value="(\d+)"', h)   # hasat formundaki ekim listesi
    eid = eid.group(1) if eid else None
    sonuc('ekim listede görünür', eid is not None)

    gider = {'ekim_id': eid}
    gider.update({f'gider[{i}]': '500' for i in range(1, 7)})
    _, yon, _ = istek(mehmet, 'gider_kaydet.php', dict(gider, **{'gider[1]': '-5'}))
    sonuc('negatif gider reddedilir', 'hata=1' in (yon or ''), yon)
    _, _, h = istek(mehmet, f'maliyet.php?id={pid}&ekim={eid}')
    sonuc('reddedilen giderden hiçbiri kaydedilmez', 'gider girilmedi' in duz(h))
    _, yon, _ = istek(mehmet, 'gider_kaydet.php', gider)
    sonuc('altı gider kalemi kaydedilir', 'tamam=1' in (yon or ''), yon)
    _, _, csv_metin = istek(mehmet, f'raporlar.php?id={pid}&parsel={pid}&csv=1')
    sonuc('toplam gider 326.400 TL (6 × 500 × 108,8 dönüm)', '326400,00' in csv_metin, csv_metin[:200])
    sonuc('tahmini kâr hesaplanır (145.737,60 TL)', '145737,60' in csv_metin, csv_metin[:300])
    _, yon, _ = istek(mehmet, 'hasat_ekle.php', {'ekim_id': eid, 'hasat_tarihi': '2099-01-01', 'miktar_kg': '30000', 'satis_fiyati': '17'})
    sonuc('gelecek tarihli hasat reddedilir', 'hasat_hata=tarih' in (yon or ''), yon)
    _, yon, _ = istek(mehmet, 'hasat_ekle.php', {'ekim_id': eid, 'hasat_tarihi': '2026-12-14', 'miktar_kg': '30000', 'satis_fiyati': '17'})
    sonuc('hasat kaydedilir', 'hasat_tamam=1' in (yon or ''), yon)
    _, yon, _ = istek(mehmet, 'hasat_ekle.php', {'ekim_id': eid, 'hasat_tarihi': '2026-12-14', 'miktar_kg': '1', 'satis_fiyati': '1'})
    sonuc('aynı ekime ikinci hasat girilemez', 'hasat_hata=' in (yon or ''), yon)
    _, _, csv_metin = istek(mehmet, f'raporlar.php?id={pid}&parsel={pid}&csv=1')
    sonuc('tetikleyici ekimi "Hasat edildi" yapar', 'Hasat edildi' in csv_metin, csv_metin[:300])
    sonuc('gerçekleşen kâr 183.600 TL (30.000 kg × 17 − gider)', '183600,00' in csv_metin, csv_metin[:300])
    sonuc('CSV Excel için BOM ile başlar', csv_metin.startswith('﻿'))
    _, _, h = istek(mehmet, f'raporlar.php?id={pid}')
    sonuc('rapor sayfası açılır, "Sezon gider–kâr raporu" görünür', 'Sezon gider–kâr raporu' in duz(h))

    # ---------------------------------------------------------------- 6. paylaşım ve yetki
    print('== Paylaşım, danışman, yetki (M4)')
    sonuc('paylaşılmadan önce danışman parseli açamaz (403)', istek(zeynep, f'danisman.php?id={pid}')[0] == 403)
    sonuc('paylaşılmadan önce danışman not ekleyemez (403)', istek(zeynep, 'not_ekle.php', {'parsel_id': pid, 'metin': 'x'})[0] == 403)
    _, yon, _ = istek(mehmet, 'paylas.php', {'parsel_id': pid, 'eposta': 'ali@ornek.com'})
    sonuc('çiftçi e-postasıyla paylaşım reddedilir', 'paylasim=yok' in (yon or ''), yon)
    _, yon, _ = istek(mehmet, 'paylas.php', {'parsel_id': pid, 'eposta': 'zeynep.danisman@ornek.com'})
    sonuc('danışmanla paylaşılır', 'paylasim=tamam' in (yon or ''), yon)
    _, yon, _ = istek(mehmet, 'paylas.php', {'parsel_id': pid, 'eposta': 'zeynep.danisman@ornek.com'})
    sonuc('aynı danışmanla ikinci paylaşım reddedilir', 'paylasim=zaten' in (yon or ''), yon)
    sonuc('paylaşılan parsel danışmanda açılır', istek(zeynep, f'danisman.php?id={pid}')[0] == 200)
    _, yon, _ = istek(zeynep, 'not_ekle.php', {'parsel_id': pid, 'metin': 'Deneme notu'})
    sonuc('danışman not ekler', yon and f'danisman.php?id={pid}' in yon, yon)
    _, _, h = istek(zeynep, f'danisman.php?id={pid}')
    sonuc('not danışman ekranında görünür', 'Deneme notu' in duz(h))
    _, yon, _ = istek(zeynep, 'not_ekle.php', {'parsel_id': pid, 'metin': '  '})
    sonuc('boş not reddedilir', 'hata=1' in (yon or ''), yon)
    sonuc('başka çiftçi bu parselin ekranını açamaz (ana sayfaya döner)', 'panel.php' in (istek(ali, f'ekim.php?id={pid}')[1] or ''))
    sonuc('başka çiftçi bu parseli silemez (404)', istek(ali, 'parsel_sil.php', {'parsel_id': pid})[0] == 404)
    sonuc('paylaşımı çiftçi kaldırır',
          'paylasim=kaldirildi' in (istek(mehmet, 'paylas.php', {'parsel_id': pid, 'paylasim_id': re.search(r'name="paylasim_id" value="(\d+)"', istek(mehmet, f'raporlar.php?id={pid}')[2]).group(1), 'islem': 'kaldir'})[1] or ''))
    sonuc('kaldırılınca danışman parseli yine açamaz (403)', istek(zeynep, f'danisman.php?id={pid}')[0] == 403)

    # ---------------------------------------------------------------- 7. yönetici
    print('== Yönetici')
    _, _, h = istek(admin, 'yonetim.php')
    ali_id = None
    for satir in h.split('<tr>'):                      # her tablo satırına ayrı bak
        if 'ali@ornek.com' in satir:
            m = re.search(r'name="kullanici_id" value="(\d+)"', satir)
            ali_id = m.group(1) if m else None
    if ali_id:
        istek(admin, 'yonetim.php', {'kullanici_id': ali_id, 'aktif': '0'})
        yeni_ali = giris('ali@ornek.com')
        sonuc('kapatılan hesap giriş yapamaz', istek(yeni_ali, 'panel.php')[0] in (302,), istek(yeni_ali, 'panel.php')[:2])
        sonuc('kapatılan hesabın açık oturumu bir sonraki istekte kapanır', istek(ali, 'panel.php')[0] == 302)
        istek(admin, 'yonetim.php', {'kullanici_id': ali_id, 'aktif': '1'})
        sonuc('hesap yeniden açılınca giriş yapılır', istek(giris('ali@ornek.com'), 'panel.php')[0] == 200)
    else:
        sonuc('yönetici hesap kapatma bulundu', False, 'kullanıcı satırı okunamadı')
    kod, yon, _ = istek(admin, 'yonetim.php', {'kullanici_id': '4', 'aktif': '0'})
    sonuc('yönetici hesabı kapatılamaz', 'tamam=1' not in (yon or ''), yon)

    # ---------------------------------------------------------------- 8. güvenlik
    print('== Güvenlik')
    sunucu_basligi = urllib.request.urlopen(PHP + 'index.php', timeout=30).headers.get('Server', '')
    apache = 'Apache' in sunucu_basligi    # php -S (yerleşik sunucu) .htaccess kurallarını uygulamaz
    for yol, aciklama in [('veritabani/akilli_tarim_v1.db', 'veritabanı dosyası'), ('veritabani/schema_v1.sql', 'şema dosyası'),
                          ('python/ndvi_cek.py', 'Python betiği'), ('php/php.ini', 'php.ini')]:
        k = istek(yeni_oturum(), TABAN + '/' + yol)[0]
        if apache:
            sonuc(f'{aciklama} tarayıcıdan indirilemez', k in (403, 404), f'durum {k}')
        elif k not in (403, 404):
            print(f'UYARI {aciklama} tarayıcıdan indirilebiliyor (php -S sunucusunda beklenir; WAMP/Apache\'de .htaccess bunu engeller)')
    k, _, h = istek(yeni_oturum(), 'wamp_kontrol.php')
    sonuc('wamp_kontrol.php açılır ve parola içermez', k == 200 and 'parola_hash' not in h)

    # çıkış
    kod, yon, _ = istek(mehmet, 'cikis.php', {})
    sonuc('çıkış oturumu kapatır', kod == 302 and istek(mehmet, 'panel.php')[0] == 302)
finally:
    # test parselini sil (ekim, ölçüm, paylaşım zincirleme silinir)
    if pid:
        o = giris('mehmet@ornek.com')
        k = istek(o, 'parsel_sil.php', {'parsel_id': pid})[0]
        sonuc('test parseli temizlendi (CASCADE ile bağlı kayıtlar da silindi)', k == 302, k)

print()
print(f'{sayac} kontrol: ' + ('Tüm testler geçti.' if basarisiz == 0 else f'{basarisiz} test başarısız.'))
sys.exit(0 if basarisiz == 0 else 1)
