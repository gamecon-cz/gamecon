<?php

declare(strict_types=1);

namespace Gamecon\Tests\Model\Web;

use Gamecon\Web\VanocniVzhled;
use Gamecon\XTemplate\XTemplate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class VanocniVzhledTest extends TestCase
{
    /**
     * @return array<string, array{string, bool}>
     */
    public static function dny(): array
    {
        return [
            'last day before'     => ['2026-11-30 23:59:59', false],
            'first day'           => ['2026-12-01 00:00:00', true],
            'Christmas Eve'       => ['2026-12-24 18:00:00', true],
            'New Year'            => ['2027-01-01 00:00:00', true],
            'Three Kings evening' => ['2027-01-06 23:59:59', true],
            'day after'           => ['2027-01-07 00:00:00', false],
            'festival'            => ['2027-07-16 12:00:00', false],
            'another year'        => ['2031-12-24 12:00:00', true],
        ];
    }

    #[Test]
    #[DataProvider('dny')]
    public function vanocniVzhledPlatiOdProsinceDoTriKralu(string $kdy, bool $ocekavano): void
    {
        self::assertSame($ocekavano, VanocniVzhled::isVanocniCas(new \DateTimeImmutable($kdy)));
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function hlavicky(): array
    {
        return [
            'Christmas'  => ['2026-12-24', 1],
            'January'    => ['2027-01-02', 1],
            'off season' => ['2027-01-07', 0],
        ];
    }

    #[Test]
    #[DataProvider('hlavicky')]
    public function titulkaDostaneVanocniPrvkyJenVSezone(string $kdy, int $pocet): void
    {
        $sablona = new XTemplate(__DIR__ . '/../../../web/sablony/blackarrow/titulka.xtpl');

        VanocniVzhled::vypisDoSablony($sablona, new \DateTimeImmutable($kdy));
        $sablona->parse('titulka');
        $html = $sablona->text('titulka');

        self::assertSame($pocet, substr_count($html, 'gchlavicka gchlavicka-vanoce'));
        self::assertSame($pocet, substr_count($html, 'class="vanoce_snih"'));
        self::assertSame($pocet, substr_count($html, 'class="vanoce_kometa"'));
        self::assertSame($pocet * 4, substr_count($html, 'class="vanoce_smrk '));
    }
}
