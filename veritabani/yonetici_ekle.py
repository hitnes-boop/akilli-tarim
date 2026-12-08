# Var olan veritabanına 'Yönetici' rolünü ve demo yönetici hesabını ekler.
# Kullanım: python yonetici_ekle.py [veritabani.db ...]   (tekrar çalıştırmak zararsızdır)
import hashlib, os, secrets, sqlite3, sys

HERE = os.path.dirname(os.path.abspath(__file__))
ESKI = "CHECK (rol IN ('Çiftçi','Danışman'))"
YENI = "CHECK (rol IN ('Çiftçi','Danışman','Yönetici'))"

for yol in sys.argv[1:] or [os.path.join(HERE, 'akilli_tarim_v1.db'), os.path.join(HERE, 'demo_temiz.db')]:
    d = sqlite3.connect(yol, isolation_level=None)
    sql = d.execute("SELECT sql FROM sqlite_master WHERE name = 'KULLANICI'").fetchone()[0]
    if ESKI in sql:
        # SQLite CHECK kısıtını değiştiremez: tablo yeniden kurulur
        d.execute('PRAGMA foreign_keys = OFF')
        d.execute('PRAGMA legacy_alter_table = ON')
        ek = [r[0] for r in d.execute("SELECT sql FROM sqlite_master WHERE tbl_name = 'KULLANICI' AND type IN ('index','trigger') AND sql IS NOT NULL")]
        d.execute('BEGIN')
        d.execute(sql.replace(ESKI, YENI).replace('KULLANICI', 'KULLANICI_YENI', 1))
        d.execute('INSERT INTO KULLANICI_YENI SELECT * FROM KULLANICI')
        d.execute('DROP TABLE KULLANICI')
        d.execute('ALTER TABLE KULLANICI_YENI RENAME TO KULLANICI')
        for s in ek:
            d.execute(s)
        assert not d.execute('PRAGMA foreign_key_check').fetchall()
        d.execute('COMMIT')
    if not d.execute("SELECT 1 FROM KULLANICI WHERE email = 'admin@ornek.com'").fetchone():
        tuz = secrets.token_hex(16)
        ozet = hashlib.pbkdf2_hmac('sha256', b'1234', tuz.encode(), 100000).hex()
        d.execute("INSERT INTO KULLANICI (ad, email, parola_tuz, parola_hash, rol) VALUES ('Sistem Yöneticisi', 'admin@ornek.com', ?, ?, 'Yönetici')", (tuz, ozet))
    print(os.path.basename(yol), d.execute('SELECT rol, COUNT(*) FROM KULLANICI GROUP BY rol').fetchall(),
          d.execute('PRAGMA integrity_check').fetchone()[0])
    d.close()
