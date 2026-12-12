<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// Praktické informace: text stránky byl směs Markdownu a HTML (<p>, <b>, <a>, <ul>, rozbalovací
// bloky <details>), takže se v adminu špatně upravoval. Převede se do Markdownu všude, kde Markdown
// umí totéž. HTML zůstane jen tam, kde Markdown nestačí: <details>/<summary>, nadpisy s pevným id
// (<h2 id="ubytovani">, <h2 id="dotazniky">, míří na ně odkazy z přihlášky a e-mailů), obrázky
// s atributy (šířka, styl), odstavce se stylem, odkazy s target a zalomení řádku <br>.
//
// Text na ostré neznáme přesně (pořadatelé ho upravují v adminu, kopie mimo ostrou má navíc
// anonymizované e-maily), takže se nepřepisuje natvrdo uloženou verzí. Převádí se to, co z textu
// vykreslí Markdown: vykreslené HTML se projde jako DOM a zapíše zpátky jako Markdown.
// Než se nový text uloží, ověří se, že se vykreslí stejně:
// - nový text vykreslený a znovu převedený dá sám sebe (stejné prvky, atributy, odkazy i text,
//   jen <b>→<strong>, <i>→<em>, <li><p>x</p></li>→<li>x</li> a bez prázdných <p>),
// - viditelný text celé stránky (Markdown i typografie Smartyp, jak ji kreslí web) je znak po znaku stejný.
// Když jedno z toho neplatí, text zůstane, jak je. Opakované spuštění nic nezmění.
//
// Uvnitř <details> se Markdown zpracuje jen s atributem markdown="1" (MarkdownExtra jinak obsah
// bloku nechá jako HTML), proto ho mají <details> i <article> a Markdown v nich má kolem prázdné řádky.

$stranka = $this->q(<<<'SQL'
SELECT id_stranky, obsah
FROM stranky
WHERE url_stranky = 'prakticke-informace'
SQL,
)->fetch_assoc();
if (!$stranka) {
    return;
}

$prevodnik = new class {
    /** prvky, které se zapíší jako Markdown a v nichž může být Markdown (markdown="1") */
    private const KONTEJNERY = ['details', 'article'];
    /** blokové prvky; co z nich neumí Markdown, zůstane jako HTML */
    private const BLOKOVE = [
        'address', 'article', 'aside', 'blockquote', 'details', 'dialog', 'dd', 'div', 'dl', 'dt', 'fieldset',
        'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hgroup', 'hr',
        'iframe', 'legend', 'li', 'main', 'nav', 'ol', 'p', 'pre', 'section', 'summary', 'table', 'ul',
        'script', 'style', 'noscript', 'video', 'audio', 'canvas', 'object', 'svg', 'math',
    ];

    public function vykresli(string $markdown): string
    {
        return \Michelf\MarkdownExtra::defaultTransform($markdown);
    }

    /** Stejně jako markdownNoCache(), jen bez cache. */
    public function vykresliJakoWeb(string $markdown): string
    {
        return (string)\Smartyp::defaultTransform(\Michelf\MarkdownExtra::defaultTransform($markdown));
    }

    public function naMarkdown(string $html): string
    {
        $bloky = $this->bloky($this->nactiHtml($html));

        return implode("\n\n", $bloky) . "\n";
    }

    /**
     * Viditelný text bez mezer a počty prvků, které převod nesmí ztratit. Bez DOMu, aby se přišlo i na to,
     * co by parser HTML zahodil nebo přesunul (třeba za neuzavřenou značku), a tím by to chybělo v obou převodech.
     */
    public function otisk(string $html): string
    {
        preg_match_all('~<(img|a|h[1-6]|details|summary|ul|ol|li|table|iframe|video|br|hr)\b~i', $html, $prvky);
        $pocty = array_count_values(array_map('strtolower', $prvky[1]));
        ksort($pocty);

        return json_encode($pocty) . preg_replace('~\s+~u', '', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function nactiHtml(string $html): \DOMElement
    {
        $dom          = new \DOMDocument();
        $puvodniChyby = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML(
                '<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>' . $html . '</body></html>',
                LIBXML_NONET,
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($puvodniChyby);
        }
        $telo = $dom->getElementsByTagName('body')->item(0);

        return $telo instanceof \DOMElement
            ? $telo
            : throw new RuntimeException('Vykreslený text Praktických informací nešel načíst jako HTML');
    }

    /** @return list<string> */
    private function bloky(\DOMNode $rodic): array
    {
        $bloky  = [];
        $radek  = [];
        $uzavri = function () use (&$bloky, &$radek) {
            $odstavec = $this->radkovyText($this->radkove($radek));
            if ($odstavec !== '') {
                $bloky[] = $odstavec;
            }
            $radek = [];
        };
        foreach ($rodic->childNodes as $uzel) {
            if ($uzel instanceof \DOMElement && $this->jeBlokovy($uzel)) {
                $uzavri();
                $blok = $this->blok($uzel);
                if ($blok !== '') {
                    $bloky[] = $blok;
                }
            } elseif ($uzel instanceof \DOMComment) {
                $uzavri();
                $bloky[] = '<!--' . $uzel->data . '-->';
            } else {
                $radek[] = $uzel;
            }
        }
        $uzavri();

        return $bloky;
    }

    private function jeBlokovy(\DOMElement $prvek): bool
    {
        return in_array(strtolower($prvek->tagName), self::BLOKOVE, true);
    }

    private function blok(\DOMElement $prvek): string
    {
        $tag = strtolower($prvek->tagName);
        if (in_array($tag, self::KONTEJNERY, true)) {
            $vnitrek = $this->bloky($prvek);
            // <summary> hned pod <details>, Markdown odsazený prázdnými řádky
            $hlavicka = [];
            while ($vnitrek !== [] && str_starts_with($vnitrek[0], '<summary')) {
                $hlavicka[] = array_shift($vnitrek);
            }
            $otevreni = rtrim('<' . $tag . ' ' . $this->atributy($prvek)) . ' markdown="1">';
            // vnořený blok (<article> v <details>) se zavírá hned pod sebou, Markdown od značek odděluje prázdný řádek
            $konecVnorenehoBloku = $vnitrek !== [] && preg_match('~</(?:' . implode('|', self::KONTEJNERY) . ')>$~', end($vnitrek)) === 1;

            return implode("\n", [$otevreni, ...$hlavicka])
                . ($vnitrek === [] ? '' : "\n\n" . implode("\n\n", $vnitrek))
                . ($konecVnorenehoBloku ? "\n" : "\n\n") . '</' . $tag . '>';
        }
        if ($prvek->attributes->length === 0) {
            if ($tag === 'p' && !$this->maBlokovePotomky($prvek)) {
                return $this->radkovyText($this->radkove($prvek->childNodes));
            }
            if (preg_match('~^h([1-6])$~', $tag, $uroven) && !$this->maBlokovePotomky($prvek)) {
                $nadpis = $this->radkove($prvek->childNodes);
                if ($nadpis !== '' && !str_contains($nadpis, "\n") && !str_ends_with($nadpis, '#')) {
                    return str_repeat('#', (int)$uroven[1]) . ' ' . $nadpis;
                }
            }
            if ($tag === 'ul' || $tag === 'ol') {
                $seznam = $this->seznam($prvek, $tag === 'ol');
                if ($seznam !== null) {
                    return $seznam;
                }
            }
        }

        return $this->html($prvek);
    }

    private function seznam(\DOMElement $seznam, bool $cislovany): ?string
    {
        $polozky = [];
        foreach ($seznam->childNodes as $uzel) {
            if ($uzel instanceof \DOMText && trim($uzel->data, " \t\r\n") === '') {
                continue;
            }
            if (!$uzel instanceof \DOMElement || strtolower($uzel->tagName) !== 'li' || $uzel->attributes->length > 0) {
                return null;
            }
            $obsah = $this->obsahPolozky($uzel);
            if ($obsah === null || $obsah === '') {
                return null;
            }
            $znacka    = $cislovany ? (count($polozky) + 1) . '.' : '-';
            $polozky[] = $znacka . ' ' . str_replace("\n", "\n" . str_repeat(' ', strlen($znacka) + 1), $obsah);
        }

        return $polozky === [] ? null : implode("\n", $polozky);
    }

    private function obsahPolozky(\DOMElement $polozka): ?string
    {
        if (!$this->maBlokovePotomky($polozka)) {
            return $this->radkovyText($this->radkove($polozka->childNodes));
        }
        // <li><p>…</p></li> s jediným odstavcem; Markdown z něj udělá <li>…</li>
        $prvky = [];
        foreach ($polozka->childNodes as $uzel) {
            if ($uzel instanceof \DOMText && trim($uzel->data, " \t\r\n") === '') {
                continue;
            }
            $prvky[] = $uzel;
        }
        if (count($prvky) === 1
            && $prvky[0] instanceof \DOMElement
            && strtolower($prvky[0]->tagName) === 'p'
            && $prvky[0]->attributes->length === 0
            && !$this->maBlokovePotomky($prvky[0])
        ) {
            return $this->radkovyText($this->radkove($prvky[0]->childNodes));
        }

        return null;
    }

    private function maBlokovePotomky(\DOMElement $prvek): bool
    {
        foreach ($prvek->childNodes as $uzel) {
            if ($uzel instanceof \DOMComment
                || ($uzel instanceof \DOMElement && ($this->jeBlokovy($uzel) || $this->maBlokovePotomky($uzel)))
            ) {
                return true;
            }
        }

        return false;
    }

    /** Ořízne řádky a ošetří začátky řádků, které by Markdown četl jako blok (nadpis, seznam, citace…). */
    private function radkovyText(string $radkove): string
    {
        $radky = array_map(
            static fn(string $radek) => preg_replace(
                ['~^(\d+)\.(?=\s)~', '~^([#>:+|-])~', '~^\*(?=\s)~', '~ +<br>$~'],
                ['$1\\.', '\\\\$1', '\\*', '<br>'],
                trim($radek, " \t"),
            ),
            explode("\n", trim($radkove, " \t\n")),
        );
        // prázdný řádek by odstavec rozdělil na dva
        $radky = array_filter($radky, static fn(string $radek) => $radek !== '');

        // „text\n<br>\n– další“ (zalomení napsané před <br>) → „text<br>\n– další“
        return preg_replace('~\n<br>(?=\n|$)~', '<br>', implode("\n", $radky));
    }

    /** @param iterable<\DOMNode> $uzly */
    private function radkove(iterable $uzly): string
    {
        $vysledek = '';
        foreach ($uzly as $uzel) {
            $vysledek .= $this->radkovy($uzel);
        }

        return $vysledek;
    }

    private function radkovy(\DOMNode $uzel): string
    {
        if ($uzel instanceof \DOMText) {
            // zalomení řádku, jak ho autor napsal, zůstane; jinak jedna mezera
            return $this->escapuj(preg_replace_callback(
                '~[ \t\r\n]+~',
                static fn(array $mezery) => strpbrk($mezery[0], "\r\n") === false ? ' ' : "\n",
                $uzel->data,
            ));
        }
        if (!$uzel instanceof \DOMElement) {
            throw new RuntimeException('Nečekaný uzel v textu: ' . $uzel->nodeName);
        }
        if ($this->jeBlokovy($uzel)) {
            throw new RuntimeException('Blokový prvek uvnitř odstavce: ' . $uzel->tagName);
        }
        $tag       = strtolower($uzel->tagName);
        $bezAtributu = $uzel->attributes->length === 0;

        if ($tag === 'br' && $bezAtributu) {
            return "<br>\n";
        }
        if (($tag === 'b' || $tag === 'strong' || $tag === 'i' || $tag === 'em') && $bezAtributu && !$this->jeUvnitrZvyrazneni($uzel)) {
            $vnitrek = $this->radkove($uzel->childNodes);
            if (trim($vnitrek, " \n") === '') {
                return $vnitrek;
            }
            $znacka = $tag === 'b' || $tag === 'strong' ? '**' : '*';
            // **text** nesmí začínat ani končit mezerou, ta jde ven
            preg_match('~^([ \n]*)(.*?)([ \n]*)$~s', $vnitrek, $casti);

            return $casti[1] . $znacka . $casti[2] . $znacka . $casti[3];
        }
        if ($tag === 'a' && $this->maJenAtributy($uzel, ['href', 'title'])) {
            $href    = $uzel->getAttribute('href');
            $vnitrek = $this->radkove($uzel->childNodes);
            if ($href !== '' && !preg_match('~[\s()<>]~', $href) && trim($vnitrek) !== '') {
                $titulek = $uzel->hasAttribute('title') ? ' "' . str_replace('"', '&quot;', $uzel->getAttribute('title')) . '"' : '';

                return '[' . $vnitrek . '](' . $href . $titulek . ')';
            }
        }
        if ($tag === 'img' && $this->maJenAtributy($uzel, ['src', 'alt']) && $uzel->hasAttribute('src')) {
            $src = $uzel->getAttribute('src');
            if ($src !== '' && !preg_match('~[\s()<>]~', $src)) {
                return '![' . $this->escapuj($uzel->getAttribute('alt')) . '](' . $src . ')';
            }
        }

        // Markdown to neumí (atributy jako target, style, width): HTML značka, obsah dál jako Markdown
        $otevreni = rtrim('<' . $tag . ' ' . $this->atributy($uzel)) . '>';
        if (!$uzel->hasChildNodes() && in_array($tag, ['img', 'br', 'hr', 'wbr', 'input', 'source'], true)) {
            return $otevreni;
        }

        return $otevreni . $this->radkove($uzel->childNodes) . '</' . $tag . '>';
    }

    private function jeUvnitrZvyrazneni(\DOMElement $prvek): bool
    {
        for ($predek = $prvek->parentNode; $predek instanceof \DOMElement; $predek = $predek->parentNode) {
            if (in_array(strtolower($predek->tagName), ['b', 'strong', 'i', 'em'], true)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $povolene */
    private function maJenAtributy(\DOMElement $prvek, array $povolene): bool
    {
        foreach ($prvek->attributes as $atribut) {
            if (!in_array(strtolower($atribut->name), $povolene, true)) {
                return false;
            }
        }

        return true;
    }

    private function atributy(\DOMElement $prvek): string
    {
        $atributy = [];
        foreach ($prvek->attributes as $atribut) {
            if (strtolower($atribut->name) === 'markdown') {
                continue;
            }
            $atributy[] = $atribut->name . '="' . htmlspecialchars($atribut->value, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8') . '"';
        }

        return implode(' ', $atributy);
    }

    private function escapuj(string $text): string
    {
        $text = str_replace(['\\', '`', '*', '[', ']'], ['\\\\', '\\`', '\\*', '\\[', '\\]'], $text);
        // podtržítko uvnitř slova (%PRVNI_VLNA_KDY%) Markdown Extra nečte jako zvýraznění
        $text = preg_replace('~(?<![\p{L}\p{N}])_|_(?![\p{L}\p{N}])~u', '\\_', $text);
        $text = preg_replace('~&(?=#?[a-zA-Z0-9]+;)~', '&amp;', $text);

        return str_replace('<', '&lt;', $text);
    }

    /** Blok, který Markdown neumí, zůstane jako HTML (Markdown Extra blokové HTML nemění). */
    private function html(\DOMElement $prvek): string
    {
        return trim($prvek->ownerDocument->saveHTML($prvek));
    }
};

$puvodni = $stranka['obsah'];
try {
    $vykresleno = $prevodnik->vykresli($puvodni);
    $markdown   = str_replace("\n", "\r\n", $prevodnik->naMarkdown($vykresleno));
    $sedi       = $prevodnik->naMarkdown($prevodnik->vykresli($markdown)) === str_replace("\r\n", "\n", $markdown)
        && $prevodnik->otisk($prevodnik->vykresliJakoWeb($markdown)) === $prevodnik->otisk($prevodnik->vykresliJakoWeb($puvodni));
} catch (RuntimeException) {
    $sedi = false;
}
if (!$sedi || rtrim($markdown) === rtrim($puvodni)) {
    return; // převod by změnil vzhled stránky, nebo už je převedená
}

$obsahSql = "'" . $this->connection->real_escape_string($markdown) . "'";
$this->q(<<<SQL
UPDATE stranky
SET obsah = {$obsahSql}
WHERE id_stranky = {$stranka['id_stranky']}
SQL,
);
