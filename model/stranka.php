<?php

use Gamecon\Aktivita\TypAktivity;
use Gamecon\Web\NavigaceSekci;

/**
 * For Doctrine entity equivalent @see \App\Entity\Page
 */
class Stranka extends DbObject
{

    protected static $tabulka = 'stranky';
    protected static $pk      = 'id_stranky';
    private ?string  $html;

    public function html()
    {
        if (!isset($this->html)) {
            $html       = markdown($this->r['obsah']);
            $html       = preg_replace_callback('@(<p>)?\(widget:([a-z\-]+)\)(</p>)?@', function ($m) {
                $w = Widget::zNazvu($m[2]);
                if ($w) {
                    return $w->html();
                }
                return 'widget neexistuje';
            }, $html);
            // naříklad %PRVNI_VLNA_KDY|datum:FORMAT_ZACATEK_UDALOSTI%
            $html       = nahradPlaceholderyZaNastaveni($html);
            $html       = NavigaceSekci::odstranZnacku($html);
            $this->html = $html;
        }
        return $this->html;
    }

    /** Jestli stránka chce sekce s navigací vedle textu, viz {@see NavigaceSekci} */
    public function isSNavigaciSekci(): bool
    {
        $obsah = (string)$this->r['obsah'];

        // levná kontrola před Markdownem; platí, jen co html() opravdu odstraní
        return str_contains($obsah, NavigaceSekci::ZNACKA)
            && NavigaceSekci::isZnackaVHtml(markdown($obsah));
    }

    public function nadpis(): string
    {
        $html = preg_quote_wildcard('<h1>~</h1>');
        $md   = '^#\s*([^#].+)$';
        if (!preg_match("@$html|$md@m", $this->r['obsah'], $matches)) {
            return '';
        }
        return $matches[1] ?: $matches[2];
    }

    public function obrazek(): string
    {
        $html = preg_quote_wildcard('<img src="~"~>');
        $md   = preg_quote_wildcard('![~](~)');
        if (!preg_match("@$html|$md@", $this->r['obsah'], $m)) {
            return '';
        }
        return $m[1] ?: $m[4];
    }

    public function poradi()
    {
        return $this->r['poradi'];
    }

    public function isRedirect(): bool
    {
        return boolval($this->r['redirect']);
    }

    public function redirectUrl(): string
    {
        return $this->r['obsah'];
    }

    /** Vrátí typ aktivit (linii) pokud stránka patří pod nějakou linii */
    public function typ()
    {
        if (preg_match('@^([^/]+)/@', $this->r['url_stranky'], $m)) {
            return TypAktivity::zUrl($m[1]);
        }

        return null;
    }

    public function url()
    {
        return $this->r['url_stranky'];
    }

    /** Absolutní URL na veřejném webu */
    public function urlNaWebu(): string
    {
        return URL_WEBU . '/' . $this->url();
    }

    static function zUrl($url = null): ?Stranka
    {
        if (!$url) {
            $url = Url::zAktualni()->cela();
        }
        return self::zWhereRadek('url_stranky = $1', [$url]);
    }

    public static function zUrlPrefixu(string $url): array
    {
        return self::zWhere('url_stranky LIKE $1', [$url . '/%']);
    }

    static function zVsech(bool $zCache = false): array
    {
        return self::zWhere('1 ORDER BY url_stranky');
    }

}
