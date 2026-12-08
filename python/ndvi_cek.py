"""Parsel için Sentinel-2 görüntülerinden ortalama NDVI hesaplar ve NDVI_OLCUM tablosuna yazar.

Kaynak: Earth Search (Element 84) STAC kataloğu, Sentinel-2 L2A.
Kullanım:  python ndvi_cek.py <veritabani.db> <parsel_id>
Gerekli:   pip install rasterio numpy requests
Çıktı:     tek satır JSON  {"tamam": true, "yazilan": 3, "son": "2026-12-01", "ndvi": 0.21}
"""
import json
import sqlite3
import sys
import time
from datetime import date, timedelta

import numpy as np
import rasterio
import requests
from rasterio.features import geometry_mask
from rasterio.warp import transform_geom
from rasterio.windows import Window, from_bounds

KATALOG = "https://earth-search.aws.element84.com/v1/search"
GUN_ARALIGI = 120          # son kaç güne bakılacak
EN_COK_GORUNTU = 4         # kaç farklı tarih kaydedilecek
SURE_SINIRI = 70           # saniye
BULUT_SINIFLARI = [0, 1, 3, 8, 9, 10, 11]   # SCL: veri yok, bozuk, gölge, bulut, sirrus, kar


def cikti(**veri):
    print(json.dumps(veri, ensure_ascii=True))
    sys.exit(0 if veri.get("tamam") else 1)


def goruntu_ara(geometri):
    bitis = date.today()
    govde = {
        "collections": ["sentinel-2-l2a"],
        "intersects": geometri,
        "datetime": f"{bitis - timedelta(days=GUN_ARALIGI)}T00:00:00Z/{bitis}T23:59:59Z",
        "query": {"eo:cloud_cover": {"lt": 40}},
        "sortby": [{"field": "properties.datetime", "direction": "desc"}],
        "limit": 20,
    }
    r = requests.post(KATALOG, json=govde, timeout=20)
    r.raise_for_status()
    return r.json().get("features", [])


def pencere_oku(adres, geometri, sekil=None):
    """Parselin sınırlayıcı kutusunu okur; (dizi, parsel_içi_maskesi) döndürür."""
    with rasterio.open(adres) as src:
        yerel = transform_geom("EPSG:4326", src.crs, geometri)
        xs = [n[0] for n in yerel["coordinates"][0]]
        ys = [n[1] for n in yerel["coordinates"][0]]
        w = from_bounds(min(xs), min(ys), max(xs), max(ys), src.transform)
        w = Window(int(w.col_off), int(w.row_off), max(1, int(round(w.width))), max(1, int(round(w.height))))
        veri = src.read(1, window=w, boundless=True, fill_value=0, out_shape=sekil,
                        resampling=rasterio.enums.Resampling.nearest)
        if sekil is not None:
            return veri, None
        ic = geometry_mask([yerel], out_shape=veri.shape, transform=src.window_transform(w),
                           invert=True, all_touched=True)
        return veri, ic


def goruntu_ndvi(oge, geometri):
    """(ortalama_ndvi, parsel içi bulut yüzdesi) ya da None."""
    v = oge["assets"]
    kirmizi, ic = pencere_oku(v["red"]["href"], geometri)
    yakin, _ = pencere_oku(v["nir"]["href"], geometri, sekil=kirmizi.shape)
    sinif, _ = pencere_oku(v["scl"]["href"], geometri, sekil=kirmizi.shape)

    toplam = int(ic.sum())
    if toplam == 0:
        return None
    gecerli = ic & ~np.isin(sinif, BULUT_SINIFLARI) & (kirmizi > 0) & (yakin > 0)
    bulut = 100.0 * (1 - gecerli.sum() / toplam)
    if gecerli.sum() == 0 or bulut > 60:
        return None

    # Yansıma = DN * ölçek + kayma. Earth Search kaymayı uygulamışsa tekrar uygulanmaz.
    bant = (v["red"].get("raster:bands") or [{}])[0]
    olcek = bant.get("scale", 0.0001)
    kayma = 0.0 if oge["properties"].get("earthsearch:boa_offset_applied") else bant.get("offset", 0.0)
    r = np.clip(kirmizi[gecerli].astype("float64") * olcek + kayma, 0, None)
    n = np.clip(yakin[gecerli].astype("float64") * olcek + kayma, 0, None)
    payda = n + r
    iyi = payda > 0
    if not iyi.any():
        return None
    ndvi = float(np.mean((n[iyi] - r[iyi]) / payda[iyi]))
    return max(-1.0, min(1.0, ndvi)), bulut


def main():
    if len(sys.argv) != 3 or not sys.argv[2].isdigit():
        cikti(tamam=False, hata="kullanim")
    db = sqlite3.connect(sys.argv[1], timeout=10)
    db.execute("PRAGMA foreign_keys = ON")
    parsel_id = int(sys.argv[2])
    satir = db.execute("SELECT sinir_geojson FROM PARSEL WHERE parsel_id = ?", (parsel_id,)).fetchone()
    kaynak = db.execute("SELECT kaynak_id FROM KAYNAK WHERE tur = 'Uydu' ORDER BY kaynak_id LIMIT 1").fetchone()
    if not satir or not kaynak:
        cikti(tamam=False, hata="parsel")
    geometri = json.loads(satir[0])
    if geometri.get("type") == "Feature":
        geometri = geometri["geometry"]

    basla = time.time()
    sonuclar = {}
    try:
        with rasterio.Env(AWS_NO_SIGN_REQUEST="YES", GDAL_HTTP_TIMEOUT="15",
                          GDAL_DISABLE_READDIR_ON_OPEN="EMPTY_DIR"):
            for oge in goruntu_ara(geometri):
                if len(sonuclar) >= EN_COK_GORUNTU or time.time() - basla > SURE_SINIRI:
                    break
                gun = oge["properties"]["datetime"][:10]
                if gun in sonuclar:
                    continue
                try:
                    s = goruntu_ndvi(oge, geometri)
                except Exception as e:          # tek görüntü bozuksa diğerine geç
                    print(f"goruntu atlandi {gun}: {e}", file=sys.stderr)
                    continue
                if s:
                    sonuclar[gun] = s
    except requests.RequestException as e:
        print(e, file=sys.stderr)

    if not sonuclar:
        db.execute("UPDATE KAYNAK SET durum = 'Erişilemiyor' WHERE kaynak_id = ?", (kaynak[0],))
        db.commit()
        cikti(tamam=False, hata="veri_yok")

    for gun, (ndvi, bulut) in sonuclar.items():
        db.execute("INSERT OR REPLACE INTO NDVI_OLCUM (parsel_id, kaynak_id, goruntu_tarihi, ort_ndvi, bulut_orani) "
                   "VALUES (?, ?, ?, ?, ?)", (parsel_id, kaynak[0], gun, round(ndvi, 4), round(bulut, 2)))
    db.execute("UPDATE KAYNAK SET durum = 'Çalışıyor', son_basari = date('now','localtime') WHERE kaynak_id = ?", (kaynak[0],))
    db.commit()
    son = max(sonuclar)
    cikti(tamam=True, yazilan=len(sonuclar), son=son, ndvi=round(sonuclar[son][0], 3))


if __name__ == "__main__":
    main()
