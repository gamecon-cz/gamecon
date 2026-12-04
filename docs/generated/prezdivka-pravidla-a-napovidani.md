TL;DR: Jak smí vypadat přezdívka (`login_uzivatele`), jak se před uložením upraví, kdy je „stejná“ jako cizí a jak formulář registrace a Nastavení už během psaní napovídá, jestli je volná, aniž by šlo hromadně zjišťovat, kdo má účet.

## Vstupní body

- `model/Uzivatel/PravidlaPrezdivky.php` — `normalizuj()` (úprava před kontrolou a uložením) a `chybaFormatu()` (pravidla); jediné místo, odkud je bere kontrola po odeslání i napovídání
- `model/uzivatel.php::registrujUprav()` — úprava přezdívky a vyřazení nezměněné z ukládaných údajů, closure `$validaceLoginu`: prázdná, formát, zabraná
- `model/Uzivatel/KontrolaVolnePrezdivky.php` — napovídání: limit dotazů, tabulka `prezdivka_dotaz_log`
- `web/moduly/api/prezdivkaVolna.php` — `GET /api/prezdivkaVolna?prezdivka=…` → `{"stav": "volna"|"zabrana"|"neplatna"|"omezeno", "hlaska"}`, nad limitem 429
- `model/Uzivatel/Registrace.php::inputPrezdivky()` + `web/soubory/kontrola-prezdivky.js` — pole a nápověda pod ním

## Pravidla

- Přezdívka musí mít aspoň jedno písmeno nebo číslici a nesmí obsahovat `@` (přihlásit se jde přezdívkou i e-mailem, přezdívka se zavináčem by se pletla s cizím e-mailem). (záměr, karta Trello 536) Nejvýš `MAX_DELKA` (255) znaků, víc se do sloupce nevejde.
- **Úprava před kontrolou:** ořízne a sloučí mezery včetně Unicode (nezlomitelná mezera; PHP `\s` bez `/u` zná jen ASCII) a odstraní neviditelné znaky (Unicode Default_Ignorable_Code_Point vypsané ručně, IntlChar na ostré nemusí být, a prázdný znak Braillova písma). Kolace (UCA 4.0.0) některé z nich neignoruje: měkký spojovník, výplně Hangul (Unicode je vede jako písmena), nezlomitelnou mezeru na začátku a cokoli mimo základní rovinu (variation selector 17, tagy); „Drak“ s nimi by byla jiná přezdívka, na pohled stejná. Ověřeno v MariaDB. Spojovače U+200C/U+200D a variation selectory 1–16 zůstávají (perština, indická písma, emoji), kolace je ignoruje, kolizi tak odmítne unikátní klíč.
- **Zavináč i v jiných tvarech:** kolace bere plnošířkový `＠` (U+FF20) a malý `﹫` (U+FE6B) jako `@`, „jan＠example.com“ by se v databázi rovnala e-mailu, proto pravidla odmítnou i je. Ostatní pole formuláře se upravují dál jen po ASCII.
- **Jen pro novou a změněnou přezdívku.** Staré účty s `-`, `...` nebo e-mailem místo přezdívky existují a uloží zbytek údajů. „Nezměněná“ = bajtově shodná s uloženou po stejné úpravě; taková se z ukládaných údajů vyřadí, takže se nekontroluje ani nepřepíše (upravená stará přezdívka by se mohla srazit s cizí). I změna jen velikosti písmen musí pravidla splnit.
- **„Stejná přezdívka“ rozhoduje kolace `utf8mb4_czech_ci`** (unikátní klíč i `Uzivatel::zNicku()`): ignoruje velikost písmen, čárky a ů, ě, ň, ť, ď (`Fífa` = `fifa`), ale č, ř, š, ž (a ch) jsou jiná písmena (`kostrivec` ≠ `Kostřivec`). Schválně se to neřeší, přihlásit se jde i e-mailem. (záměr)
- `0` registrace bere jako prázdnou přezdívku (`empty()`), napovídání ho hlásí stejně.
- Infopult v adminu (osobní údaje) ukládá přezdívku mimo `registrujUprav()`, pravidla tam (zatím) neplatí.
- **Kontrola po odeslání hledá přezdívku i mezi e-maily** (`zNicku() ?? zEmailu()`), napovídání ne. Rozcházejí se jen u starého účtu s e-mailem bez zavináče: napovídání řekne „volná“, odeslání „zabraná“. Schválně, napovídání e-maily neověřuje.
- Přihlášený, který přezdívku smaže nebo napíše „0“: napovídání hlásí „vyber si prosím přezdívku“, `uprav()` prázdnou hodnotu zahodí a přezdívku nechá beze změny.

## Napovídání

- Jen napovídá, odeslání nikdy neblokuje; rozhoduje kontrola po odeslání.
- **Existenci přezdívky neskrývá:** prozradí ji i odeslání registrace („přezdívka už je zabraná“), které limit nemá a jedno vyřešení Altchy přijme opakovaně až do expirace (viz [obnova-hesla](obnova-hesla.md)). Napovídání se jen nesmí stát nejlevnější cestou: hledá **jen podle přezdívky, nikdy podle e-mailu**, a limituje `MAX_DOTAZU_Z_IP` dotazů za `OKNO_MINUT` na rozsah IP (stejný generovaný sloupec `ip_rozsah` jako `obnova_hesla_log`: IPv4 sama, IPv6 síť /64). Přezdívka není veřejná u každého (kdo má zobrazení „jméno a příjmení“, tu web neukazuje) a slouží i k přihlášení.
- **Limit je kompromis:** za jednou IPv4 bývá celá síť (wifi na festivalu, škola, mobilní operátor) a jeden člověk při psaní pošle 2 až 6 dotazů. Endpoint je GET se zápisem, takže limit vyčerpá i cizí stránka obrázkem s jeho adresou; následek je jen, že nápověda v síti zmizí.
- Dotaz se zapíše před počítáním a počítá se i on (souběh), odmítnutý se hned smaže. Neplatná přezdívka se do limitu nepočítá a databáze se kvůli ní neptá.
- Řádky starší než `UCHOVAVAT_DNI` maže každý přijatý dotaz; mimo sezónu tedy v tabulce zůstanou do dalšího dotazu. Tabulka je v `AnonymizovanaDatabaze::PRILIS_CITLIVE_TABULKY` (IP adresy).
- JS se ptá až po stisku klávesy / vložení (ne při načtení ani autofillu), 400 ms po posledním psaní, starší odpovědi zahodí; při každé změně nápovědu hned smaže, ať nemluví o hodnotě, která už v poli není. Serveru posílá hodnotu z pole beze změny, upraví ji až `PravidlaPrezdivky::normalizuj()`, takže nápověda mluví o přezdívce, jaká se uloží.
- Při 429, chybě sítě nebo neznámém stavu nápověda zmizí, nic nehlásí. Na vlastní přezdívku přihlášeného se neptá; kdyby se zeptal, server ji hlásí jako volnou, i když se od uložené liší jen tím, co úprava odstraní (stejně ji odeslání vezme jako nezměněnou).
- Nápověda je `<span>` uvnitř `<label>` pole, bez `aria-describedby` (čtečka ji přečte s názvem pole; s `aria-describedby` by ji četla dvakrát).

## Gotchas

- **IP na preview:** za Caddy vidí Apache adresu proxy, všichni návštěvníci jednoho preview sdílí jeden limit (stejně jako u obnovy hesla). `MAX_DOTAZU_Z_IP` dotazů za `OKNO_MINUT` od všech testerů dohromady a nápověda na preview přestane odpovídat, na ostré ne.
- **IP na ostré (nejisté):** ansible `roles/webserver/templates/apache2-custom.conf.j2` zapíná `RemoteIPHeader X-Forwarded-For` bez `RemoteIPInternalProxy`/`RemoteIPTrustedProxy`; mod_remoteip pak věří hlavičce od kohokoli a klient si může IP podvrhnout, a tím obejít limity podle IP (tento i obnovu hesla a QR přihlášení). Na serveru neověřeno.
