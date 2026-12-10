Odznaky účastníka na veřejném webu (`/odznaky`, jen pro přihlášené): souhrn jeho historie na GameConu, odznaky se stupni a postupem a tipy, co zkusit příště. Všechno se počítá za běhu z existujících tabulek, nic se neukládá.

## Záměr

- Účastník má vidět odznaky, postup v nich a celkový souhrn toho, co na GameConu navštívil. (záměr)
- Stránka má motivovat k tomu, co ještě navštívit. (záměr)
- Věci, které už neběží (legacy), se nenabízejí: nezískaný legacy odznak se neukáže a tip na něj nevznikne; získaný zůstává jako vzpomínka. (záměr)

## Vstupní body

- Model `model/Odznaky/` (`Gamecon\Odznaky`):
  - `OdznakyUzivatele::proUzivatele()` (`model/Odznaky/OdznakyUzivatele.php`): odtud `getSouhrn()`, `getOdznaky()`, `getOdznakyPodleKategorii()`, `getTipy()`.
  - `SouhrnUcasti::nacti()` (`model/Odznaky/SouhrnUcasti.php`): čtyři dotazy (role přítomnosti, přihlášení, vedené aktivity, typy), další volání už na databázi nesahají. Co se jak počítá, je v komentáři třídy; o započtení přihlášky rozhoduje `isUcastZapocitana()`, kola turnaje slučuje `zapocitejAktivitu()`.
  - `KatalogOdznaku` (`model/Odznaky/KatalogOdznaku.php`): `getObecneDefinice()` (obecné odznaky) a `getDefiniceLinii()` (jeden odznak za každou linii z `akce_typy`, kód `linie-<ID typu>`). Nový odznak = jedna položka v `getObecneDefinice()`.
  - `Odznak` (hodnota, stupeň, další práh, postup 0 až 1), `Tip`, `UcastVLinii`, enumy `KategorieOdznaku`, `StupenOdznaku`, `TypTipu`.
- Stránka: `web/moduly/odznaky.php`, `web/sablony/blackarrow/odznaky.xtpl`, `web/soubory/blackarrow/odznaky/odznaky.less`, sdílení `web/soubory/blackarrow/odznaky/odznaky.js`. Odkaz v menu přihlášeného: `web/sablony/blackarrow/menu.xtpl` (bez podmínky, vidí ho každý přihlášený).
- Tvar slova podle počtu (1 ročník, 2 ročníky, 5 ročníků) mimo model: `Gamecon\Web\TvarPodlePoctu::getTvar()`. Používá ji i model pro jednotky odznaků (`DefiniceOdznaku::$jednotka`, 4. pád).
- Testy: `tests/Odznaky/OdznakyUzivateleTest.php` (model), `tests/web/OdznakyNaWebuTest.php` (stránka přes Apache), `tests/Model/Web/TvarPodlePoctuTest.php`.

## Pravidla počítání

- Žádné vlastní tabulky ani keš; hodnoty se počítají při každém zobrazení.
- Ročník (`SouhrnUcasti::getRocniky()` a vše z něj: počet, první a poslední ročník, série, „Letokruhy“) = role „přítomen“ daného ročníku (`Role::VYZNAM_PRITOMEN`) **nebo** aspoň jedna započtená aktivita s odkliknutou docházkou v tom ročníku; pouhá přihláška ročník nedělá. Bez druhé části měli lidé odkliknutí na aktivitě, ale bez role, aktivity v ročníku, který se neukázal (někteří i „0 ročníků“ vedle započtených aktivit). Platí proto: součet `getPocetAktivitPodleRocniku()` přes `getRocniky()` = `getPocetAktivit()` (ověřeno na všech 4666 uživatelích s historií).
- Ročník, ve kterém uživatel jen vedl aktivitu, ročníkem účasti **není** (rozhodnutí): z vedených „uživatel-ročníků“ je bez role přítomnosti asi 7 % a většina z nich nemá na ten ročník ani registraci (externisté, účty vedoucí patnáct akčních her), vedení se u jednotlivce nijak nepotvrzuje. `getRocnikyVypraveni()` tak může obsahovat ročník, který v `getRocniky()` není (96 uživatelů, 53 z nich má vedené aktivity a žádný ročník).
- Účast na aktivitě = přihlášení ve stavu 1 (dorazil) nebo 2 (dorazil jako náhradník), ty se počítají hned. Stav 0 (přihlášen) se počítá jen v ročníku, na kterém má uživatel **roli** přítomnosti (`SouhrnUcasti::isUcastZapocitana()`; roli, ne ročník odvozený z docházky, jinak by pravidlo živilo samo sebe): docházka se u přednášek, doprovodného programu a dalších neodklikávala a v letech 2009 až 2011 se neevidovala vůbec.
- V letošním ročníku se stav 0 započte, až je aktivita zamčená nebo uzavřená (`StavAktivity::probehnuteStavy()`) **a** skončila (`konec` <= teď). Minulé ročníky stav aktivity nezkoumají (staré se neuzavíraly).
- Přihlášení na aktivitu, kterou uživatel sám vede (`akce_organizatori`, sloupec `vede_ji` v dotazu na účasti), se jako účast nepočítá v žádném stavu, ani do ročníků. Jinak by „Z obou stran stolu“ splnila jediná aktivita. V datech je takových řádků 20 (13 přednášek 2009 a 2010, kde se přednášející zapsal sám, a pár novějších). Do `isLetosPrihlasenVLinii()` se takové přihlášení počítá dál.
- Kola jednoho turnaje (stejné `akce_seznam.id_turnaje`) jsou **jedna aktivita** všude, kde se aktivity počítají: celkový počet, počty za ročník, „Maraton“, počty za linii a odznaky linií, naskočení jako náhradník, týmové aktivity. Hodiny zůstávají skutečným součtem všech kol. Ročník a linii má turnaj podle prvního kola (podle `zacatek`, pak `id_akce`). Slučují se jen kola, která se uživateli počítají jako účast. Instance jedné aktivity (`patri_pod`) se neslučují. (záměr)
- Starší data kola nespojují: mistrovství v DrD 2009 až 2013 má `id_turnaje` jen u části kol (2013 u žádného), takže se tam kola počítají zvlášť. Opravit to jde jen daty, ne kódem.
- Turnaj pro odznak „Turnajová horečka“ = aktivita turnajové linie (`SouhrnUcasti::TYPY_TURNAJU`: turnaje v deskovkách, mistrovství v DrD, D&D/JaD, LKD), s `id_turnaje` i bez něj. Sdílené `id_turnaje` samo turnaj nedělá: dvoudílné RPG nebo dvoudenní wargaming je jedna aktivita, ale ne turnaj.
- Interní typy včetně typu 0 (systémová, technická, brigádnická, `TYPY_MIMO_HISTORII`) se nepočítají hráči ani vypravěči.
- Vedené aktivity jsou z `akce_organizatori`; aktivita nesmí být rozpracovaný návrh (`StavAktivity::NOVA`), musí mít čas a být po konci (letošní se započte, až skončí). Od roku 2014 (`SouhrnUcasti::PRVNI_ROCNIK_SE_SPOLEHLIVYM_STAVEM`) se nepočítá ani aktivita, která zůstala publikovaná nebo připravená: vypsala se, ale neproběhla. V roce 2013 a dřív v těch stavech zůstaly i aktivity, které proběhly (2013: 11 vedených řádků), proto tam výjimka neplatí. Na uzavření ani zamčení se nečeká, staré ročníky se neuzavíraly (2010 a 2011 jsou skoro celé „aktivovaná“). Vedená kola turnaje se neslučují, každé kolo je vedená aktivita.
- Legacy linie = není v menu webu nebo není aktivní (`KatalogOdznaku::isLinieLegacy()`, volá ji i `UcastVLinii::isLegacy()`). Legacy odznak vrací `getOdznaky()` jen získaný, tipy ho vynechávají. Legacy je i odznak „Stará škola“ (ročníky před 2012).
- Prahy stupňů jsou v `KatalogOdznaku` (linie `PRAHY_LINIE`, výjimky `PRAHY_LINII`) a jsou nastavené podle anonymizované databáze: bronz má zhruba třetina až polovina lidí, kterých se odznak týká, zlato jednotky procent. Odznak má tři prahy (bronz, stříbro, zlato), nebo jeden (bez stupňů, v datech pod klíčem `zlaty`). Turnajové linie mají prahy v turnajích, ne v kolech: D&D/JaD 1/2/4 (jeden turnaj za ročník, zatím jen 2026), DrD 1/4/10 (od 2014 jeden za ročník), LKD 1/3/8 (dva až tři za ročník); s obecnými 1/5/15 by zlato v LKD neměl nikdo.
- Tipy: nejdřív nejbližší další stupně rozpracovaných odznaků, pak nevyzkoušené linie z menu, kromě těch, kde už má uživatel letos jakékoli přihlášení, které se ještě nepočítá (`SouhrnUcasti::isLetosPrihlasenVLinii()`, bere se ze stejného dotazu jako účasti); pro linie zůstávají aspoň dvě místa z pěti. Odznaky „za nejlepší ročník“ a „v řadě“ (`vTipech: false`) se v tipech nenabízejí, chybějící kus se u nich nedá přičíst.

## Stránka

- Nepřihlášený dostane `Neprihlasen` (401 se stránkou s odkazem na přihlášení), `/odznaky` je v `robots.txt` (`model/Web/RobotsTxt.php`) a mimo sitemapu (`tests/Model/Web/ModulyVSitemapeTest.php`).
- Texty modelu jsou prostý text, stránka je escapuje.
- Bez historie (`SouhrnUcasti::isPrazdny()`) se místo souhrnu ukáže výzva s odkazem na program a přihlášku a nezískané odznaky jsou sbalené v `<details>`, aby stránka nebyla zeď šedých karet.
- Stav odznaku nese text (`.odznak_stav`: „Bronzový stupeň“, „Zatím nezískaný“), barva štítu a tečky pod ním ho jen opakují; pruh postupu má vedle sebe „5 z 25“ a větu „Ještě 20 aktivit do stříbrného stupně.“
- Koncovky podle pohlaví (`byl{a}`) jsou z `Uzivatel::koncovkaDlePohlavi()`.

## Sdílení

- Získaný odznak má tlačítko „Sdílet“, souhrn (jen s historií) „Sdílet můj GameCon v číslech“ (ročníky, aktivity, hodiny, linie; odvedené aktivity ne). Nezískaný odznak tlačítko nemá.
- **Jen v prohlížeči, žádný endpoint ani veřejná stránka uživatele** (rozhodnutí): `/odznaky` zůstává soukromá a nic o uživateli není dostupné přes URL. `odznaky.js` nakreslí na canvas čtvercový obrázek 1080 × 1080 (štít překreslí z SVG karty včetně barev, které mu dal styl, takže odpovídá kartě; logo z `web/soubory/blackarrow/menu/logo.svg`, když nejde nakreslit, název písmem) a kliknutí na „Sdílet“ pod tlačítkem rozbalí vlastní volby s náhledem: „Zkopírovat obrázek“ (PNG do schránky přes `navigator.clipboard.write()` a `ClipboardItem`, jen kde to prohlížeč umí), „Stáhnout obrázek“, „Zkopírovat text“ a „Sdílet jinam…“ (`navigator.share()` se souborem, když to `navigator.canShare()` dovolí, jinak bez něj; jen kde existuje). Druhé kliknutí volby schová. Zavřená nabídka sdílení (`AbortError`) chyba není.
- **Systémové sdílení není první krok** (oprava od uživatele): na Windows existuje `navigator.share()` i v desktopovém prohlížeči a jeho nabídka nedá obrázek do schránky tak, aby šel vložit do Discordu nebo do příspěvku na Facebooku. Hlavní cesta je proto obrázek ve schránce a Ctrl+V; Facebook ani Discord nemají odkaz, který by přijal obrázek, jen adresu.
- V obrázku ani v textu nejsou osobní údaje (jméno, ID), jen odznak nebo čísla.
- **Sdílená adresa je titulka (`URL_WEBU`), ne `/odznaky`**: ta je jen pro přihlášené a příjemce by narazil na výzvu k přihlášení.
- Texty skládá server a posílá je v `data-` atributech tlačítka: `Odznak::getTextKeSdileni()` („Mám na GameConu zlatý odznak Plný program za 92 aktivit. A ty?“, bez stupňů „… odznak Stará škola …“, legacy „Mám z GameConu na památku … Pamatuješ?“), souhrn v modulu. Jednotka odznaku je ve 4. pádu, proto „za 1 vedenou aktivitu“ a ne dvojtečka s výčtem; stejné „za …“ je i v obrázku.
- Tlačítka mají v HTML `hidden` a odkryje je až skript, bez JavaScriptu se neukážou.
- Skript se vkládá přes `Modul::pridejJsSoubor()` (`defer`, verze = hash souboru), není v bundlu `ui/`, takže se kvůli němu nic nesestavuje.

## Gotchas

- Zamčení neznamená „docházka je hotová“: automat (`admin/cron.php`, `Aktivita::zamkniZacinajiciDo()`, jednou za hodinu) zamkne každou letošní aktivitu 45 minut po začátku (`AUTOMATICKY_UZAMKNOUT_AKTIVITU_X_MINUT_PO_ZACATKU`). Uzavře ji až vypravěč v online prezenci (`OnlinePrezenceAjax::ajaxUzavritAktivitu()`: zamkni, `AktivitaPrezence::uloz()`, uzavři) a `ulozNedorazivsiho()` přitom řádek nedorazivšího z `akce_prihlaseni` smaže. Neodklikávané aktivity (přednášky, doprovodný program) zůstanou zamčené napořád, proto se zamčená letos počítá. Důsledek: přihláška na aktivitu, kterou vypravěč uzavře až po jejím konci, se mezi koncem a uzavřením počítá a nedorazivšímu pak zmizí. V roce 2026 bylo po konci uzavřeno 144 z 396 uzavřených aktivit (42 víc než den po konci). Úplně by to odstranilo jen „počítat až uzavřenou“, pak by se ale letošní přednášky objevily až po přelomu ročníku.
- `SouhrnUcasti::__construct()` řádky nefiltruje (ročník, interní typy, neproběhlé vedené), spoléhá na dotazy v `nacti()`; nikde jinde se nevytváří.

- Web má `<base href>`: odkaz `href="#kotva"` vede na titulku, piš `href="odznaky#kotva"`. Ze stejného důvodu se ikony nevkládají přes `<use href="#…">`, ale cesta `d` se do každého štítu vypíše přímo (`$ikonyKategorii` v modulu).
- `navigator.share()` i zápis obrázku do schránky smí Safari volat jen přímo v obsluze kliknutí. `odznaky.js` proto písmo a logo načítá hned po načtení stránky, PNG vyrábí bez čekání (`toDataURL`, ne `toBlob`) už při rozbalení voleb a volba ho jen předá; `await` před `share()` nebo `clipboard.write()` by to na iPhonu rozbil. Schránka bere `Blob` typu `image/png`, a jen na HTTPS nebo localhostu.
- Canvas píše jen písmem, které stránka už načetla (Gilroy z `fonty.xtpl`, počká se na `document.fonts`), nic se nestahuje odjinud. Logo je SVG bez rozměrů: prohlížeč, který ho nenakreslí (nulová `naturalWidth`) nebo jím canvas „pošpiní“, dostane název napsaný písmem.
- `<details>` a `<summary>` mají na webu globální vzhled (`web/soubory/blackarrow/_spolecne/details.less`, bílý text na červené); vlastní barva textu v `summary` ho udělá nečitelným.
- LESS všech `web/soubory/blackarrow/*/*.less` skládá `perfectcache()` do jednoho souboru a překládá znovu, když je některý zdroj novější než výsledek; nový adresář stačí přidat. Lomítko počítá jako dělení (`~'1 / -1'`).
- Pořadí tipů je podle `getPostup()`: v testu stránky vyjde nahoru odznak nejblíž prahu (hodiny), ne ten s největší hodnotou.
