<?php

return [
    'sablonlista-szerkesztese' => [
        'title' => 'Műszaksablon szerkesztése a listából',
        'keywords' => 'műszaksablonok lista táblázat szerkesztés sor mentés bezárás',
        'route' => 'shift-templates',
        'body' => "A Műszaksablonok táblázata mutatja az ellátási helyet, az idősávot, az ismétlődést, a minimális létszámot és a sablon állapotát. A sablon sorában válaszd a Szerkesztés gombot. Az űrlap közvetlenül a sor alatt nyílik meg. Mentéshez válaszd a Sablon mentése gombot. A Bezárás visszavisz a listához. A kiválasztott hónap megmarad.",
    ],
    'tablazatok-olvasasa' => [
        'title' => 'A munkaidő- és munkatársi táblázatok olvasása',
        'keywords' => 'munkaidő munkatárs táblázat váltakozó sor rámutatás billentyűzet gördítés',
        'route' => 'work-time',
        'body' => "A Munkaidő és a Munkatársak táblázatában váltakozó sorháttér segíti a követést. A rámutatás vagy a soron belüli vezérlő billentyűzetfókusza kiemeli az aktív sort. A munkaidő értékei jobb szélre igazítva hasonlíthatók össze. Keskeny képernyőn a táblázat saját területén jobbra és balra görgethető.",
    ],
    'parositasok' => [
        'title' => 'Párosítási tiltás és együttműködési preferencia',
        'keywords' => 'párosítás tiltás együtt dolgozó kollégák preferencia indok osztályvezető ütközés mentor',
        'route' => 'roster',
        'body' => "Az osztályvezető a Párosítási szabályok menüben választhat két munkatársat, szabálytípust és hatályt. A zárónap is a hatály része. Tiltáshoz indok szükséges. A vezetői indok megnyitásához az adott osztályon külön Osztályvezető jogosultság kell. A jogosultságot a superadmin az Osztályok kezelése oldalon adhatja meg.\n\nA tiltás kizárja a közös műszakot és az átfedő műszakot ugyanazon az ellátási helyen. A kézi kiosztás, a műszak áthelyezése és az automatikus tervezés is figyelembe veszi. Ha már rögzített kiosztás érintett, az előnézet jelzi az ütközést. A rögzítés megmarad, feloldása vezetői döntés.\n\nAz együttműködési preferencia előnyben részesíti a közös műszakot, ha a lefedettség, a kompetenciaszintek és az órakeretek szerinti prioritások azonos eredményt adnak. A beosztás és az előnézet az ütközés tényét jelzi, a vezetői indokot csak a kezelőfelület jeleníti meg.",
    ],
    'munkatars-kompetencia-urlap' => [
        'title' => 'Munkatárs kompetenciáinak és szintjeinek szerkesztése',
        'keywords' => 'munkatárs osztályprofil dolgozó kompetenciaszint hozzáadás eltávolítás 1–10 választó',
        'route' => 'people',
        'body' => "A Munkatársak listában a név mellett láthatod a meglévő kompetenciákat és szintjüket. Az Osztályprofil szerkesztése alatt válassz kompetenciát a listából vagy írj be új nevet, majd válaszd ki az 1–10-es szintet. Új munkatárs felvételénél ugyanezek a mezők jelennek meg. A Kompetencia hozzáadása új sort nyit, az Eltávolítás csak a kijelölt sort veszi ki. Az osztályprofil mentése rögzíti a változásokat az aktuális osztályban.",
    ],
    'osztalyok' => [
        'title' => 'Osztályváltás és osztálytagság',
        'keywords' => 'osztály url tagság hozzáférés superadmin több osztály tervező megtekintő közös orvos ütközés',
        'route' => 'departments',
        'body' => "A felső sávban válaszd ki az osztályt. A listában a saját osztályaid jelennek meg. A tervező szerkesztheti az osztály adatait, a megtekintő a beosztást láthatja. Az osztály URL-je közvetlenül megnyitható érvényes tagsággal.\n\nA superadmin a Saját fiók menü Osztályok kezelése pontjában hoz létre osztályt, rendel hozzá felhasználókat és közös munkatársakat. A felhasználó osztályonként külön szerepet kaphat. Közös munkatársnál ugyanazt a meglévő személyt rendeld hozzá a másik osztályhoz, hogy az ütközés ellenőrizhető legyen. A helyi kompetenciákat osztályonként adják meg.\n\nMásik osztályon már beosztott munkatársat az automatikus tervező csak az ütköző időszak figyelembevételével ajánlhat. A másik műszak címét és a másik osztály beosztását a jelzés nem jeleníti meg.",
    ],
    'kompetencia-urlap' => [
        'title' => 'Kompetenciaminimumok megadása külön mezőkben',
        'keywords' => 'kompetencia minimumszint létszám hozzáadás eltávolítás űrlap műszak sablon',
        'route' => 'shift-templates',
        'body' => "A műszaksablon vagy a műszak Kompetenciaminimumok részében válaszd ki vagy írd be a kompetenciát, majd add meg a minimumszintet és a létszámot a külön mezőkben. A Kompetencia hozzáadása új sort nyit. Az Eltávolítás gomb a kijelölt sort törli az űrlapról. A változás mentéskor kerül a sablonba vagy a műszakba. Összetett igényhez ugyanahhoz a kompetenciához eltérő szinttel több sort is felvehetsz.",
    ],
    'kompetenciaszintek' => [
        'title' => 'Kompetenciaszintek és műszakonkénti minimumok',
        'keywords' => 'kompetencia szint 1–10 minimum szakorvos triázs összetétel szakmai egyensúly automatikus havi tervezés létszám',
        'route' => 'people',
        'body' => "A Munkatársak oldalon nyisd meg a dolgozó Osztályprofil szerkesztése részét. A dolgozónak az adott osztályon kompetenciánként külön 1–10-es szintje lehet. A régi, szint nélküli címke 1-es szintnek számít. A szakorvosi szerepkör és a felügyeleti jogosultság külön beállítás.\n\nA műszak vagy sablon Kompetenciaminimumok részében külön mezőben válaszd ki a kompetenciát, a minimumszintet és a létszámot. Triázshoz például választhatsz 7/10-es szintet és két főt. Ez a műszak minden szakaszában legalább két, 7-es vagy magasabb szintű, helyben elérhető munkatársat jelent. A kompetencia nevét a dolgozónál és az igénynél azonosan add meg.\n\nA havi újratervező elsőként a lefedettséget javítja. Azonos lefedettségnél a minősített csapatok erősségét közelíti a minimum fölötti egy szinthez, legfeljebb 10-ig. Ezután a keretcélokat és a havi terhelést is figyelembe veszi. Az előnézetben látszik az elvárt szint és létszám, valamint az, hogy hol marad hiány.",
    ],
    'kompetencia-osszetetel' => [
        'title' => 'Több minimumszint ugyanarra a kompetenciára',
        'keywords' => 'kompetencia több szint összetétel senior szakorvos küszöb 6 8 több fő',
        'route' => 'roster',
        'body' => "Egy műszakban ugyanahhoz a kompetenciához több szintküszöb is megadható. Például írd külön sorba: akut ellátás | 6 | 2 és akut ellátás | 8 | 1. Így legalább két 6-os vagy magasabb szintű munkatárs kell, akik közül legalább egy eléri a 8-as szintet. A magasabb szintű munkatárs az alacsonyabb szint feltételébe is beleszámít.",
    ],
    'muszaksablonok' => [
        'title' => 'Heti műszaksablonok és havi műszakigény',
        'keywords' => 'sablon heti ismétlődés műszakigény generálás nappal éjszaka hétvége létszám kompetencia felügyelő óraátállítás',
        'route' => 'shift-templates',
        'body' => "A Műszaksablonok oldalon válaszd az Új műszaksablon lehetőséget. Add meg a műszak nevét, ellátási helyét, kezdését és végét, valamint a hét ismétlődő napjait. Külön sablonnal kezelheted például a nappali és éjszakai, illetve a hétköznapi és hétvégi igényt. Az éjfélen átnyúló műszak napja a kezdőnap. A kezdéssel azonos vagy korábbi záróóra a következő napra esik.\n\nÁllítsd be az orvosi és szakdolgozói minimumot, valamint a szükséges kompetenciákat. A Kijelölt felügyelő minden szakaszban feltételt akkor jelöld, ha rezidens nélkül is szükség van felügyelőre. A rezidensfelügyelet ellenőrzése minden műszakon érvényes.\n\nVálassz hónapot és nyisd meg a Havi műszakigény előnézetét. A táblázat külön mutatja az új és a már meglévő műszakokat. Eltérő meglévő műszak, azonos időpontra mutató sablonok vagy óraátállítás miatt nem egyértelmű idő esetén ellenőrzendő állapot jelenik meg. A létrehozás az új sorokat rögzíti, a meglévő műszakok és kiosztások megmaradnak. A sablon módosítása vagy kikapcsolása a későbbi létrehozásokat érinti.\n\nA műszakok létrehozása után a havi Beosztásban válaszd a Hónap újratervezése gombot a dolgozók kiosztásához. Az igény és a személyi kiosztás külön előnézetben ellenőrizhető.",
    ],
    'tervezo' => [
        'title' => 'Heti és havi beosztás',
        'keywords' => 'naptár dátum időszak nézet műszak létrehozása kiosztás éjszakás áthelyezés húzás drag and drop',
        'route' => 'roster',
        'body' => "A Beosztás oldalon válassz Heti vagy Havi nézetet. A dátum mindkét nézetben ugyanarra a napra irányít. A nyilakkal léphetsz az előző és következő időszakra.\n\nAz Új műszak panelen add meg a helyet, az időpontokat, a létszámot és a szükséges kompetenciákat. Naptári napot átlépő műszaknál a befejezés dátuma a következő nap. Az éjszakai tiltáshoz jelöld be az Éjszakás mezőt. Az időpontok budapesti helyi időben értendők.\n\nNyisd meg a műszakot és válaszd ki a munkatársakat. A kiosztás mentése után a szabályjelzések frissülnek. A tervezet hiányosan is menthető.\n\nA műszak fogantyúját áthúzhatod a naptár egy másik napjára. Billentyűzettel vagy érintőképernyőn nyisd meg a műszakot, válaszd ki az Áthelyezés napját, majd kattints az Áthelyezés gombra. A helyi kezdő és befejező óra megmarad, a kijelölt munkatársak együtt mozognak a műszakkal.",
    ],
    'szabalyok' => [
        'title' => 'Szabályjelzések és havi órák',
        'keywords' => 'orvos létszám ápoló szakdolgozó rezidens felügyelet pihenő kompetencia tiltás maximum minimum átfedés',
        'route' => 'roster',
        'body' => "A piros Fedezethiány felirat létszám-, kompetencia- vagy rezidensfelügyeleti hiányt jelez. A narancs Ütközés felirat például átfedésre, távollétre vagy rövid pihenőre utal. Narancs jelöli a műszakban rögzített túlórát és a havi maximum túllépését is. A zöld Lefedett címke azt jelzi, hogy az ellenőrzött műszakhoz van kiosztás, és nincs fennmaradó jelzés. Nyisd meg a műszakot a részletekhez. A készenlét ideje nem fedez helyszíni pozíciót.\n\nA pilot 11 órás pihenővel és az éjszakás műszak befejezésének helyi naptári napjára vonatkozó tiltással számol. A hónaphatáron átnyúló műszak óráit az érintett hónapokra osztja. Az egyéni havi minimum és maximum tervezési jelzés. A végleges munkaidő-nyilvántartáshoz az átfedéseket és távolléttel ütköző kiosztásokat javítani kell.",
    ],
    'munkaidokeret' => [
        'title' => 'Munkaidőkeret és jogcímenkénti órák',
        'keywords' => 'munkaidő keret célóra eltérés havi órák beszámítás szakasz rendes ügyelet önkéntes rendkívüli készenlét behívás távollét szabadság',
        'route' => 'work-time',
        'body' => "Nyisd meg a Munkaidő oldalt, és válaszd az Új munkaidőkeret lehetőséget. Add meg a munkatársat, a kezdő- és zárónapot, valamint a jóváhagyott célidőt órában és percben. A zárónap is a keret része. Egy munkatárs keretei nem fedhetik egymást. A keret sorában a Jogcímek és szerkesztés alatt módosíthatod a dátumokat és a célt.\n\nA Beosztásban nyisd meg a műszakot, mentsd a kiosztást, majd a Jogcímbontás alatt válaszd ki a munkatársat. A szakaszok a műszak kezdetétől sorrendben következnek. Válassz jogcímet, add meg a perceket, és mentsd a bontást. A szakaszoknak ki kell tölteniük a műszak teljes valós idejét. A bontás nélküli kiosztás rendes munkaidő. Óraátállításkor a program a ténylegesen eltelt időt számolja. Az egyedileg bontott műszak áthelyezése azonos időtartamú napra engedett.\n\nA havi összesítés és a teljes keret eredménye óra:perc formátumú. A Tervezett munka a munkavégzési jogcímeket összesíti. A készenlét külön sorban látható, az alatta végzett munka saját jogcímet kap. A keretbe a rendes munka, a rendes munkaidő terhére végzett ügyelet és a kézzel jóváhagyott távolléti percek számítanak. A többletmunka és a rendkívüli munka saját soron jelenik meg. Az eltérés a beszámított idő és a cél különbsége.\n\nA Munkatársak oldalon a Jóváhagyott távollét rögzítésénél adhatsz meg távolléti jogcímet és jóváhagyott percértéket. Beszámításhoz naponként rögzítsd a távollétet, vagy a hosszabb távollétet rögzítsd nulla beszámított perccel. A pilot a rögzített célokból és jogcímekből számol. A jogviszonyfüggő korlátok, megállapodások és bérszámfejtés ellenőrzése külön munkaügyi feladat.",
    ],
    'automatikus-tervezes' => [
        'title' => 'Automatikus beosztási javaslat',
        'keywords' => 'automatikus automata tervezés generálás ajánlás beosztás optimalizálás keret pihenő létszám kompetencia mentés',
        'route' => 'roster',
        'body' => "A Beosztás oldalon nyisd meg a kívánt hetet vagy hónapot, majd válaszd az Automatikus javaslatot. A javaslat a rögzített műszakokat egészíti ki, a meglévő kiosztások és jogcímbontások megmaradnak. A javasolt új kiosztás rendes munkaidő.\n\nA javaslat a beállított létszámot és kompetenciákat, a rezidensfelügyeletet, a távollétet, az átfedést, a pihenőt és az éjszaka utáni tiltást vizsgálja. Kiszűri a megadott havi maximumot túllépő kiosztásokat. Az azonos lefedettséget adó jelölteknél a keretcélhoz beszámítható idő, a havi minimumhoz hiányzó órák és a kisebb havi terhelés számít. A keretcél és a havi minimum önmagában nem keletkeztet új műszakigényt.\n\nNézd át az új kiosztásokat és a fennmaradó hiányokat, majd mentsd a javaslatot tervezetként. A mentéskor a rendszer újraellenőrzi a javaslatot. Ha közben változtak az adatok, nézd át az új eredményt. A módszer a műszakokat időrendben tölti ki, ezért maradhat hiány akkor is, ha kézi átrendezéssel található megoldás.",
    ],
    'havi-ujratervezes' => [
        'title' => 'Havi újratervezés és rögzített kiosztások',
        'keywords' => 'teljes hónap újratervezés rögzítés zárolás feloldás kiosztás levétel hozzáadás mentés előnézet hiány',
        'route' => 'roster',
        'body' => "A Beosztás havi nézetében válaszd a Hónap újratervezése gombot. A tervező a hónapban kezdődő rögzített műszakok betöltését együtt vizsgálja. Az Automatikus kiegészítés akkor használható, ha a meglévő kiosztások mellé keresel embereket.\n\nHa egy munkatársnak az adott műszakban kell maradnia, nyisd meg a műszak Rögzített kiosztások részét, és válaszd a neve melletti Rögzítés gombot. A Feloldás ismét áttervezhetővé teszi a kiosztást. Az egyedileg jogcímekre bontott műszakkiosztás és a hónapon kívül kezdődő műszak kiosztása is megmarad. A havi óraszámba a hónaphatáron átnyúló műszak érintett percei bekerülnek.\n\nAz előnézet műszakonként mutatja a jelenlegi és a javasolt beosztást, a hozzáadásokat, a levételeket, a rögzített személyeket és a fennmaradó hiányokat. A változások az Újratervezett hónap mentése tervezetként gombbal kerülnek a beosztásba. A rendszer mentéskor újraellenőrzi az előnézetet.\n\nA tervező több sorrendet próbál, és először a szakmai lefedettséget igyekszik javítani. Figyelembe veszi a keretcélt, a havi órakorlátokat, a távollétet, a pihenőt és a rezidensfelügyeletet. Fennmaradó hiány esetén a műszaknál olvasható, melyik feltételhez hiányzik ember vagy kompetencia. A javaslat nem bizonyítja, hogy egy fennmaradó hiány megoldhatatlan.",
    ],
    'munkatarsak' => [
        'title' => 'Munkatársak és távollétek',
        'keywords' => 'dolgozó felvétel kompetencia szabadság távollét óraszám',
        'route' => 'people',
        'body' => "A Munkatársak oldalon add meg a nevet, a szerepkört, a kompetenciákat és az opcionális havi óratartományt. A kompetenciákat vessző választja el. A műszakon és a dolgozón ugyanazt az elnevezést használd. A felügyelői jelölést szakorvoshoz lehet megadni.\n\nA Jóváhagyott távollét panelen válaszd ki a személyt és rögzítsd a kezdő és befejező időpontot. Például egy teljes naptári nap 00:00-tól a következő nap 00:00-ig tart.",
    ],
    'fiok' => [
        'title' => 'Saját fiók és megjelenés',
        'keywords' => 'profil fiók főmenü ikon összecsukás kibontás kilépés világos sötét téma rendszer',
        'route' => 'account',
        'body' => "A főmenüben minden menüpontot ikon és címke jelöl. A Menü összecsukása gombbal helyet nyerhetsz a beosztásnak. Összecsukva a menüpontok ikonként elérhetők, és a Menü kibontása visszahozza a címkéket. A gomb Enterrel és Szóközzel is működik. A menüállapotot az adott böngésző jegyzi meg.\n\nA felső Saját fiók menüben nyisd meg a Megjelenést. Világos, sötét és rendszerbeállítást követő téma közül választhatsz. A mentett téma a fiókodhoz tartozik. A Kijelentkezés lezárja a munkamenetet.",
    ],
    'asszisztens' => [
        'title' => 'Súgókeresés és asszisztens',
        'keywords' => 'súgó keresés AI kérdés forrás működés használat',
        'route' => 'assistant',
        'body' => "A Súgóközpontban kereshetsz a cikkekben. Az Asszisztens az SBOard dokumentált funkcióihoz ajánl releváns választ és forráscikket. Kérdése és a cikkek címei, kulcsszavai az AI-szolgáltatóhoz kerülnek. A kérdésbe ne írj személyzeti vagy betegadatot. Ha az asszisztens nincs beállítva, a súgókeresést továbbra is használhatod.",
    ],
];
