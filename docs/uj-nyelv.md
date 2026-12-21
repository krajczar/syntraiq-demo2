# Új nyelv felvétele — fordítói útmutató

A Syntraiq Demo 2.0 felülete nyelvi fájlokból honosítható. Új nyelv
felvételéhez **nem kell programozó**: a fordítás szövegfájlokban készül,
a rendszer magától felismeri az új nyelvet.

Bizonyíték: a német nyelv (2026-12-21) így került be — `lang/de/`
könyvtár 14 fájllal, mind a 348 kulccsal, plusz egy formátumsor a
`src/Format.php`-ban (dátum- és számformátum). A belépőoldali
nyelvválasztóban, a felhasználói alapértelmezett nyelvnél és a
szervezeti beállításban a Deutsch automatikusan megjelent.

Ugyanígy került be a koreai nyelv is (2026-12-21): `lang/ko/`
könyvtár 20 fájllal, mind az 533 kulccsal, nyelvnév-kulcsok
(`한국어`) a négy nyelvben, egy formátumsor a `src/Format.php`-ban
(koreai rövid dátum: `2026. 12. 21. 14:30`, szám: `1,234.56`), és
a többesszám-szabály koreai ága a `src/I18n.php`-ban (koreaiul
nincs többes alak, egy forma). A 한국어 a belépőoldali
választóban, a felhasználói alapértelmezett nyelvnél és a
szervezeti beállításban automatikusan megjelent.

## Lépések

1. **Másold le egy meglévő nyelv könyvtárát**, pl. `lang/en/` →
   `lang/de/` (a könyvtár neve a kétbetűs nyelvkód: hu, en, de, sk, ro…).
2. **Fordítsd le a szövegeket** minden fájlban. Csak az idézőjelek
   közötti, `=>` utáni szöveget módosítsd; a kulcs (bal oldal) marad.
3. **A nyelv nevét** add hozzá minden nyelvhez három kulcsban, hogy a
   választókban megjelenjen:
   - `auth.login.language_name.<kód>` (lang/*/auth.php)
   - `users.language.<kód>` (lang/*/users.php)
   - `settings.language.<kód>` (lang/*/settings.php)

   A nyelv nevét a saját nyelvén írd (Magyar, English, Deutsch, 한국어).
4. **Ellenőrizd** a lefedettséget:

   ```
   php tools/check-lang.php
   ```

   Ez minden nyelvre kiírja a kulcsszámot, és hibára bukik, ha egy
   kulcs hiányzik vagy a paraméterek eltérnek.
5. **Formátumok** (programozói, egy sor): a `src/Format.php`
   `FORMATS` táblájába kerül a nyelv dátumformátuma és számformátuma
   (ezres- és tizedeselválasztó). Ha a nyelv többesszám-szabálya eltér
   az one/other mintától, a `src/I18n.php` `pluralForm()` függvényében
   kell megadni.

## Kulcsok és paraméterek

- Kulcsforma: `modul.terulet.elem`, pl. `machines.list.title`.
  A kulcsot soha ne fordítsd és ne nevezd át.
- Paraméterek névvel, kapcsos zárójelben: `'Üdv, {name}!'`.
  A paraméter nevét változatlanul hagyd, a sorrend a mondatban
  szabadon változhat.
- Többes szám: egyes kulcsok értéke tömb `one`/`other` alakokkal.
  A `{count}` paraméter dönti el, melyik jelenik meg:

  ```php
  'machines.count' => [
      'one' => '{count} Maschine',
      'other' => '{count} Maschinen',
  ],
  ```

  Magyarul csak az `other` alak használatos.
- Üzemi törzsadatok (termék-, szerszám- és gépnevek, CAPA-címek)
  nem a nyelvi fájlokban vannak, azok nem fordítódnak.

## Hiányzó fordítás

Ha egy kulcs hiányzik az új nyelvből, a felületen az angol szöveg
jelenik meg (tartaléknyelv), és a hiány naplózódik
(`storage/logs/missing-lang.log`). Így részleges fordítással is
elindítható egy nyelv, a hiányok listája a naplóból és a
`check-lang.php` kimenetéből látszik. Kiadás előtt a cél a teljes
lefedettség: a check-lang minden nyelvre azonos kulcsszámot mutasson.

## Biztonság

A nyelvi fájl futtatható PHP-kód. Csak megbízható forrásból származó
fordítás kerülhet éles környezetbe; külső fordítótól érkező fájlt
átnézés nélkül nem szabad telepíteni. Fordításkor csak a szövegek
változzanak, más kód ne kerüljön a fájlba.
