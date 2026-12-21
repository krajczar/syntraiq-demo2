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
  kulcsokkal — kódmódosítás nem kell.
- Ellenőrzés: `php tools/check-lang.php` (hiányzó kulcsnál hibára bukik).

### Nyelvválasztás szabálya

Nyelvet **csak belépéskor** lehet választani; bejelentkezve a felületen
nincs nyelvváltó, és a `?lang=` paraméter sem vált nyelvet.

- A belépőoldali választó alapértéke **„Alapértelmezett”**: ilyenkor a
  felhasználóhoz rögzített alapértelmezett nyelv (`users.language`,
  felhasználó felvételekor állítható) lesz a munkamenet nyelve.
- Ha a felhasználó a belépőoldalon nyelvet választ (Magyar/English),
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
2. `php tools/seed.php` — adatbázis és mintaadat létrehozása
   (visszaállítás is ezzel történik; a táblákat újralétrehozza).
3. Webroot: `public/`.

## Demó belépés

`demo` / `demo`, vagy szerepkör-választás egy kattintással a belépőoldalon.
A demó nem kapcsolódik éles rendszerhez, külső küldés nincs.

## Állapot

Kész modulok (mind HU/EN nyelvi fájlokkal, közös komponensekkel):
vezérlőpult, gépek, szerszámok, termékek, rendelések, gyártótér,
minőség (mérések, SPC, selejt-Pareto, CAPA), karbantartás,
riportok (gépenkénti OEE, állásidő-okok, honosított CSV export),
felhasználók (alapértelmezett nyelv mezővel), beállítások,
súgók a fő képernyőkhöz. Az ERP modulok később, második körben készülnek.
