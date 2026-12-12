<?php

declare(strict_types=1);

namespace Gamecon\Tests\Model\Web;

use Gamecon\Cas\DateTimeImmutableStrict;
use Gamecon\Jazyk\AktualniJazyk;
use Gamecon\Jazyk\Jazyk;
use Gamecon\Web\TerminGameconu;
use Gamecon\Web\TerminyGameconu;
use PHPUnit\Framework\TestCase;

class TerminyGameconuTest extends TestCase
{
    /**
     * @test
     */
    public function seradiTerminyPodleDataANejblizsiJePrvniNeprobehly(): void
    {
        $terminy = $this->terminy(new DateTimeImmutableStrict('2027-06-15 12:00:00'));

        self::assertSame(
            ['Spuštění přihlášek', 'Druhá vlna programu', 'Uzavření objednávek jídla'],
            array_map(static fn (TerminGameconu $termin) => $termin->nazev, $terminy->getTerminy()),
        );
        self::assertSame('Druhá vlna programu', $terminy->getNejblizsi()?->nazev);
    }

    /**
     * @test
     */
    public function uzaverkaDoDneProbehneAzPoPulnoci(): void
    {
        $uzaverka = new TerminGameconu('Uzavření objednávek jídla', new DateTimeImmutableStrict('2027-07-18'), doKonceDne: true);

        self::assertFalse($uzaverka->isProbehl(new DateTimeImmutableStrict('2027-07-18 23:59:00')));
        self::assertTrue($uzaverka->isProbehl(new DateTimeImmutableStrict('2027-07-19 00:00:00')));
    }

    /**
     * @test
     */
    public function probehleTerminyPreskrtneANejblizsiZvyrazni(): void
    {
        $html = $this->terminy(new DateTimeImmutableStrict('2027-06-15 12:00:00'))->getHtml();

        self::assertMatchesRegularExpression('~<li class="termin termin-probehl">.*?Spuštění přihlášek.*?proběhlo~s', $html);
        self::assertMatchesRegularExpression('~<li class="termin termin-nejblizsi">.*?Druhá vlna programu.*?Nejbližší</span> za 8 dní~s', $html);
        self::assertMatchesRegularExpression('~<li class="termin termin-budouci">.*?neděle, do půlnoci.*?Uzavření objednávek jídla.*?Potom už jen na místě~s', $html);
        self::assertStringContainsString('datetime="2027-06-23T20:00"', $html);
        self::assertStringContainsString('GameCon 2027 proběhne', $html);
        self::assertStringContainsString('22.–25. července 2027', $html);
        // rok je u každého data, i u letošního
        self::assertStringContainsString('<span class="termin_datum">23. 6. 2027</span>', $html);
        self::assertStringContainsString('<span class="termin_datum">18. 7. 2027</span>', $html);
        self::assertStringNotContainsString('<span class="termin_datum">23. 6.</span>', $html);
    }

    /**
     * @test
     */
    public function gameconPresDvaMesiceMaRokUObouDat(): void
    {
        $html = (new TerminyGameconu(
            terminy: [],
            rocnik: 2027,
            ted: new DateTimeImmutableStrict('2027-06-15 12:00:00'),
            gcOd: new DateTimeImmutableStrict('2027-07-30 12:00:00'),
            gcDo: new DateTimeImmutableStrict('2027-08-02 23:59:59'),
        ))->getHtml();

        self::assertStringContainsString('30. 7. 2027 – 2. 8. 2027', $html);
    }

    /**
     * @test
     */
    public function poGameconuJsouVsechnyTerminyProbehle(): void
    {
        $terminy = $this->terminy(new DateTimeImmutableStrict('2027-08-01 12:00:00'));
        $html = $terminy->getHtml();

        self::assertNull($terminy->getNejblizsi());
        self::assertSame(3, substr_count($html, 'termin-probehl'));
        self::assertStringContainsString('GameCon 2027 proběhl<', $html);
    }

    /**
     * @test
     */
    public function terminyKonciciVeStejnyOkamzikJsouNejblizsiVsechny(): void
    {
        $terminy = new TerminyGameconu(
            terminy: [
                new TerminGameconu('Druhá vlna odhlašování', new DateTimeImmutableStrict('2027-07-18 23:59:59')),
                new TerminGameconu('Uzavření objednávek ubytování', new DateTimeImmutableStrict('2027-07-18'), doKonceDne: true),
                new TerminGameconu('Uzavření objednávek jídla', new DateTimeImmutableStrict('2027-07-18'), doKonceDne: true),
                new TerminGameconu('Pozdější', new DateTimeImmutableStrict('2027-07-20 12:00:00')),
            ],
            rocnik: 2027,
            ted: new DateTimeImmutableStrict('2027-07-16 12:00:00'),
        );

        self::assertSame(
            [true, true, true, false],
            array_map(static fn (TerminGameconu $termin) => $terminy->isNejblizsi($termin), $terminy->getTerminy()),
        );
        self::assertSame(3, substr_count($terminy->getHtml(), 'termin-nejblizsi'));
    }

    /**
     * @test
     */
    public function uzaverkaDoPulnociATerminVNulaHodinDalsihoDneJsouNejblizsiOba(): void
    {
        // výchozí hodnoty nastavení: uzávěrka merche je den před druhou vlnou odhlašování, ta je v 0:00
        $terminy = new TerminyGameconu(
            terminy: [
                new TerminGameconu('Uzavření objednávek merche', new DateTimeImmutableStrict('2027-07-09'), doKonceDne: true),
                new TerminGameconu('Druhá vlna odhlašování', new DateTimeImmutableStrict('2027-07-10 00:00:00')),
                new TerminGameconu('Pozdější', new DateTimeImmutableStrict('2027-07-10 00:00:02')),
            ],
            rocnik: 2027,
            ted: new DateTimeImmutableStrict('2027-07-09 15:00:00'),
        );

        self::assertSame(
            [true, true, false],
            array_map(static fn (TerminGameconu $termin) => $terminy->isNejblizsi($termin), $terminy->getTerminy()),
        );
    }

    /**
     * @test
     */
    public function behemGameconuHlasiZeBezi(): void
    {
        $html = $this->terminy(new DateTimeImmutableStrict('2027-07-23 15:00:00'))->getHtml();

        self::assertStringContainsString('terminy_gc terminy_gc-bezi', $html);
        self::assertStringContainsString('GameCon 2027 právě běží', $html);
    }

    /**
     * @test
     */
    public function poPreklopeniRocnikuSLonskymiDatyNehlasiNovyRocnikJakoProbehly(): void
    {
        // ROCNIK už je 2027, v Nastavení ale zůstaly vlastní hodnoty z roku 2026
        $terminy = new TerminyGameconu(
            terminy: [new TerminGameconu('Spuštění přihlášek', new DateTimeImmutableStrict('2026-05-13 20:26:00'))],
            rocnik: 2027,
            ted: new DateTimeImmutableStrict('2026-12-03 12:00:00'),
            gcOd: new DateTimeImmutableStrict('2026-07-23 12:00:00'),
            gcDo: new DateTimeImmutableStrict('2026-07-26 23:59:59'),
        );
        $html = $terminy->getHtml();

        self::assertTrue($terminy->isTerminyZMinulehoRocniku());
        self::assertStringContainsString('GameCon 2026 proběhl<', $html);
        self::assertStringNotContainsString('GameCon 2027', $html);
        self::assertStringContainsString('Termíny ročníku 2027 doplníme', $html);
        self::assertStringContainsString('13. 5. 2026', $html); // datum z jiného roku než ročník i s rokem
    }

    /**
     * @test
     */
    public function sDatyLetosnihoRocnikuSeNicNedoplnuje(): void
    {
        $terminy = $this->terminy(new DateTimeImmutableStrict('2027-06-15 12:00:00'));

        self::assertFalse($terminy->isTerminyZMinulehoRocniku());
        self::assertStringNotContainsString('doplníme', $terminy->getHtml());
    }

    /**
     * @test
     */
    public function vAnglictineMluviAnglicky(): void
    {
        $html = AktualniJazyk::provedVJazyce(
            Jazyk::ANGLICTINA,
            fn() => $this->terminy(new DateTimeImmutableStrict('2027-06-15 12:00:00'))->getHtml(),
        );

        self::assertStringContainsString('GameCon 2027 takes place on', $html);
        self::assertStringContainsString('22–25 July 2027', $html);
        self::assertMatchesRegularExpression('~12 May 2027.*?Wednesday, 20:00.*?passed~s', $html);
        self::assertMatchesRegularExpression('~Next</span> in 8 days~', $html);
        self::assertStringContainsString('Sunday, by midnight', $html);
        self::assertDoesNotMatchRegularExpression('~proběh|Nejbližší|července|půlnoci~u', $html);
    }

    /**
     * @test
     * @dataProvider provideZaJakDlouho
     */
    public function nejblizsiTerminRekneZaJakDlouho(string $ted, Jazyk $jazyk, string $ocekavane): void
    {
        $html = AktualniJazyk::provedVJazyce(
            $jazyk,
            fn() => $this->terminy(new DateTimeImmutableStrict($ted))->getHtml(),
        );

        self::assertStringContainsString('</span> ' . $ocekavane . '</span>', $html);
    }

    /**
     * Nejbližší je druhá vlna 23. 6. 2027 ve 20:00, po ní uzávěrka jídla 18. 7. 2027 do půlnoci.
     *
     * @return array<string, array{string, Jazyk, string}>
     */
    public static function provideZaJakDlouho(): array
    {
        return [
            'za dva dny'              => ['2027-06-21 12:00:00', Jazyk::CESTINA, 'za 2 dny'],
            'zítra'                   => ['2027-06-22 23:00:00', Jazyk::CESTINA, 'zítra'],
            'dnes v čase'             => ['2027-06-23 08:00:00', Jazyk::CESTINA, 'dnes ve 20:00'],
            'za minuty'               => ['2027-06-23 19:57:00', Jazyk::CESTINA, 'za 3 minuty'],
            'uzávěrka dnes'           => ['2027-07-18 23:00:00', Jazyk::CESTINA, 'dnes'],
            'anglicky zítra'          => ['2027-06-22 23:00:00', Jazyk::ANGLICTINA, 'tomorrow'],
            'anglicky dnes v čase'    => ['2027-06-23 08:00:00', Jazyk::ANGLICTINA, 'today at 20:00'],
            'anglicky za minutu'      => ['2027-06-23 19:59:00', Jazyk::ANGLICTINA, 'in a minute'],
            'anglicky uzávěrka dnes'  => ['2027-07-18 23:00:00', Jazyk::ANGLICTINA, 'today'],
        ];
    }

    private function terminy(DateTimeImmutableStrict $ted): TerminyGameconu
    {
        return new TerminyGameconu(
            terminy: [
                new TerminGameconu('Uzavření objednávek jídla', new DateTimeImmutableStrict('2027-07-18'), doKonceDne: true, poznamka: 'Potom už jen na místě.'),
                new TerminGameconu('Druhá vlna programu', new DateTimeImmutableStrict('2027-06-23 20:00:00')),
                new TerminGameconu('Spuštění přihlášek', new DateTimeImmutableStrict('2027-05-12 20:00:00')),
            ],
            rocnik: 2027,
            ted: $ted,
            gcOd: new DateTimeImmutableStrict('2027-07-22 12:00:00'),
            gcDo: new DateTimeImmutableStrict('2027-07-25 23:59:59'),
        );
    }
}
