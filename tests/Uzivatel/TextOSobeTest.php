<?php

declare(strict_types=1);

namespace Gamecon\Tests\Uzivatel;

use Gamecon\Jazyk\AktualniJazyk;
use Gamecon\Jazyk\Jazyk;
use Gamecon\Uzivatel\TextOSobe;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TextOSobeTest extends TestCase
{
    protected function tearDown(): void
    {
        AktualniJazyk::reset();
        parent::tearDown();
    }

    /**
     * @return array<string, array{string, string|null, Jazyk, Jazyk|null}>
     */
    public static function provideTextyAJazykStranky(): array
    {
        return [
            'oba, česká stránka'          => ['Hraju', 'I play', Jazyk::CESTINA, Jazyk::CESTINA],
            'oba, anglická stránka'       => ['Hraju', 'I play', Jazyk::ANGLICTINA, Jazyk::ANGLICTINA],
            'jen česky, anglická stránka' => ['Hraju', null, Jazyk::ANGLICTINA, Jazyk::CESTINA],
            'jen česky, česká stránka'    => ['Hraju', '', Jazyk::CESTINA, Jazyk::CESTINA],
            // zahraniční vypravěč napíše jen anglicky
            'jen anglicky, česká stránka'    => ['', 'I play', Jazyk::CESTINA, Jazyk::ANGLICTINA],
            'jen anglicky, anglická stránka' => ['', 'I play', Jazyk::ANGLICTINA, Jazyk::ANGLICTINA],
            // formulář adminu ukládá prázdný text, i jen s mezerami
            'mezery se počítají za prázdné' => ["  \n", 'I play', Jazyk::CESTINA, Jazyk::ANGLICTINA],
            'nic'                           => ['', null, Jazyk::ANGLICTINA, null],
        ];
    }

    #[DataProvider('provideTextyAJazykStranky')]
    public function testWebUkazeTextVJazyceStrankyJinakTenDruhy(
        string $cesky,
        ?string $anglicky,
        Jazyk $jazykStranky,
        ?Jazyk $ocekavanyJazyk,
    ): void {
        self::assertSame($ocekavanyJazyk, (new TextOSobe($cesky, $anglicky))->getJazykNaWebu($jazykStranky));
    }

    public function testBezJazykaStrankyRozhodujeJazykPozadavku(): void
    {
        $text = new TextOSobe('Hraju', 'I play');

        self::assertSame(Jazyk::CESTINA, $text->getJazykNaWebu());
        AktualniJazyk::nastav(Jazyk::ANGLICTINA);
        self::assertSame(Jazyk::ANGLICTINA, $text->getJazykNaWebu());
        self::assertStringContainsString('I play', $text->getHtmlNaWebu());
    }

    public function testCeskaNahradaNaAnglickeStranceMaLangCs(): void
    {
        $text = new TextOSobe('Hraju', '');

        self::assertSame(' lang="cs"', $text->getAtributLang(Jazyk::ANGLICTINA));
        self::assertSame('', $text->getAtributLang(Jazyk::CESTINA));
        self::assertStringContainsString('Hraju', $text->getHtmlNaWebu(Jazyk::ANGLICTINA));
    }

    public function testAnglickyTextMaLangEnVzdy(): void
    {
        $jenAnglicky = new TextOSobe('', 'I play');

        self::assertSame(' lang="en"', $jenAnglicky->getAtributLang(Jazyk::CESTINA));
        // obsah kolem může být česky i na anglické stránce (nepřeložená stránka z CMS s widgetem vypravěčů)
        self::assertSame(' lang="en"', $jenAnglicky->getAtributLang(Jazyk::ANGLICTINA));
        self::assertSame('', (new TextOSobe('', ''))->getAtributLang(Jazyk::ANGLICTINA));
    }

    public function testTypografiePodleJazykaTextuNeStranky(): void
    {
        $text = new TextOSobe('Hraju "hororové" hry ' . uniqid(), 'I play "horror" games ' . uniqid());

        self::assertStringContainsString('„hororové“', $text->getHtmlNaWebu(Jazyk::CESTINA));
        self::assertStringContainsString('“horror”', $text->getHtmlNaWebu(Jazyk::ANGLICTINA));
        // česká náhrada na anglické stránce má české uvozovky
        self::assertStringContainsString(
            '„hororové“',
            (new TextOSobe($text->cesky, null))->getHtmlNaWebu(Jazyk::ANGLICTINA),
        );
        // anglický text bez českého na české stránce anglické
        self::assertStringContainsString(
            '“horror”',
            (new TextOSobe('', $text->anglicky))->getHtmlNaWebu(Jazyk::CESTINA),
        );
    }

    public function testHtmlJeVycistene(): void
    {
        self::assertStringNotContainsString(
            '<script',
            (new TextOSobe('', 'Hi <script>alert(1)</script>'))->getHtmlNaWebu(Jazyk::ANGLICTINA),
        );
    }

    public function testStejnyTextPoSjednoceniKoncuRadku(): void
    {
        $zAdminu = new TextOSobe("Řádek\r\n\r\nDalší\r\n", null);

        self::assertTrue($zAdminu->isStejnyJako(new TextOSobe("Řádek\n\nDalší", '')));
        self::assertFalse($zAdminu->isStejnyJako(new TextOSobe("Řádek\n\nDalší", 'Line')));
    }
}
