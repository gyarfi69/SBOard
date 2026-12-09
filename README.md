# SBOard

Laravel 13 és PHP 8.3+ alapú SBO-beosztástervező pilot. A percben mért tervezett idő, a heti és havi nézet, a távollét és a műszakszintű szabályjelzések ugyanazt az adatbázist használják. A naptári műszakok húzással vagy dátummezővel helyezhetők át.

## Telepítés cPanelre

1. Hozz létre adatbázist és jogosult adatbázis-felhasználót a cPanelben. Állíts be HTTPS-t és olyan domaint, amelynek dokumentumgyökere a projekt `public/` könyvtára.
2. Másold fel a projektet, válassz PHP 8.3 vagy újabb verziót a webes felülethez és a CLI-hez is. A Laravel bővítményei mellett legyen `pdo_mysql`. A Composer azonos PHP-verziót használjon.
3. Az alkalmazás könyvtárában futtasd az alábbi parancsokat. Az `.env` fájlban állítsd be a domain- és adatbázis-értékeket a migráció előtt.

```sh
cp .env.example .env
mkdir -p bootstrap/cache storage/framework/views storage/framework/sessions storage/framework/cache/data storage/logs
composer install --no-dev --optimize-autoloader
php artisan key:generate
php artisan migrate --force
php artisan sboard:user
php artisan sboard:superadmin admin@example.hu
php artisan config:cache
php artisan view:cache
```

A `storage` és a `bootstrap/cache` legyen írható az alkalmazást futtató felhasználó számára. A public könyvtáron kívüli fájlokhoz ne legyen webes hozzáférés. A pilothoz nem szükséges cron, Node, Redis vagy állandó worker. Helyi HTTP-próbához használható `php artisan serve` és `SESSION_SECURE_COOKIE=false`. Az asszisztens élesítéséhez állíts be `OPENAI_API_KEY`-t és egy JSON válaszformátumot támogató `OPENAI_MODEL`-t, majd frissítsd a konfigurációs gyorsítótárat.

Megosztott helyi PHP-konténerben a `SBOARD_DB_HOST` és `SBOARD_DB_PASSWORD` elsőbbséget élvez a konténer általános `DB_HOST` és `DB_PASSWORD` változójával szemben.

## Pilot beállításai

Az első osztály beosztása az `/osztalyok/sbo` útvonalon érhető el. Az első superadmin jogosultságát a telepítő adja meg a fenti paranccsal, a ténylegesen létrehozott fiók e-mail-címével. A superadmin az **Osztályok kezelése** felületen hozhat létre osztályokat, felhasználókat és osztálytagságokat. A több osztályon dolgozó személyhez közös munkatársi azonosság és külön osztályprofil tartozik. A másik osztály műszakadatai nem jelennek meg az ütközésjelzésben.

Az első szabályprofil 11 órás pihenővel és az éjszakás műszak befejezésének helyi naptári napjára vonatkozó tiltással számol. A napi műszakszintű orvos- és szakdolgozói minimumot, valamint a szükséges kompetenciákat az osztály tervezője adja meg. A dolgozói havi órasáv tervezési jelzés.

A Munkaidő oldal személyenként kezeli a dátumozott időkeretet és a kézzel jóváhagyott célidőt. A műszak kiosztásai jogcímszakaszokra bonthatók. A keret a rendes időt, a rendes idő terhére végzett ügyeletet és a jóváhagyott távolléti perceket számítja be. A jogviszonyfüggő heti és éves plafonok, a megállapodások és a bérszámfejtés további fejlesztés.

A heti és havi tervező Automatikus javaslata a rögzített műszakigényekhez keres alkalmas munkatársakat. A meglévő kiosztásokat megtartja, az újakat előnézet és ismételt ellenőrzés után menti. A javaslat a beállított órakorlátokat, keretcélt, rendelkezésre állást és szakmai feltételeket használja.

A Hónap újratervezése a hónapban kezdődő műszakok szabad kiosztásait együtt vizsgálja több tervezési sorrendben. A kézzel rögzített és az egyedileg jogcímekre bontott kiosztások megmaradnak. Előnézetben látható a jelenlegi és a javasolt csapat, a változások és a fennmaradó hiány. A tervezetet az előnézet ellenőrzése után lehet menteni.

A Műszaksablonok oldalon heti ismétlődésű nappali, éjszakai és hétvégi igény rögzíthető. A havi műszakigény előnézete megkülönbözteti az új, a meglévő és az ellenőrizendő időpontokat. Az új műszakok létrehozása után a havi újratervezés a sablonban megadott szakmai igényekből dolgozik.

A teljes intézményi lefedettség ellenőrzéséhez, az érvényességi idővel ellátott kompetenciákhoz, a szerepköri jogosultságokhoz és a hivatalos közléshez további fejlesztés szükséges. A pilot asszisztens a ContractPilot forrásalapú és témakörhöz kötött megközelítését követi. A szolgáltató a megfelelő SBOard-súgócikket választja ki, a felület az alkalmazásban tárolt cikk szövegét jeleníti meg.

[Részletes követelmények](SBOard-kovetelmenyek.md) · [Fejlesztési szabályok és közös tudásbázis](AGENTS.md)

## Ellenőrzés

A `php tests/smoke.php` belépésvédelmet, műszakot, kiosztást, áthelyezést, hónaphatáron átnyúló órákat, szabályjelzést és a fő nézeteket ellenőrzi. Az ellenőrzéshez `pdo_sqlite` és a fenti írható futtatási könyvtárak szükségesek. A hoszt adatbázisával külön telepítési próba végezhető.
