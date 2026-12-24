<?php
// Nyelv: Magyar — állapot: teljes — utolsó módosítás: 2026-12-21
return [
    'help.toggle' => 'Súgó ehhez a képernyőhöz',
    'help.dashboard.title' => 'Vezérlőpult — súgó',
    'help.dashboard.text' => 'A vezérlőpult egy pillantásra mutatja az üzem állapotát: átlagos OEE, termelő gépek, gyártásban lévő rendelések és selejtarány. A gépállapotok és figyelmeztetések a sürgős teendőket jelzik, a diagramok az elmúlt 7 nap OEE-jét és a selejt okait mutatják.',
    'help.machines.title' => 'Gépek — súgó',
    'help.machines.text' => 'A géplista minden fröccsöntő gép állapotát, aktuális termékét és rendelését, OEE-jét, ciklusidejét és mai löketszámát mutatja. Kereséssel és állapot-szűrővel szűkíthető a lista. Új gép a fenti űrlappal vehető fel (admin), igény esetén azonnali API-tokennel az edge eszközhöz; a Szerkesztés gombbal a gép adatai módosíthatók.',
    'help.orders.title' => 'Rendelések — súgó',
    'help.orders.text' => 'Itt hozhatsz létre új gyártási rendelést termék, mennyiség, határidő és prioritás megadásával. A lista a rendelések előrehaladását, a hozzárendelt gépet és a hátralévő mennyiséget mutatja.',
    'help.production.title' => 'Gyártótér — súgó',
    'help.production.text' => 'A gyártótér gépenként mutatja a futó rendelést, a terméket, a szerszámot és a haladást. A rögzítő űrlappal jó darab és selejt rögzíthető; a rendelés előrehaladása és a selejt-Pareto azonnal frissül.',
    'help.setup.title' => 'Beállítási segéd — súgó',
    'help.setup.text' => 'Anyag, lövéstömeg, falvastagság, folyási hossz, csigaátmérő és záróerő megadásával T1 első-lövés alapparamétereket kapsz: adagolási út, párna, V/P átkapcsolás, hőmérsékletek, hűtési idő és záróerő-ellenőrzés. A hibatanácsadó kanónikus hibakódokkal ad lépésenkénti javaslatot; a számítás menthető a böngészőben és beállítási lapként nyomtatható.',
    'help.andon.title' => 'Andon tábla — súgó',
    'help.andon.text' => 'Az Andon tábla nagy képernyőre készült élő üzemállapot: gépenként állapot, OEE, ciklusidő-eltérés a névlegestől és adatfrissesség. Segítséghívás indítható műszakvezetőhöz, anyagellátáshoz, minőségügyhöz vagy karbantartáshoz; a hívás nyugtázható és lezárható, kora alapján 15 percnél figyelmeztet, 30 percnél kritikus. Az oldal 30 másodpercenként frissül.',
    'help.oee.title' => 'OEE veszteségbontás és élő Cpk — súgó',
    'help.oee.text' => 'Az oldal a meglévő adatokból számol: OEE gépenként és összesítve műszak, nap vagy hét időszakban, a hat nagy veszteség (meghibásodás, átállás, kis megállás, sebességveszteség, folyamatselej, indítási selejt) bontásával és veszteség-Paretóval. Az állásidő-események itt rögzíthetők. Az élő Cpk a mérésekből és a gépi ciklusidőből számol folyamatképességet képességsávokkal és trenddel; a számítási alapokat és korlátokat az oldal őszintén jelzi.',
];
