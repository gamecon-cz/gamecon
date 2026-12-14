<?php

declare(strict_types=1);

namespace Gamecon\Web;

use Gamecon\Jazyk\Jazyk;

/**
 * Rozdělí vykreslenou stránku z adminu na sekce podle nadpisů `<h2>` a sestaví k nim navigaci, která
 * na širokém monitoru stojí vedle textu a na telefonu nad ním (zvýraznění aktuální sekce dělá
 * `web/soubory/blackarrow/stranka/navigace-sekci.js`).
 *
 * Zapíná se značkou {@see ZNACKA} jako samostatným odstavcem textu stránky (prázdný řádek před i za),
 * ostatní stránky zůstávají, jak jsou. Text před prvním nadpisem `<h2>` (typicky `<h1>`) zůstane nad sekcemi.
 */
final class NavigaceSekci
{
    public const ZNACKA = '(navigace-sekci)';

    /**
     * Platí jen samostatný odstavec, který Markdown z řádku se značkou udělá. Zmínka uprostřed věty, značka
     * v bloku kódu nebo slepená s dalším řádkem stránku nepřepne a zůstane v textu vidět, ať si toho editor všimne.
     */
    private const VZOR_ZNACKY_V_HTML = '~<p>\(navigace-sekci\)</p>\s*~';
    private const VZOR_NADPISU = '~<h2(?<atributy>\s[^>]*)?>(?<nadpis>.*?)</h2>~is';

    private string $uvod = '';
    /** @var list<array{id: string, nadpis: string, html: string}> */
    private array $sekce = [];

    /**
     * @param string $urlStranky cesta stránky na webu (`prakticke-informace`): web má `<base href>` na kořen,
     *                           holý odkaz `#sekce` by tedy vedl na titulní stránku
     * @param Jazyk|null $jazykObsahu jazyk textu stránky, v něm je popisek navigace (položky jsou nadpisy z textu);
     *                                null je jazyk požadavku
     */
    public function __construct(
        string                  $html,
        private readonly string $urlStranky,
        private readonly ?Jazyk $jazykObsahu = null,
    ) {
        $this->rozdel($html);
    }

    /** Jestli vykreslené HTML stránky (před {@see odstranZnacku()}) obsahuje značku */
    public static function isZnackaVHtml(string $html): bool
    {
        return preg_match(self::VZOR_ZNACKY_V_HTML, $html) === 1;
    }

    /** Odstraní značku z vykresleného HTML */
    public static function odstranZnacku(string $html): string
    {
        return preg_replace(self::VZOR_ZNACKY_V_HTML, '', $html);
    }

    /**
     * @return list<array{id: string, nadpis: string}> nadpis jako prostý text
     */
    public function getPolozky(): array
    {
        return array_map(
            static fn(array $sekce) => ['id' => $sekce['id'], 'nadpis' => $sekce['nadpis']],
            $this->sekce,
        );
    }

    public function getHtml(): string
    {
        if ($this->sekce === []) {
            return $this->uvod;
        }

        $polozky = '';
        foreach ($this->sekce as $sekce) {
            $polozky .= '<li><a href="' . htmlspecialchars($this->urlStranky . '#' . $sekce['id']) . '">'
                . htmlspecialchars($sekce['nadpis']) . '</a></li>';
        }
        $sekce = '';
        foreach ($this->sekce as $jednaSekce) {
            $sekce .= '<section class="stranka_sekce" id="' . htmlspecialchars($jednaSekce['id']) . '">'
                . $jednaSekce['html'] . '</section>';
        }

        return '<div class="stranka_uvod">' . $this->uvod . '</div>'
            . '<div class="stranka_sekce-obal">'
            . '<nav class="stranka_navigace" aria-label="' . htmlspecialchars(t('stranka.navigace_sekci', [], $this->jazykObsahu)) . '"><ol>' . $polozky . '</ol></nav>'
            . '<div class="stranka_sekce-obsah">' . $sekce . '</div>'
            . '</div>';
    }

    private function rozdel(string $html): void
    {
        $casti = preg_split(self::VZOR_NADPISU, $html, -1, PREG_SPLIT_OFFSET_CAPTURE);
        preg_match_all(self::VZOR_NADPISU, $html, $nadpisy, PREG_SET_ORDER);

        $this->uvod = $casti[0][0];
        // id v textu stránky (rozbalovací bloky jako #tymovky, #dotazniky) musí zůstat jedinečná
        preg_match_all('~\sid=["\']([^"\']+)["\']~i', $html, $pouzitaId);
        $obsazenaId = array_fill_keys($pouzitaId[1], true);

        foreach ($nadpisy as $index => $nadpis) {
            $text              = trim(html_entity_decode(strip_tags($nadpis['nadpis']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $id                = self::jedinecneId($text, $obsazenaId);
            $obsazenaId[$id]   = true;

            $this->sekce[] = [
                'id'     => $id,
                'nadpis' => $text,
                'html'   => $nadpis[0] . $casti[$index + 1][0],
            ];
        }
    }

    /**
     * @param array<string, true> $obsazenaId
     */
    private static function jedinecneId(string $text, array $obsazenaId): string
    {
        $zaklad = slugify($text) ?: 'sekce';
        $id     = $zaklad;
        for ($i = 2; isset($obsazenaId[$id]); $i++) {
            $id = $zaklad . '-' . $i;
        }

        return $id;
    }
}
