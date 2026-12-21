# Syntraiq Demo 2.0

Nyelvi fájlokból honosítható, modern felületű Syntraiq MES bemutató rendszer.
Külön projekt: az éles MES 1.0-tól független, saját környezetben fut
(https://demo2.syntraiq.eu).

## Stack

Natív PHP (8.4), MariaDB, nginx + PHP-FPM, Vanilla JS. Keretrendszer nélkül.

## Nyelvi alrendszer

- Nyelvi fájlok: `lang/<nyelv>/<modul>.php` — PHP tömböt adnak vissza.
- Kulcsforma: `modul.terulet.elem` (pl. `machines.list.title`).
- Tartaléknyelv: angol; hiányzó kulcs naplózódik
  (`storage/logs/missing-lang.log`).
- Paraméterezés névvel: `t('orders.remaining', ['count' => 5])`,
  többes szám nyelvenkénti szabállyal.
- Új nyelv: `lang/<uj-nyelv>/` könyvtár ugyanazokkal a fájlokkal és
  kulcsokkal; a rendszer magától felismeri (belépőoldali választó,
  felhasználói és szervezeti alapértelmezett nyelv). Egyetlen kódbeli
  érintési pont a dátum-/számformátum sora a `src/Format.php`-ban,
  és szükség esetén a többesszám-szabály a `src/I18n.php`-ban.
  Részletek és bizonyíték (német nyelv, 2026-12-21; koreai nyelv,
  2026-12-21, mind a 533 kulccsal): `docs/uj-nyelv.md`.
- Ellenőrzés: `php tools/check-lang.php` (hiányzó kulcsnál hibára bukik).

### Nyelvválasztás szabálya

Nyelvet **csak belépéskor** lehet választani; bejelentkezve a felületen
nincs nyelvváltó, és a `?lang=` paraméter sem vált nyelvet.

- A belépőoldali választó alapértéke **„Alapértelmezett”**: ilyenkor a
  felhasználóhoz rögzített alapértelmezett nyelv (`users.language`,
  felhasználó felvételekor állítható) lesz a munkamenet nyelve.
- Ha a felhasználó a belépőoldalon nyelvet választ (Magyar/English/Deutsch/한국어),
  az felülírja az alapértelmezettet, és a belépőoldal is azon a nyelven
  jelenik meg.
- „Alapértelmezett” esetén a belépőoldal a böngésző nyelvén jelenik meg
  (ennek hiányában magyarul), mert a felhasználó nyelve csak belépéskor
  derül ki.
- A választott nyelv a munkamenetben rögzül, kilépésig nem változik.

**Biztonság:** a nyelvi fájl futtatható kód, ezért csak megbízható
forrásból származó fordítás kerülhet bele; külső fordítást átnézés nélkül
nem szabad élesíteni.

## Telepítés

1. `config.example.php` másolása `config.php` néven, DB adatok kitöltése.
2. `composer install` — mPDF a PDF-generáláshoz (a `vendor/` nem kerül
   repóba). Koreai PDF-hez rendszer-betűtípus kell: `fonts-nanum`
   csomag (Nanum Gothic, `/usr/share/fonts/truetype/nanum/`).
3. `php tools/seed.php` — adatbázis és mintaadat létrehozása
   (visszaállítás is ezzel történik; a táblákat újralétrehozza).
4. Webroot: `public/`.

## Demó belépés

`demo` / `demo`, vagy szerepkör-választás egy kattintással a belépőoldalon.
A demó nem kapcsolódik éles rendszerhez, külső küldés nincs.

## Állapot

Kész modulok (mind HU/EN/DE/KO nyelvi fájlokkal, közös komponensekkel):
vezérlőpult, gépek, szerszámok, termékek, rendelések, gyártótér,
minőség (mérések, SPC, selejt-Pareto, CAPA), karbantartás,
riportok (gépenkénti OEE, állásidő-okok, honosított CSV export),
felhasználók (alapértelmezett nyelv mezővel), beállítások,
súgók a fő képernyőkhöz.

ERP modulok (második kör, 2026-12-21): ERP áttekintő (készletérték,
nyitott beszerzés/értékesítés, minimum alatt lévő cikkek), partnerek
(vevő/beszállító), cikkek és készlet (raktárankénti készlet, minimum
jelölés, készletmozgások), raktárak, beszerzés, értékesítés
(gyártási rendeléshez kapcsolva). A mintaadat koherens: a cikkek a
termékek anyagához, a késztermékek a termékekhez, az értékesítési
rendelések a gyártási rendelésekhez kapcsolódnak.

PDF és e-mail honosítás (Fázis 4, 2026-12-21): műszakjelentés,
minőségi tanúsítvány és OEE riport PDF-ben (mPDF), letölthetők a
riportok / minőség / gyártótér képernyőről, a munkamenet nyelvén
(HU/EN/DE/KO, koreaiul Nanum Gothic betűtípussal). E-mail sablonok
(Andon-eszkaláció, karbantartási esedékesség, napi összefoglaló)
nyelvi kulcsból (`lang/<nyelv>/emails.php`), előnézettel az
Értesítések oldalon. Valódi e-mail küldés nincs: a küldés demóban
szimulált, és a `storage/logs/mail.log` fájlba naplózódik.
