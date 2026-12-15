"""SoilGrids pH değerini her parsel için önbelleğe alır (servis kapalıyken yedek olur).
Kullanım: python toprak_onbellek_isit.py <db_yolu> [<db_yolu> ...]   (idempotent)"""
import sqlite3, sys, json, time, urllib.request
from datetime import datetime
for yol in sys.argv[1:]:
    c = sqlite3.connect(yol)
    kid = c.execute("SELECT kaynak_id FROM KAYNAK WHERE tur='Toprak' ORDER BY kaynak_id LIMIT 1").fetchone()[0]
    for pid, ad, gj in c.execute("SELECT parsel_id, ad, sinir_geojson FROM PARSEL").fetchall():
        g = json.loads(gj); g = g.get('geometry', g); h = g['coordinates'][0]
        lat = sum(p[1] for p in h) / len(h); lon = sum(p[0] for p in h) / len(h)
        url = f"https://rest.isric.org/soilgrids/v2.0/properties/query?lat={lat:.4f}&lon={lon:.4f}&property=phh2o&depth=0-5cm&depth=5-15cm&depth=15-30cm&value=mean"
        ph = None
        for _ in range(4):
            try:
                k = json.load(urllib.request.urlopen(url, timeout=30))['properties']['layers'][0]
                t = w = 0
                for d in k['depths']:
                    m = d['values']['mean']
                    if m is None: continue
                    q = d['range']['bottom_depth'] - d['range']['top_depth']; t += m * q; w += q
                if w: ph = round(t / w / k['unit_measure'].get('d_factor', 10), 1)
                break
            except Exception:
                time.sleep(2)
        if ph is None: print(yol[-30:], pid, ad, 'ALINAMADI'); continue
        c.execute("INSERT OR REPLACE INTO ONBELLEK (kaynak_id,parsel_id,anahtar,ham_json,cekilme_zamani) VALUES (?,?,?,?,?)",
                  (kid, pid, 'soilgrids-ph', json.dumps({'ph': ph}), datetime.now().strftime('%Y-%m-%d %H:%M:%S')))
        print(pid, ad, ph)
    c.commit()
