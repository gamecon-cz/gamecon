# Moduly a podmenu administrace

TL;DR: každý soubor `admin/scripts/modules/<modul>/*.php`, jehož název nezačíná `_`, je jedna položka podmenu a všechny její vlastnosti se čtou z hlavičkového komentáře souboru (`AdminMenu` v `admin/scripts/admin-menu.php`).

## Hlavičky

- `nazev:` text tlačítka (v podmenu ho přebíjí `submenu_nazev:`) a zároveň název stránky (`$info->nazev()` v `admin/index.php`), proto bez emoji.
- `ikona:` název ikony z Font Awesome Free 6.1.1 bez předpony, např. `cart-shopping`. `admin/templates/main.xtpl` z ní udělá `<i class="fa-solid fa-fw fa-…">` před textem tlačítka.
- `pravo:` jedno právo, `prava:` víc práv oddělených čárkou (stačí kterékoli).
- Přístup: stránku smí otevřít, kdo má kterékoli právo stránky, nebo kterékoli právo vybrané podstránky (`AdminMenu::isPristupna()`, volá ho `admin/index.php`). Modul, který nabízí kus jiné stránky, se ptá `AdminMenu::isPodstrankaPristupna($u, 'aktivity', 'medailonky')`, aby práva zůstala jen v hlavičkách (záložka Uživatel takhle ukazuje fotku vypravěče z Medailonků). Čte jen hlavičky té stránky a podstránky, ne celou složku, protože ho volá i nejnavštěvovanější stránka adminu; podstránka musí být soubor, ne složka.
- `submenu_group:`, `submenu_order:` řazení a rozdělení podmenu do skupin. Položky se stejnou skupinou i pořadím mají pořadí náhodné (podle `readdir`), proto pořadí piš u všech položek skupiny.
- `submenu_skupina:` nadpis skupiny (stačí u jedné položky skupiny). Má-li ho některá položka podmenu, je podmenu ve sloupcích pod nadpisy (`#submenu.submenu-se-skupinami`, Aktivity a Web): sloupec začíná změnou skupiny a nadpis (`data-skupina`) dostane první položka, kterou uživatel vidí, takže nezmizí, když nemá právo na první položku skupiny. Bez nadpisů platí staré pravidlo, nový sloupec začíná položkou `submenu_order: 1` ve skupině vyšší než 1.
- `submenu_nazev:` jiný text v podmenu, než je `nazev:`.
- `submenu_zvyraznena: true` výrazná položka (červený okraj a text, třída `adm_submenu_item_zvyraznena`), kterou mají lidé najít; dnes Push notifikace. Ne plná červená, ta patří nebezpečnému „aktivovat hromadně“.
- `submenu_link_open_in_blank:`, `submenu_hidden:` otevření v nové záložce, skrytí položky.

## Pravidla

- Hlavička se čte jen z **prvních 2048 bajtů** souboru, drž ji nahoře.
- Každá položka podmenu i hlavního menu musí mít hlavičku `ikona:` a ikona musí existovat v `admin/files/design/font-awesome-6.1.1/css/all.css`; `nazev:` ani `submenu_nazev:` nesmí obsahovat emoji. Hlídá to `tests/Admin/AdminMenuIkonyTest.php`.
- Modul může přes proměnnou `$submenuDoplnek` (HTML, nastaví ji před koncem souboru) přidat blok vedle podmenu; používá to Přehled Aktivit pro tlačítko „aktivovat hromadně" (`aktivity/_aktivovat-vse.xtpl`). `admin/index.php` ho vloží do `.adm_submenu_doplnek` za `#submenu` a obalu dá třídu `submenu-obal-s-doplnkem`: na šířku je doplnek vlastní sloupec vpravo (nadpis „Nešmatlat“ je `::before` formuláře), na telefonu a v klasickém vzhledu pod 550 px pruh pod podmenu. Takový blok není položka podmenu, `ikona:` se ho netýká; ikonu (`fa-bolt`) nese přímo jeho šablona.
- (záměr) „Aktivovat hromadně“ aktivuje najednou všechny připravené aktivity, proto musí stát odděleně od navigace, ve vlastním sloupci, ne jako další položka pod Administrací (tam ho dočasně dalo GH-1388 a pořadatelé ho chtěli zpátky oddělené), a ani na telefonu nesmí zapadnout na konec posuvného řádku.
- (záměr) Podmenu Aktivit má v obou vzhledech sloupce podle skupin s položkami pod sebou, ne vedle sebe. Moderní vzhled bere počet sloupců (4, 2, 1) z místa vedle doplnku přes container query na `.submenu-sloupce`, ať nezůstane jedna skupina osiřelá pod třemi.
- Hlavní menu vlevo kreslí v klasickém vzhledu PNG `admin/files/design/<modul>.png`, v moderním ikonu z `ikona:` (viz [vzhled-adminu](vzhled-adminu.md)). Proto ji musí mít i moduly hlavního menu bez podmenu (`uzivatel.php`, `statistiky.php`, `napoveda.php`); hlídá to týž test.
- (záměr) Ikony z Font Awesome nahrazují emoji jen v menu (názvy a tlačítka podmenu). Emoji mimo menu, tedy v hláškách, na tlačítkách a ve stavových značkách stránek, na online prezenci i v nápovědě, zůstávají; nenahrazuj je.
