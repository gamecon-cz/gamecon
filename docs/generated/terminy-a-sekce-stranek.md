Harmonogram ročníku s přeškrtnutými proběhlými termíny (widget `terminy`) a rozdělení stránky z adminu na sekce s navigací vedle textu (značka `(navigace-sekci)`). Obojí dnes používá stránka Praktické informace (`/prakticke-informace`).

## Vstupní body v kódu

- `model/stranka.php` `Stranka::html()`: Markdown → widgety `(widget:nazev)` (soubory `web/widgety/<nazev>.php`) → zástupné symboly `%KLIC|datum:FORMAT_…%` → odstranění značky `(navigace-sekci)`. `Stranka::isSNavigaciSekci()` hledá značku v surovém textu, platí jen na samostatném řádku (zmínka uprostřed věty stránku nepřepne a z textu nezmizí).
- `web/moduly/stranka.php`: když stránka značku má, prožene HTML přes `NavigaceSekci`, přidá třídu `stranka-se-sekcemi` a skript `navigace-sekci.js`.
- `model/Web/TerminyGameconu.php` + `terminy-gameconu.xtpl`, widget `web/widgety/terminy.php`: harmonogram. `TerminGameconu` je jeden řádek.
- `model/Web/NavigaceSekci.php`: rozdělení podle `<h2>`, id sekcí, navigace.
- Styly `web/soubory/blackarrow/stranka/terminy.less` a `navigace-sekci.less`, skript `navigace-sekci.js`.
- Migrace `migrace/2026-12-02-233529_prakticke-informace-terminy-a-sekce.php` přepsala text stránky (blok termínů → `## Důležité termíny` + `(widget:terminy)`, značka pod `# Nadpis`).
- Migrace `migrace/2026-12-03-105051_prakticke-informace-v-markdownu.php` převedla HTML v textu stránky na Markdown (vykreslené HTML → DOM → Markdown) a uloží ho, jen když se nový text vykreslí stejně; HTML zůstalo u `<details>`/`<summary>`, nadpisů s id, obrázků a odstavců s atributy, odkazů s `target` a `<br>`.

## Pravidla

- **Každé datum na stránce má rok** („19. 7. 2027“, GameCon „22.–25. července 2027“, přes dva měsíce „30. 7. 2027 – 2. 8. 2027“), i letošní. Ve widgetu to řeší `TerminyGameconu::getDatumTerminu()`, v textu stránky se píše `%KLIC|datum:FORMAT_DATUM_STANDARD%`, ne `FORMAT_DATUM_LETOS` (migrace `…prakticke-informace-datum-s-rokem` je přepsala).
- Termíny se čtou stejně jako zástupné symboly v textu (`SystemoveNastaveni::dejVerejnouHodnotu()`), takže vlastní hodnota z Nastavení i výchozí dopočtená hodnota platí v textu i ve widgetu stejně. Chybějící nebo prázdná hodnota termín vynechá.
- Názvy a poznámky termínů jsou v kódu (`TerminyGameconu::TERMINY`), ne v adminu. Přidat termín = řádek v té konstantě.
- Uzávěrky „do dne“ (`…_LZE_OBJEDNAT_A_MENIT_DO_DNE`) platí celý den: proběhlé jsou až po 23:59:59 a ukazují se bez času („do půlnoci“). Stejně to počítá `SystemoveNastaveni::prodejUbytovaniDo()` a spol.
- „Teď“ je `SystemoveNastaveni::ted()`, ne `time()`, aby šel čas nasimulovat v testech.
- Řazení je podle okamžiku, kdy termín proběhne; nejbližší je první neproběhlý.
- Navigace sekcí je jen na vyžádání značkou: sekce `##` mají i jiné stránky (pravidla D&D, síň slávy, celohry), ty zůstávají, jak jsou.
- Id sekce je `slugify()` nadpisu; s id už použitým v textu (rozbalovací blok `<details id="tymovky">`, nadpisy `<h2 id="ubytovani">` a `<h2 id="dotazniky">`, na které míří odkazy z přihlášky, e-mailů a `web/moduly/info-po-gc.php`) se nesrazí, dostane příponu `-2`. Nadpis `<h2>` si své atributy ponechá, takže tyto kotvy dál fungují.
- Značka platí jen jako samostatný odstavec (Markdown z ní udělá `<p>(navigace-sekci)</p>`); uprostřed věty, v bloku kódu nebo slepená s dalším řádkem stránku nepřepne a zůstane vidět.
- Nejbližší jsou všechny termíny, které končí ve stejný okamžik jako první neproběhlý, s tolerancí 1 s: uzávěrka „do dne“ končí v 23:59:59 a termín v 0:00 dalšího dne je týž okamžik (výchozí uzávěrka merche je den před druhou vlnou odhlašování; uzávěrky ubytování a jídla se počítají od třetí vlny odhlašování a končí společně).
- **Po překlopení ročníku** (`ROCNIK` je nový, třeba 2027 od 23. 11. 2026) zůstávají v Nastavení vlastní hodnoty loňských termínů, dokud je pořadatelé nepřepíšou. Rok v popisku GameConu se proto bere z `GC_BEZI_OD`, ne z `ROCNIK` („GameCon 2026 proběhl“, ne „GameCon 2027 proběhl“), pod ním je „Termíny ročníku 2027 doplníme…“ (`isTerminyZMinulehoRocniku()`) a data mimo ročník mají stejně jako všechna ostatní rok.
- Odkaz zvolený kliknutím, tlačítky zpět a vpřed nebo kotvou v adrese zůstane zvýrazněný, dokud čtenář sám neposune stránku (kolečko, dotyk, klávesa, myš). Jinak by na vysokém okně vyšla podle polohy poslední sekce, protože předposlední se k horní hranici nedostane.
- Značka na stránce bez nadpisů `##` nic nezmění (žádná třída, skript ani širší sloupec).
- Pod 1000 px (telefon, tablet) je navigace jedna připíchnutá lišta „4/11 Název sekce ▾“ s červenou čarou postupu stránkou (od začátku sekcí po konec stránky); klepnutí rozbalí celý číslovaný obsah s aktuální sekcí zvýrazněnou. Vodorovný pruh pilulek s jednou a půl viditelnou sekcí byl na telefonu nepřehledný (nebylo vidět, kolik sekcí je a kde v nich čtenář je). Lištu vyrábí skript, bez skriptu zůstane pruh odkazů. Klepnutí mimo rozbalený obsah ho jen zavře, neotevře odkaz ani blok pod prstem.
- Odkazy navigace mají na serveru cestu stránky, skript je přepíše na aktuální cestu i s dotazem (`?fbclid=…`), jinak by klik stránku načetl znovu a dotaz zahodil.

## Gotchas

- **`<base href>` na kořen webu** (`web/sablony/blackarrow/index.xtpl`): holý odkaz `#sekce` vede na titulní stránku, ne na sekci. Odkazy navigace proto nesou cestu stránky (`prakticke-informace#areal`), `NavigaceSekci` ji dostává v konstruktoru. Totéž platí pro odkazy `#…` psané přímo do textu stránky. Při ověřování v prohlížeči klikat na odkazy, ne posouvat skriptem (`scrollIntoView` chybu neodhalí).

- **Markdown uvnitř `<details>` potřebuje `markdown="1"`.** Markdown Extra obsah blokového HTML (`<details>`, `<summary>`, `<article>`, `<div>`…) nezpracuje, na stránce by zůstalo doslova `**tučně**` a `[odkaz](url)`. Atribut musí mít každý blok na cestě k textu, tedy `<details markdown="1">` i `<article markdown="1">`, a Markdown uvnitř má kolem sebe prázdné řádky; `<summary>` zůstává HTML. Atribut parser z výstupu odstraní. Řádky Markdownu v bloku se neodsazují, čtyři mezery na začátku jsou blok kódu.
- **Dělí se regulárním výrazem, ne DOMem.** `<h2>` uvnitř jiného prvku (např. v `<details>`) by sekci rozřízlo uprostřed prvku. Markdown `##` dává `<h2>` vždy na nejvyšší úrovni, HTML nadpis uvnitř bloku do takové stránky nepatří.
- **Less počítá lomítko:** `grid-column: 1 / -1` přeloží na `-1`. Psát `~'1 / -1'` (stejně `calc()` s proměnnými a `min()`).
- **Pořadí Less souborů a `.stranka ol`:** `soubory/blackarrow/*/*.less` se skládají abecedně, `navigace-sekci.less` je před `stranka.less`, takže stejná specificita prohraje. `stranka.less` navíc dává `.stranka ol { padding-left: 18px }`, což by posunulo body časové osy mimo čáru a odkazy navigace mimo linku. Proto `.stranka.stranka-se-sekcemi`, `.stranka .terminy_seznam` a `.stranka .stranka_navigace ol`.
- **Hranice scrollspy** musí být pod tím, co zakrývá menu a lišta navigace (`scroll-margin-top`), jinak by sekce po kliknutí na kotvu na nízkém okně (telefon na šířku) nebyla zvýrazněná.
- **Výška menu:** menu je připíchnuté od 600 px a mezi 600 a ~1000 px má dva řádky (100 px, ne 70). Skript dosazuje skutečnou výšku do `--stranka-menu-vyska`, podle ní se odsazuje připíchnutá navigace i `scroll-margin-top` kotev.
- **Rozbalený obsah na užším okně:** výšku seznamu počítá skript z polohy lišty při otevření i při posunu stránky (s výškou z CSS by poslední sekce byly pod okrajem okna a stránku by přes seznam posunout nešlo) a při zavření ji maže, jinak by na širokém okně zkrátila sloupec navigace. Nahoře stránky lišta ještě není připíchnutá a na telefonu na šířku pod ní nezbude místo, proto ji otevření připíchne posunem stránky. Zavírá se na `pointerdown` mimo navigaci, ne na `click`: iOS Safari na klepnutí do textu nebo pozadí `click` do dokumentu neposílá. Stisk lišty (myš, prst) a klávesy v navigaci (Enter, mezerník, Escape, Tab) nesmí zrušit zvolenou sekci, posun začatý na liště (`touchmove`, kolečko, šipky) ano. Příznak „zahodit další klik“ se maže i na `pointercancel` (klepnutí se změnilo v posun a klik nepřijde) a klik z klávesnice se nezahazuje. Fokus po výběru sekce klávesnicí skončí na `body`, to je skok na kotvu podle specifikace a další Tab pokračuje v sekci; nepřesouvat ho na lištu.
- **Náhled v editoru adminu** widgety nevykresluje (jen Markdown), `(widget:terminy)` a `(navigace-sekci)` tam zůstanou jako text.
