**TL;DR:** Hromadné odhlašování neplatičů cronem: tři termíny odvozené od třetí vlny aktivit, časové okno a pojistky (včetně té, že odhlášení naplánované před vlnou nesmí běžet po otevření vlny, Trello 1464), pořadí odhlášení a aktivace vlny v cronu, kategorie neplatičů a e-maily kolem odhlašování.

## Vstupní body

- `model/Uzivatel/HromadneOdhlaseniNeplaticu.php` — `hromadneOdhlasit()` (samotné odhlášení), `neplaticiAKategorie()` (časové pojistky + generátor neplatičů), `overVlnaJesteNeniOtevrena()` + konstanta `NEJPOZDEJI_PO_NAPLANOVANE_VLNE_MINUT`, `odhlaseniProvedenoKdy()` a metody logu e-mailů (`cfoNotifikovan…Kdy`, `zalogujNotifikovani…`).
- `model/Uzivatel/KategorieNeplatice.php::ciselnaKategoriiNeplatice()` — kdo je neplatič.
- `model/Cas/DateTimeGamecon.php` — `prvniHromadneOdhlasovani()`, `spocitej*HromadneOdhlasovani()`, `nejblizsiHromadneOdhlasovaniKdy()`, `nejblizsiVlnaKdy()`, `VYCHOZI_PLATNOST_HROMADNYCH_AKCI_ZPETNE` (`-1 day`).
- `model/Aktivita/HromadneAkceAktivit.php` — `hromadneAktivovatAutomaticky()`, `hromadneAktivovatRucne()`, `automatickaAktivaceProvedenaKdy()`.
- Cron: `admin/cron/_cron_job.php` (pořadí jobů), `admin/cron/jobs/odhlaseni_neplaticu.php`, `aktivace_aktivit.php`, `mail_cfo_brzke_odhlaseni_neplaticu.php`, `mail_varovani_neplaticum_o_brzkem_odhlaseni.php`, `mail_cfo_nesparovane_platby.php`.
- Výjimky: `model/Uzivatel/Exceptions/` — `NevhodnyCasProHromadneOdhlasovani` (předek) a potomci `NaHromadneOdhlasovaniJeBrzy`, `NaHromadneOdhlasovaniJePozde`, `HromadneOdhlasovaniJePrilisBrzyPoVlne`, `VlnaAktivitUzBylaOtevrena`.
- Log všech hromadných akcí: tabulka `hromadne_akce_log` (`skupina`, `akce`, `kdy`) přes `Gamecon\Logger\LogHomadnychAkciTrait`.

## Termíny

| | výpočet (`DateTimeGamecon::spocitej…`) | přebití |
|---|---|---|
| 1. odhlášení | třetí vlna − 10 min (2026: vlna 1. 7. 20:26 → 20:16) | `HROMADNE_ODHLASOVANI_1` |
| 2. odhlášení | třetí vlna + 9 dní, půlnoc | `HROMADNE_ODHLASOVANI_2` |
| 3. odhlášení | **spočítané** druhé + 1 týden (přebité druhé ho neposune) | `HROMADNE_ODHLASOVANI_3` |

- Přebití = systémové nastavení (Admin → Nastavení, skupina Časy), ze kterého `SystemoveNastaveni` dělá konstanty; bez vlastní hodnoty se použije výpočet (`dejVychoziHodnoty()`). Přebití platí jen pro aktuální `ROCNIK`. Před rokem 2023 pevná data 30. 6. a 17. 7. 23:59.
- Třetí vlna sama: `TRETI_VLNA_KDY`, výchozí 1. 7. v čase z čísla roku (2026 → 20:26).
- `nejblizsiHromadneOdhlasovaniKdy(platnostZpetne)` vrátí první z termínů, který je `>= platnostZpetne` (výchozí teď − 1 den), jinak třetí. Termín tedy „platí“ ještě den poté, co nastal.

## Pojistky v `neplaticiAKategorie()` (`$kDatu` = teď, nebo simulovaný čas)

1. `NaHromadneOdhlasovaniJeBrzy` — termín je po `$kDatu`.
2. `NaHromadneOdhlasovaniJePozde` — termín je víc než den před `$kDatu`.
3. Nejbližší vlna se bere k `$kDatu − 1 den` (`nejblizsiVlnaKdy(…, false)`):
   - termín **před** vlnou (první odhlášení) → `overVlnaJesteNeniOtevrena()`: `VlnaAktivitUzBylaOtevrena`, když v logu je automatická aktivace té vlny (`automatickaAktivaceProvedenaKdy($vlnaKdy)`, akce `aktivace-<čas vlny>` ve skupině `aktivity`), **nebo** ruční hromadná aktivace od dne před vlnou, která něco aktivovala (`rucniAktivaceProvedenaKdy()`, akce `rucni-aktivace` s výsledkem > 0, `RUCNI_AKTIVACE_OTEVIRA_VLNU_OD`; kliknutí bez připravených aktivit se loguje s výsledkem 0 a vlnu neotevřelo), **nebo** je **čas spuštění požadavku** (`ted()`, ne `$kDatu`) víc než 60 min po naplánovaném čase vlny. `ted()` je pevný od startu požadavku, druhá kontrola v jobu (po stažení plateb a záloze) tak hranici může překročit asi o minutu.
   - termín **po** vlně → `HromadneOdhlasovaniJePrilisBrzyPoVlne`, je-li dřív než týden po vlně (porovnává dva naplánované časy, ne skutečný běh).

Proč pojistka stojí hlavně na záznamu aktivace (záměr): škodu dělá otevření vlny, ne naplánovaný čas. Zpožděný cron, který v jednom běhu `aktivity_hromadne` pustí odhlášení i aktivaci, je pořád pustí ve správném pořadí a odhlášení se nesmí ztratit. Ruční hromadná aktivace (tlačítko „aktivovat vše“ v modulu Aktivity, `hromadneAktivovatRucne()`) se loguje bez času vlny, proto se hledá podle času: aktivuje všechny připravené aktivity ročníku, takže den před vlnou nebo po ní je to otevření té vlny, typicky když cron nepoběží. 60 min je záloha pro chybějící záznam; aktivace jednotlivých aktivit se do `hromadne_akce_log` nezapisuje vůbec.

## Cron

- `aktivity_hromadne` (hodinový běh) v `_cron_job.php`: odhlášení neplatičů → aktivace vlny → e-mail CFO o brzkém odhlášení → varování neplatičům → nespárované platby; vše v jednom `try`. Aktivace běží až po odhlášení a neběží, když odhlášení vyhodí neočekávanou výjimku (commit 2fd4450a2, 16. 7. 2026). `NevhodnyCasProHromadneOdhlasovani` job chytí sám a skončí `return`, aktivace pak běží normálně.
- Každý job lze pustit i samostatně (`?job=odhlaseni_neplaticu` …). `_cron_na_cas.php` čeká na parametr `cas` (nejvýš 80 s), čas v minulosti job přeskočí.
- `odhlaseni_neplaticu.php`:
  1. jednou za termín: `odhlaseniProvedenoKdy()` hledá v logu akci `odhlaseni-<termín>` ve skupině `uzivatele`; existuje-li, konec (`?znovu=1` to obejde jen mimo ostrou, na locale nebo s `TEST_HROMADNE_AKCE_AKTIVIT_CRONEM_PORAD`). Záznam se zapisuje i při 0 odhlášených.
  2. suchý průchod `neplaticiAKategorie()->current()` kvůli pojistkám; `NevhodnyCas…` → jen `logs()`.
  3. stažení plateb z FIO (ať neodhlásí toho, kdo právě zaplatil), vynucená záloha DB, `hromadneOdhlasit()`, e-mail CFO `cfo_odhlaseni_neplaticu_provedeno`.
  - Při `VlnaAktivitUzBylaOtevrena` (z kterékoli z obou kontrol) odejde jednou e-mail `cfo_odhlaseni_neplaticu_preskoceno` CFO (záloha info@gamecon.cz) a na it@gamecon.cz: odhlášení neproběhlo, proč (`%duvod%` = text výjimky se všemi časy) a že neplatiče je třeba řešit ručně nebo počkat na druhé odhlášení (`%druhe_odhlasovani%`). Jednorázovost hlídá akce `email-cfo-odhlaseni-preskoceno-<termín>` ve skupině `uzivatele` (zapisuje se až po odeslání). Selhání odeslání job zaloguje a ohlásí přes `CronErrorNotifier`, ale nepustí ven, jinak by `_cron_job.php` přeskočil aktivaci vlny. Ostatní potomci `NevhodnyCas…` se jen logují.
  - Text e-mailu mluví o *prvním* odhlášení: jen to je ve výchozím nastavení naplánované před vlnou. Kdyby někdo přebil `HROMADNE_ODHLASOVANI_2` na čas před některou vlnou, e-mail by nesedl.
  - Neproběhlé odhlášení nic nezaloguje, takže další hodinové běhy pojistku vyhodnotí znovu, dokud termín nepropadne (`…JePozde`) a nejbližším se nestane další termín.

## Kategorie neplatičů (`KategorieNeplatice`)

Kontrolují se jen uživatelé s rolí `PRIHLASEN_NA_LETOSNI_GC` bez role `LETOSNI_NEODHLASOVAT`. Pořadí rozhodování:

- 7 nedlužník (`finance()->stav() >= 0`); 6 má právo nerušit objednávky (orgové, vypravěči, partneři…); 5 registroval se po termínu nebo nejvýš `NEPLATIC_POCET_DNU_PRED_VLNOU_KDY_JE_CHRANEN` dní před ním; 4 letos poslal aspoň `NEPLATIC_CASTKA_POSLAL_DOST`; 3 letos poslal něco nebo má kladný zůstatek z minulých let a nemá velký dluh (`NEPLATIC_CASTKA_VELKY_DLUH`).
- **Odhlašují se jen 1 a 2** (`melByBytOdhlasen()`):
  - 1 letos nic neposlal a (z minula nic nemá nebo má velký dluh) → `odhlasZGc()` z celého GC (mail účastníkovi, sledujícím se o uvolněném místě nepíše).
  - 2 letos poslal málo a má velký dluh → postupně ruší ubytování, LARPy, RPG, ostatní aktivity a po každém kroku přepočítá kategorii; přestane-li být 1/2, dostane e-mail `hromadne_odhlaseni_neplatic_zruseno` a zůstane přihlášený, jinak `odhlasZGc()`.
- Dluh se počítá v okamžiku běhu, ne k naplánovanému termínu: zahrnuje i aktivity přihlášené po termínu (třeba ve vlně).

## E-maily kolem odhlášení

Texty v `emailova_sablona`, viz [emailove-sablony](emailove-sablony.md). Jednorázovost každého hlídá vlastní akce v `hromadne_akce_log` (skupina `uzivatele`).

- `cfo_brzke_odhlaseni_neplaticu` — CFO se seznamem, kdo bude odhlášen; posuny `+1 hour` / `+1 day` / `+1 week`, akce `email-cfo-brzke-odhlaseni-<pořadí>-<termín>`.
- `varovani_brzke_odhlaseni_neplatic` neplatičům + `cfo_neplatici_varovani_odeslano` CFO; posun `+3 day`.
- Oba joby volají `neplaticiAKategorie()` se simulovaným `$kDatu = teď + posun`. Proto se časová záloha pojistky porovnává s časem spuštění `ted()`: se simulovaným časem by po jediném vynechaném běhu cronu varování neodešlo vůbec (okno by se zúžilo z 24 h na ~70 min). Záznamy o aktivaci platí i pro varování: po otevření vlny se varování přeskočí, což sedí (odhlášení už neproběhne).
- `cfo_odhlaseni_neplaticu_provedeno` — po odhlášení; `cfo_odhlaseni_neplaticu_preskoceno` — viz Cron.

## Gotchas

- **Incident 1. 7. 2026 (Trello 1464):** podle `hromadne_akce_log` (anonymizovaný dump `migrace/pomocne/gc_anonymizovana_databaze.sql`) otevřel vlnu ve 20:28:47 org ručně (`rucni-aktivace`, 47 aktivit), odhlášení naplánované na 20:16 pustil cron až ve 21:16:23 (60 odhlášených účastníků; podle karty 219 přihlášek 56 lidí včetně čerstvých ze třetí vlny, tři účastníci místa ztratili nadobro) a automatická aktivace hned po něm ve 21:16:24 už neaktivovala nic (`aktivace-…`, výsledek 0). Stejně ručně se vlna otevírala i 5. 6. 2025 (20:28:54): ruční otevření je běžná praxe, ne výjimka. Tehdy se kontrolovalo jen okno „ne dřív než termín, nejvýš den po“ a `…PrilisBrzyPoVlne` porovnávající dva naplánované časy; skutečný čas běhu se s vlnou nesrovnával.
- Incident proto zastaví **jen kontrola ruční aktivace**: automatická aktivace před odhlášením neproběhla a 21:16 je jen 50 min po vlně, takže by nezabrala ani šedesátiminutová záloha.
- (nejisté) Cron zjevně běží v minutu :16, tedy přesně v naplánovaný čas odhlášení (20:16:00). Běh ve 20:16 odhlášení nepustil, nejspíš proběhl o pár sekund dřív a skončil jako `NaHromadneOdhlasovaniJeBrzy`; nastavení cron-job.org v repozitáři není.
- Pojistka se týká jen termínu před nejbližší vlnou, tj. prakticky prvního odhlášení.
- Záměrně neřešeno: odhlásit jen přihlášky udělané po termínu. `akce_prihlaseni` nemá čas přihlášení (jen `akce_prihlaseni_log`), kategorie 1 se odhlašuje z celého GC (`odhlasZGc()`) a dluh by se musel počítat bez nových aktivit.
- Nastavení cron-job.org (kdy a s jakým `job`/`cas` se volá) je mimo repozitář.
