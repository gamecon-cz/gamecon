TL;DR: Bonus vypravěčům za vedení aktivit se nikam neukládá, vždy se dopočítává. Report aktivit („Historie přihlášení na aktivity“) ho proto pro každou aktivitu dopočítá z hodnot jejího ročníku přes `HistorickeBonusyVypravecu`: do 2021 z tabulek, které byly v kódu, od 2022 z logu systémového nastavení.

## Vstupní body

- `model/Uzivatel/HistorickeBonusyVypravecu.php` — bonusy ročníku, bonus za aktivitu, vypravěči s nárokem v ročníku aktivity
- `admin/scripts/zvlastni/reporty/aktivity.php` — report (sloupce `priznany_bonus_jednomu_vypraveci`, `suma_priznanych_bonusu_vypravecum`)
- `Finance::bonusZaAktivitu()` / `Finance::bonusZaAktivituPodleBonusu()` — výběr bonusu podle délky aktivity (letošní výpočet financí beze změny)
- `SystemoveNastaveni::bonusyZaVedeniAktivityZeStandardniho()` — tabulka podle délek z bonusu za standardní aktivitu (3–5 h)
- Trello karta 1056

## Odkud se berou hodnoty

| Ročník | Bonus za 3–5 h | Zdroj |
|---|---|---|
| do 2013 | neznámý, v reportu prázdný | 130 Kč za aktivitu bez přednášek, ale jen kdo vedl aspoň dvě; na jednu aktivitu nejde přepočítat |
| 2014–2015 | 180 (1 h = 60, 2 h = 90) | git, `sdilene/finance.php` (změna 2014-05-03, před GC) |
| 2016–2020 | 220 | git (2016-05-13) |
| 2021 | 260 (13 h = 870, ne trojnásobek) | git (2021-05-17) |
| 2022–2023 | 280 | migrace `2022-05-09_02`, v logu žádná změna |
| 2024 | 380 | `systemove_nastaveni_log` |
| 2025 | 440 | log |
| 2026 | 540 | log |

- Do 2021 se berou celé tabulky, poměry mezi délkami se měnily. Od 2022 se tabulka odvozuje koeficienty z jedné hodnoty (`getActivityStandardLengthCoefficient`), stejně jako tehdy v kódu.
- Od 2022: platí poslední hodnota zapsaná do logu před koncem Gameconu ročníku (`DateTimeGamecon::spocitejKonecGameconu`). Bonus na další ročník se na ostré mění až na jaře (2024-03, 2025-05, 2026-03), takže hranice konec GC stačí. Log obsahuje i mezistavy psaní po znacích (`3`, `36`, `360`), rozhoduje poslední.
- Před první změnou v logu platí `POCATECNI_BONUS_ZA_STANDARDNI_AKTIVITU` = 280 (log vznikl 2022-06-28 a hodnotu, se kterou nastavení vzniklo, nezapsal).
- Řádky logu se změnou příznaku vlastní / veřejné mají `hodnota` NULL a přeskakují se. Příznak vlastní u bonusu nikdy vypnutý nebyl (ověřeno na záloze ostré 2026-12-02), výchozí hodnota se proto neřeší.
- Letošní a budoucí ročník (`>= SystemoveNastaveni::rocnik()`) bere aktuální nastavení, jako dřív.
- Hodnoty ověřeny na denní záloze ostré (`systemove_nastaveni_log`, 2026-12-02) a smoke během reportu nad anonymizovanou DB (výsledek odpovídá tabulce).

## Kdo měl nárok (suma za aktivitu)

- Stejné pravidlo jako `Finance::nechOrganizatorySBonusemZaVedeniAktivit` (právo pořádat aktivity a ne „bez bonusu“), ale s právy z rolí ročníku aktivity (`role_seznam.rocnik_role` = rok) a trvalých rolí (-1).
- Ročníkové role existují až od 2023. Pro starší ročníky nejde zjistit, kdo měl právo pořádat aktivity; bere se, že ho měl každý vypravěč aktivity, a vyřadí se jen ten s trvalou rolí bez bonusu.
- Trvalé role (Organizátor zdarma, Vypravěčská skupina, …) jsou jen dnešní; kdo je dostal až později, ztratí bonus i ve starších ročnících. Historie by šla vyčíst z `uzivatele_role_log`, zatím se to nedělá `(nejisté, jestli to někomu vadí)`.

## Gotchas

- `SystemoveNastaveni::bonusyZaVedeniAktivity()` má výsledek ve `static` proměnné funkce, sdílené všemi instancemi. Pro jiný ročník ho nepoužívej, slouží jen pro aktuální nastavení.
- Výpočet letošních financí (`Finance::bonusZaAktivity`, BFGR, BFSR) se nemění, ten vždy počítá letošní ročník.
