<?php

declare(strict_types=1);

namespace Gamecon\Tests\Model\Web;

use Gamecon\Web\NavigaceSekci;
use PHPUnit\Framework\TestCase;

class NavigaceSekciTest extends TestCase
{
    /**
     * @test
     */
    public function rozdeliStrankuPodleNadpisuDruheUrovne(): void
    {
        $navigace = new NavigaceSekci(urlStranky: 'prakticke-informace', html: <<<'HTML'
<h1>Praktické informace</h1>
<p>Úvod</p>
<h2>Důležité termíny</h2>
<p>Termíny</p>
<h2>Přihlášení na <b>GameCon</b> &amp; cena</h2>
<h3>Podnadpis</h3>
<p>Cena</p>
HTML);

        self::assertSame(
            [
                [
                    'id'     => 'dulezite-terminy',
                    'nadpis' => 'Důležité termíny',
                ],
                [
                    'id'     => 'prihlaseni-na-gamecon-cena',
                    'nadpis' => 'Přihlášení na GameCon & cena',
                ],
            ],
            $navigace->getPolozky(),
        );

        $html = $navigace->getHtml();
        self::assertMatchesRegularExpression('~^<div class="stranka_uvod"><h1>Praktické informace</h1>\s*<p>Úvod</p>\s*</div>~', $html);
        self::assertStringContainsString('<a href="prakticke-informace#prihlaseni-na-gamecon-cena">Přihlášení na GameCon &amp; cena</a>', $html);
        self::assertMatchesRegularExpression(
            '~<section class="stranka_sekce" id="prihlaseni-na-gamecon-cena"><h2>Přihlášení na <b>GameCon</b> &amp; cena</h2>\s*<h3>Podnadpis</h3>\s*<p>Cena</p>\s*</section>~',
            $html,
        );
    }

    /**
     * @test
     */
    public function idSekceNekoliduSIdVTextuAniMeziSebou(): void
    {
        $navigace = new NavigaceSekci(urlStranky: 'prakticke-informace', html: <<<'HTML'
<h2>Týmovky</h2>
<details id="tymovky"><summary>Týmovky</summary></details>
<h2>Týmovky</h2>
HTML);

        self::assertSame(['tymovky-2', 'tymovky-3'], array_column($navigace->getPolozky(), 'id'));
    }

    /**
     * @test
     */
    public function strankaBezNadpisuZustaneJakJe(): void
    {
        self::assertSame('<p>Jen text</p>', (new NavigaceSekci('<p>Jen text</p>', 'stranka'))->getHtml());
    }

    /**
     * @test
     */
    public function znackaZmiziZVykreslenehoTextu(): void
    {
        $html = markdownNoCache("# Nadpis\r\n\r\n(navigace-sekci)\r\n\r\n## Sekce");

        self::assertTrue(NavigaceSekci::isZnackaVHtml($html));
        self::assertSame("<h1>Nadpis</h1>\n\n<h2>Sekce</h2>\n", NavigaceSekci::odstranZnacku($html));
    }

    /**
     * @test
     *
     * @dataProvider textySeZnackouMimoSamostatnyOdstavec
     */
    public function znackaMimoSamostatnyOdstavecStrankuNeprepneAZustaneVidet(string $text): void
    {
        $html = markdownNoCache($text);

        self::assertFalse(NavigaceSekci::isZnackaVHtml($html));
        self::assertSame($html, NavigaceSekci::odstranZnacku($html));
        self::assertStringContainsString('(navigace-sekci)', $html);
    }

    public static function textySeZnackouMimoSamostatnyOdstavec(): array
    {
        return [
            'uprostřed věty'   => ['Navigaci zapneš řádkem (navigace-sekci) v textu.'],
            'slepená s řádkem' => ["(navigace-sekci)\r\nDalší řádek odstavce"],
            'v bloku kódu'     => ["Ukázka:\r\n\r\n    (navigace-sekci)\r\n"],
        ];
    }
}
