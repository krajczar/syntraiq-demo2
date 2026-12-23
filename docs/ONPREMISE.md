# Syntraiq on-premise telepítés

A Syntraiq saját szerveren, a gyár hálózatán belül is futtatható.
Két út van: **Docker** (ajánlott, minden egy csomagban) és **natív**
telepítés (meglévő PHP + MariaDB + nginx környezetbe).

## Rendszer-mód: demo vagy live

A rendszer két módban működhet; a mód a `settings` tábla `app_mode`
kulcsában él, alapértelmezése a biztonságos **demo**:

- **Demo**: mintaadatok, a belépőoldalon demó előkitöltés és
  szerepkör-gombok, „Demo 2.0” feliratok.
- **Live (éles)**: üres törzsadatok, nincs demó belépés és
  szerepkör-gomb (szerveroldalon is tiltva), éles feliratok a
  felületen, a PDF-ekben és az értesítéseknél.

Módot váltani csak a **jenci szuperadmin** tud, a Beállítások oldal
veszélyzónájában vagy parancssorból (lásd „Nullázás” lent). A mód
puszta átállítása nem töröl adatot: éles induláshoz a nullázó való,
amely a demó felhasználókat és tokeneket is eltávolítja.

## Követelmények

Docker esetén:

- Docker Engine + Compose plugin (Linux szerver vagy virtuális gép).
- Kb. 2 GB RAM, 10 GB szabad lemez (mentésekkel együtt több).
- A kép építéséhez internet kell (alapképek, Composer csomagok);
  futás közben a rendszer nem igényel internetet (lásd „Offline”).

Natív telepítés esetén:

- PHP 8.1+ (ajánlott 8.3/8.4) kiterjesztésekkel: `pdo_mysql`,
  `mbstring`, `json`, `zip`, `gd`.
- MariaDB 10.6+ (vagy MySQL 8) `utf8mb4` karakterkészlettel.
- nginx + PHP-FPM (Apache is működik, de a mellékelt konfiguráció
  nginxre készült).
- Composer a PDF-generáló (mPDF) telepítéséhez.
- Koreai PDF-hez Nanum Gothic betűtípus (`fonts-nanum` csomag,
  `/usr/share/fonts/truetype/nanum/`).

## Docker telepítés

```bash
cp .env.example .env
# .env szerkesztése: erős DB_PASSWORD és DB_ROOT_PASSWORD,
# APP_MODE=live éles induláshoz, APP_MODE=demo bemutatóhoz.
docker compose up -d --build
```

- A felület a `http://<szerver>:8080` címen érhető el (`APP_PORT`).
- Első induláskor a telepítő automatikusan lefut: üres adatbázisba
  `APP_MODE` szerint sémát tölt (demo módban mintaadattal, live
  módban anélkül), és létrehozza a **jenci** szuperadmin fiókot.
- A jenci kezdeti jelszava a storage volume-ban van:
  `docker compose exec app cat storage/jenci-initial-password.txt`
  Első belépéskor kötelező a jelszócsere; utána a fájlt töröld:
  `docker compose exec app rm storage/jenci-initial-password.txt`
- Az `APP_MODE` csak az első telepítésre érvényes. Meglévő
  adatbázison a telepítő nem töröl és módot sem vált, akárhányszor
  indul újra a konténer.
- Adatok: `db-data` volume (adatbázis) és `app-storage` volume
  (mentések, feltöltések, naplók). Ezekről kell mentést készíteni.
- Az adatbázis kívülről nem érhető el; a webportot tűzfal/reverse
  proxy mögé tedd. HTTPS-hez saját reverse proxyt használj
  (pl. Caddy, nginx, Traefik), amely az `X-Forwarded-Proto: https`
  fejlécet állítja; a mellékelt nginx ezt figyelembe veszi, ezért a
  webport kívülről közvetlenül ne legyen elérhető.

## Natív telepítés

```bash
composer install --no-dev
php tools/install.php --mode=live \
    --db-host=127.0.0.1 --db-name=syntraiq --db-user=syntraiq \
    --db-password='...' --company='Cég Kft.'
```

A telepítő ellenőrzi a környezetet, `config.php`-t ír (0600),
létrehozza az adatbázist (ha van jogosultsága), sémát tölt és
létrehozza a jenci fiókot; a kezdeti jelszó alapból a
`storage/jenci-initial-password.txt` fájlba kerül (0600,
`--jenci-password-file` felülírja). Környezeti változók is
használhatók: `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`,
`DB_PASSWORD`, `APP_TIMEZONE`, `APP_MODE`, `APP_COMPANY`.

Webszerver:

- Dokumentumgyökér kizárólag a `public/` könyvtár legyen; a
  `config.php`, a `storage/` és a `tools/` webből ne legyen elérhető.
- A `storage/` könyvtárra (és alkönyvtáraira) a PHP-FPM
  felhasználójának írási jog kell.
- HTTPS erősen ajánlott; a munkamenet-cookie Secure jelzője HTTPS
  esetén automatikusan bekapcsol.

Mintaadatos bemutatóhoz `--mode=demo`; utólagos mintaadat-seed:
`php tools/seed.php` (figyelem: táblákat dob újra, a jenci fiókot is
törli; live módban `--force-demo` nélkül nem fut).

## Frissítés

1. **Mentés** (lásd lent) — frissítés előtt mindig.
2. Új kód: `git pull`, Docker esetén `docker compose up -d --build`,
   natív esetben `composer install --no-dev`.
3. Migrációk futtatása (idempotensek, többször is futtathatók):

   ```bash
   php tools/migrate-system.php
   php tools/migrate-industry.php
   # a kiadáshoz tartozó további tools/migrate-*.php fájlok
   ```

   Live módban a migrációk csak sémát hoznak létre, mintaadatot nem
   töltenek vissza.
4. Ellenőrzés: belépés, Beállítások oldalon a rendszer-mód
   (jenciként), egy PDF letöltése.

Dockerben a migráció: `docker compose exec app php tools/migrate-system.php`.

## Mentés és visszaállítás

Kézi mentés bármikor:

```bash
php tools/factory-reset.php --backup-only
# Docker: docker compose exec app php tools/factory-reset.php --backup-only
```

A mentés teljes SQL fájl (séma + adatok) a `storage/backups/`
könyvtárban, 0600 joggal. **Jelszó-hash-eket és gépi token-hash-eket
tartalmaz**, ezért érzékeny adatként kezeld, és másold ki a
szerverről (a volume önmagában nem mentés).

Visszaállítás MariaDB klienssel, leállított alkalmazás mellett:

```bash
mariadb -h <host> -u <user> -p <adatbázis> < syntraiq-backup-....sql
```

A mentés nem tartalmazza a `storage/uploads/` fájlait és a
`storage/machine-tokens.txt` nyers tokenlistáját; ezekről külön
készíts másolatot, ha szükség van rájuk. Ütemezett mentéshez a fenti
parancs cronból futtatható, a régi mentések rotálásával együtt.

## Nullázás és demo-visszaállítás

Csak a **jenci** szuperadmin végezheti el, kétféleképpen:

- Felületen: Beállítások → Veszélyzóna. Jelszó és gépelt megerősítés
  kell (`NULLÁZÁS`, illetve `DEMO VISSZAÁLLÍTÁS`). Más admin a
  veszélyzónát nem látja, és POSTolni sem tudja.
- Parancssorból:

  ```bash
  php tools/factory-reset.php --confirm=NULLAZAS
  php tools/factory-reset.php --restore-demo --confirm=DEMO
  ```

Mindkét művelet előtt automatikus SQL-mentés készül, amelynek útja a
művelet után megjelenik. Nullázáskor minden üzleti adat, felhasználó
(jenci kivételével), gépi token és feltöltött fájl törlődik, a mód
live lesz. Demo-visszaállításkor a mintaadatok töltődnek vissza, a
jenci fiók és a szervezeti beállítások megmaradnak, a mód demo lesz.
A `settings` és az auditnapló (`system_events`) mindkét műveletet
túléli; minden művelet audit eseményt hagy maga után.

## Offline működés és külső függőségek

Őszintén, mit igényel a rendszer kívülről:

- **Futás közben semmit.** Nincs külső API, CDN, webfont vagy
  telemetria-küldés; a felület rendszerbetűtípusokat használ. A gépi
  telemetria bejövő irányú (a gépek küldenek a rendszernek).
- **Telepítéskor/frissítéskor** internet kell a Docker alapképekhez
  és a Composer csomagokhoz (mPDF és függőségei), kivéve ha ezeket
  előre letöltöd és helyi registryből/tükörről szolgálod ki. A
  `vendor/` könyvtár előre is becsomagolható a telepítő csomagba.
- **E-mail küldés nincs bekötve**: az Értesítések oldal sablonokat
  mutat, a „küldés” mindkét módban szimulált és naplózott
  (`storage/logs/mail.log`). Valódi SMTP-integráció külön fejlesztés.
- **PDF**: mPDF könyvtár (vendor) + koreai szöveghez Nanum Gothic
  rendszer-betűtípus. Egyéb nyelvekhez a mPDF beágyazott betűtípusa
  elég.
- **HTTPS tanúsítvány**: a telepítés része nem; saját reverse proxy
  vagy belső CA szükséges hozzá.

## Hibaelhárítás

- Telepítő DB-hiba: ellenőrizd a `DB_*` értékeket és hogy a DB
  felhasználó elérheti-e a szervert (`bind-address`, jogosultságok).
- Üres oldal / 500: PHP hibanapló és `storage/logs/`; gyakori ok a
  `storage/` írási joga vagy hiányzó `vendor/` (composer install).
- Elfelejtett jenci jelszó: nincs önkiszolgáló visszaállítás;
  szerverhozzáféréssel új kezdeti jelszó állítható be az adatbázisban
  (a `users.password_hash` frissítésével és
  `must_change_password=1` beállításával).
