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

On-premise (saját szerveres) telepítés Dockerrel vagy natívan,
rendszer-mód (demo/live), nullázó, mentés/visszaállítás és offline
működés: **[docs/ONPREMISE.md](docs/ONPREMISE.md)**
(angolul: [docs/ONPREMISE.en.md](docs/ONPREMISE.en.md)).

Gyors demó telepítés:

1. `config.example.php` másolása `config.php` néven, DB adatok kitöltése
   (vagy `DB_HOST`/`DB_NAME`/`DB_USER`/`DB_PASSWORD` környezeti változók).
2. `composer install` — mPDF a PDF-generáláshoz (a `vendor/` nem kerül
   repóba). Koreai PDF-hez rendszer-betűtípus kell: `fonts-nanum`
   csomag (Nanum Gothic, `/usr/share/fonts/truetype/nanum/`).
3. `php tools/install.php --mode=demo` — séma, mintaadat és jenci
   szuperadmin létrehozása (éleshez `--mode=live`, mintaadat nélkül).
   A `php tools/seed.php` továbbra is elérhető mintaadat-visszaállításra,
   de táblákat dob újra és live módban `--force-demo` nélkül nem fut.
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

## Beállítási segéd (2026-12-23)

T1 első-lövés alapparaméter-számítás saját, dokumentált képletekkel
(`src/SetupCalc.php`): adagolási út, párna, V/P átkapcsolás (95%),
sebességprofil, hőmérsékletek, hűtési idő (egydimenziós hővezetés),
záróerő-ellenőrzés és ablak-stabilitás. Hibatanácsadó 12 kanónikus
hibakóddal (SHORTSHOT, FLASH, AIRTRAP stb.), honosított névvel és
lépésenkénti javaslattal; magas záróerő-kihasználtság mellett súlyos
sorja/levegőbezáródás esetén biztonságos eszkaláció (megállás és
szerszám/gép ellenőrzési lista paraméterállítás helyett). A számítás
menthető a böngésző helyi tárolójába (localStorage), JSON export/import,
nyomtatható beállítási lap. Szerveroldali állapotot nem ír, ezért minden
szerepkör használhatja (POST CSRF-tokennel védett).

Koncepció-ihlet: AICraft Studio (MIT,
github.com/aicraft-industrial/aicraft-injection-molding-studio) —
kanónikus hibakódok, beállítási lap, helyi mentés. Kódot és számítási
motort nem vettünk át (az övék zárt külső API); minden képlet saját.
Az eredmény tájékoztató kiindulási érték szerszámpróbához.

## Andon, előrejelzések (2026-12-23)

- **Andon élő tábla** (`/andon.php`, `andon_calls` tábla,
  `tools/migrate-andon.php` idempotens migrációval): gépenkénti állapot
  nagy képernyőre, OEE, ciklusidő-eltérés a termék névleges
  ciklusidejéhez képest (5%-nál figyelmeztetés, 10%-nál kritikus),
  adatfrissesség az utolsó telemetria-jelentés alapján (`last_seen_at`).
  Segítséghívás műszakvezetőhöz, anyagellátáshoz, minőségügyhöz vagy
  karbantartáshoz; állapotátmenet csak előre (nyitott → nyugtázott →
  lezárt), híváskor 15 percnél figyelmeztetés, 30 percnél kritikus.
  Írás: admin/operátor/minőségügy/karbantartás, CSRF-védelemmel.
  Az oldal 30 másodpercenként frissül, űrlapkitöltés közben nem.
- **Rendelés-befejezési előrejelzés** a Rendelések oldalon: hátralévő
  mennyiség, fészekszám és ciklusidő (futó gépnél tényleges, egyébként
  névleges) alapján várható befejezés folyamatos termeléssel, és
  határidő-kockázat (határidőre kész / kockázatos / késni fog).
- **Szerszám-élettartam előrejelzés** a Szerszámok oldalon:
  kihasználtsági sáv és becsült karbantartási dátum a gép mai
  löketszáma alapján.

## Szerepkör-jogosultságok

Szerepkörök: `admin` (adminisztrátor), `operator` (gyártás/operátor),
`quality` (minőségügy), `maintenance` (karbantartás), `manager`
(vezetőség, csak olvasás), `viewer` (néző, csak olvasás).
A menü szerepkör szerint szűr, minden oldal szerveroldalon ellenőrzi
az olvasási jogot (jogosulatlan elérésnél honosított 403 oldal), és a
módosító űrlapok/POST végpontok írási jogot kérnek. A `demo`
felhasználó admin. A mátrix forrása: `src/Auth.php`.

Jelmagyarázat: **Í** = olvasás + írás, **O** = csak olvasás, — = nincs hozzáférés.

| Oldal | admin | operator | quality | maintenance | manager | viewer |
|---|---|---|---|---|---|---|
| Vezérlőpult | O | O | O | O | O | O |
| Gépek | Í | O | O | O | O | O |
| Szerszámok | Í | O | O | Í | O | O |
| Termékek | Í | O | O | O | O | O |
| Gyártótér | Í | Í | O | O | O | O |
| Rendelések | Í | Í | O | — | O | O |
| Minőség | Í | O | Í | — | O | O |
| Autóipar | Í | Í | Í | — | O | O |
| Tisztatér | Í | Í | Í | Í | O | O |
| Beállítási segéd | O | O | O | O | O | O |
| Andon tábla | Í | Í | Í | Í | O | O |
| Karbantartás | Í | O | — | Í | O | O |
| Riportok | O | — | O | O | O | O |
| Értesítések | Í | — | O | O | O | — |
| Felhasználók | Í | — | — | — | — | — |
| Beállítások | Í | — | — | — | — | — |
| ERP áttekintő, partnerek, cikkek, raktárak, beszerzés, értékesítés | Í | — | — | — | O | O |

A Gépek oldalon az admin írási joga a gépi API-token
generálására/rotálására vonatkozik, a lista egyébként csak olvasható.

## Szuperadmin (jenci, 2026-12-23)

A `jenci` felhasználó szuperadmin: minden oldalhoz olvasási és írási
joga van, a szerepköri mátrix fölött áll. Nem törölhető, nem
inaktiválható, nem fokozható le, és más felhasználó (admin sem)
nem módosíthatja; a felhasználólistában csak saját magának látszik,
a belépőoldalon nem szerepel. Létrehozás:
`php tools/create-superadmin.php` (idempotens, meglévő fiókot nem
módosít). A kezdeti jelszó erős véletlen, kizárólag a szerveren,
root által olvasható fájlban van (`/root/jenci-initial-password.txt`,
600); első belépéskor kötelező a jelszócsere
(`must_change_password`, migráció: `php tools/migrate-superadmin.php`),
csere után a kezdeti jelszó fájlja törlendő. A `jenci` felhasználónév
fenntartott: felületről nem hozható létre és senki nem nevezhető át rá.

## Autóipar és tisztatér (2026-12-23)

Az 1.0 MES autóipari/tisztateres moduljai és szabványkövetelmények
(IATF 16949, AIAG core tools, ISO 14644) alapján, demó szinten.
Migráció és mintaadat: `php tools/migrate-industry.php` (idempotens,
mintaadat csak üres táblába; a seed is hívja).

- **Autóipar** (`/automotive.php`): alapanyag- és késztermék-sarzsok
  genealógiával, előre/hátra nyomonkövetési és visszahívási keresés,
  FIFO-jelölés cikkenként, VDA címkekód és ASN (DESADV) állapot,
  zárolt sarzsok. APQP fázis + PPAP csomag 18 elemmel és állapottal.
  PFMEA S/O/D pontozással, RPN-nel és AIAG–VDA Action Priority
  besorolással. Control plan különleges jellemző jelöléssel,
  reakciótervvel. MSA tanulmányok %GRR alapján számolt eredménnyel
  (<10% elfogadható, 10–30% feltételes, >30% nem). 8D reklamáció
  D0–D8 lépésekkel. Írás: admin/minőségügy/operátor, CSRF-védelemmel.
- **Tisztatér** (`/cleanroom.php`): ISO 5–9 osztályú terek
  részecskehatárral (ISO 14644-1, ≥0,5 µm), környezeti mérések
  (részecske, hőmérséklet, páratartalom, nyomáskülönbség) automatikus
  ok/alert/action értékeléssel — action túllépésnél figyelmeztetés az
  érintett sarzsok zárolására. Belépési napló öltözködési renddel:
  belépés csak a rend betartásával rögzíthető, kilépés külön zárható.
  Írás: admin/minőségügy/operátor/karbantartás, CSRF-védelemmel.

Megjegyzés: a funkciók IATF/VDA/ISO követelmények támogatására
tervezettek, nem tanúsított megfelelőséget jelentenek; a
vevőspecifikus követelmények (CSR) felülírhatják az alapértékeket.

## Törlés és inaktiválás

Gép, szerszám, termék, partner, cikk, raktár és felhasználó
kezelő oldalán admin törölhet/inaktiválhat (CSRF-védett POST,
megerősítéssel). Fizikai törlés csak akkor történik, ha nincs
hivatkozó történeti adat (rendelés, telemetria, készletmozgás,
mérés stb.); hivatkozás esetén az elem inaktív lesz
(`active = 0`, migráció: `php tools/migrate-active.php`):
eltűnik a választókból és összesítőkből, a történet megmarad,
és az „Inaktívak mutatása” szűrővel visszaaktiválható.
Felhasználó sosem törlődik, csak inaktiválódik (belépés tiltva,
élő munkamenet is érvényét veszti); a `demo` felhasználó és az
utolsó aktív admin nem inaktiválható. Inaktivált gép API-tokenje
érvényét veszti, telemetriát/CSV-t nem fogad; visszaaktiváláskor
új tokent kell generálni.

PDF: műszakjelentés minden szerepkörnek; OEE riport operator kivételével;
minőségi tanúsítvány admin, quality, manager és viewer szerepkörnek.

## Biztonság

- **CSRF:** minden POST űrlap session-alapú tokent tartalmaz
  (`csrf_field()` / `csrf_require()` a `src/bootstrap.php`-ban);
  hibás vagy hiányzó tokennél honosított 403 oldal jelenik meg.
  A token belépéskor rotálódik.
- **Kimeneti escape-elés:** minden DB-ből vagy felhasználói
  bemenetből származó érték `e()` helperen (htmlspecialchars,
  ENT_QUOTES, UTF-8) megy át, attribútum-kontextusban is. A `t()`
  fordítófüggvény a paramétereit escape-eli, ezért a `t()` kimenetét
  nem szabad újra escape-elni (dupla escape-elés).
- A demó belépés (`demo`/`demo`, szerepkör-gombok) bemutatóra való,
  éles hitelesítés nincs; éles adatot ne tegyünk a demóra.

## Gépi telemetria API (100+ gép)

Végpont: `POST /api/telemetry.php`, gépenkénti tokennel
(`Authorization: Bearer <token>` vagy `X-Machine-Token` fejléc).
A token SHA-256 hash-e tárolódik (`machines.api_token_hash`), nyers
token csak a gépnél és a `storage/machine-tokens.txt` fájlban (600)
van meg. Új token / rotálás a Gépek oldalon gombbal (csak admin,
CSRF-védett POST; a nyers token egyszer, másolhatóan jelenik meg,
csak a hash-e tárolódik, és nem kerül a `machine-tokens.txt`
fájlba), vagy parancssorból: `php tools/machine-token.php "ENGEL 120/1"`.
A Gépek lista jelzi, van-e már token a géphez; rotáláskor a régi
token érvényét veszti, erre a felület megerősítést kér.
Meglévő adatbázisra: `php tools/migrate-telemetry.php` (idempotens).

Kérés JSON: egyetlen esemény vagy `{"events":[...]}` köteg
(max 1000 esemény, 256 KB). Mezők: `ts` (ISO-8601), `cycle_time`
(másodperc), `shot_counter`, `good`, `scrap`,
`status` (`running|idle|setup|alarm|off`).
Válasz: `202 {"accepted":n,"machine_id":id}`.

```bash
curl -X POST https://demo2.syntraiq.eu/api/telemetry.php \
  -H "Authorization: Bearer <GÉP_TOKEN>" \
  -H "Content-Type: application/json" \
  -d '{"events":[{"ts":"2026-12-22T16:50:00+01:00","cycle_time":24.6,"shot_counter":123456,"good":4,"scrap":0,"status":"running"}]}'
```

A végpont session nélkül működik, kötegelt prepared INSERT-tel ír a
`telemetry` táblába (`machine_id, ts` indexszel), és frissíti a gép
`last_seen_at` / állapot / ciklusidő mezőit. Ajánlott ütem: gépenként
percenként egy köteg; a szerver 100 egyidejű gépre van hangolva
(MariaDB buffer pool, PHP-FPM pool, nginx kapcsolatok).

## CSV-kompatibilis végpont a meglévő edge eszközökhöz (2026-12-23)

Végpont: `POST /api/upload_csv.php`. A meglévő edge sender
változtatás nélkül használhatja, csak az `ENDPOINT` és a token
cserélendő rajta:

```
ENDPOINT=https://demo2.syntraiq.eu/api/upload_csv.php
TOKEN=<a gép Demo 2.0 tokenje>
```

Hitelesítés az 1.0-val azonos módon `X-API-KEY: <token>` fejléccel
(elfogadja az `Authorization: Bearer` és `X-Machine-Token` fejlécet
is); a token ugyanaz a gépenkénti tokenrendszer, mint a JSON
végpontnál (`php tools/machine-token.php "ENGEL 120/1"`, hash tárolva).

Törzs: az ENGEL CSV export nyersen, multipart `file` mezőben vagy
`Content-Encoding: gzip` tömörítéssel (delta sender); a sender
`X-Edge-*` heartbeat fejlécei elfogadottak. Felismert alakok:
fejlécsoros export (metaadat-sorok, mezőnév-sor `[SZx]`/`[ZUs]`/`[ASZ]`
kódokkal, mértékegység-sor, adatsorok) és definíciós blokkos
("Parameterliste") export; `;` elválasztó, magyar tizedesvessző,
idézőjeles mezők. A sorokból `telemetry` események lesznek
(`ts`, `cycle_time` a `[ZUs]`-ból, `shot_counter` a `[SZx]`-ből,
kumulált selejt `[ASZ]` kötegen belüli deltával, jó darab a
löket-deltából fészekszám nélkül). Ismételt sorok (keepalive,
újraküldés) nem duplikálódnak, csak a `last_seen_at` frissül.

Válasz: `200 {"status":"accepted","accepted":n,"duplicates":d,"skipped":s,"machine_id":id}`.

```bash
curl -X POST https://demo2.syntraiq.eu/api/upload_csv.php \
  -H "X-API-KEY: <GÉP_TOKEN>" \
  -H "Content-Type: text/csv" \
  --data-binary @engel.csv
# gzip-elt delta-köteg:
gzip -c engel.csv | curl -X POST https://demo2.syntraiq.eu/api/upload_csv.php \
  -H "X-API-KEY: <GÉP_TOKEN>" -H "Content-Encoding: gzip" --data-binary @-
```

Eltérések az 1.0-tól, szándékosan: ismeretlen tokenre `401` és nem
jön létre `pending_registration` gép; nincs raw queue/worker, a
sorok azonnal beíródnak; méretkorlát 5 MB (mint az 1.0 ingest), de
egy kérésből legfeljebb az utolsó 1000 adatsor íródik be, a régebbi
kihagyott sorok száma a válasz `skipped` mezőjében szerepel, így egy
hosszabb kiesés utáni nagy delta-köteg sem akad el az edge-en. Az
`X-Edge-*` heartbeat adatok nem tárolódnak külön (nincs
`edge_health` tábla a demóban), az életjelet a `last_seen_at` mutatja.
A folyamatparaméterek (nyomás, hőmérséklet stb.) nem kerülnek be a
`telemetry` táblába.

## Bővítések, on-premise és nullázó (2026-12-23)

- **Autóipari bővítések** (`/automotive-extensions.php`): fájlszintű
  EDIFACT DELFOR/DESADV generálás és import, SSCC/VDA 4994 jellegű
  címke ZPL letöltéssel, PPAP dokumentumcsatolás biztonságos
  feltöltéssel, PFMEA–control plan–MSA élő kapcsolatok, beszállítói
  PPAP/SCAR és CSR nyilvántartás.
- **Tisztatér-bővítések és SPC** (`/cleanroom-extensions.php`):
  tokenes környezeti szenzor-API (`/api/cleanroom-sensor.php`),
  trendgrafikon határvonalakkal, mikrobiológiai monitoring
  mintavételi pontokkal és eredményekkel, SPC individuals
  szabályozókártya Cp/Cpk és Pp/Ppk értékekkel, Western Electric
  szabályokkal.
- **On-premise telepítés:** Docker Compose vagy natív PHP/MariaDB
  telepítés, részletek: `docs/ONPREMISE.md` (angolul:
  `docs/ONPREMISE.en.md`). Futás közben nincs felhőfüggőség;
  valódi e-mail küldés és EDI szolgáltatói kapcsolat nincs bekötve.
- **Nullázó / éles mód:** a Beállítások oldalon kizárólag a `jenci`
  szuperadmin indíthatja jelszóval és gépelt megerősítéssel. Előtte
  automatikus SQL mentés készül a `storage/backups/` alá; minden
  üzleti adat és demó felhasználó törlődik, a beállítások és a
  `jenci` fiók megmarad, a rendszer live módba kapcsol. Ugyaninnen
  a demó mintaadatok is visszaállíthatók, szintén mentéssel.
