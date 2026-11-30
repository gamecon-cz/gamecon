<?php

declare(strict_types=1);

namespace Gamecon\Tests\Model\Uzivatel;

use Gamecon\Stat;
use Gamecon\Uzivatel\Finance;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Výchozí QR platba podle státu uživatele, stejná na webu i na infopultu. Slovák s českým QR kódem
 * by platil koruny mimo SEPA a banka by si za přijetí zahraniční platby strhla poplatek.
 */
class FinanceVychoziTypQrPlatbyTest extends TestCase
{
    /**
     * @return array<string, array{0: ?string, 1: string}>
     */
    public static function statyAVychoziQrPlatby(): array
    {
        return [
            'Česko dostane české QR v korunách'        => [Stat::CZ, 'cz'],
            'Slovensko dostane Pay by Square v eurech' => [Stat::SK, 'sk'],
            'jiný stát dostane SEPA v eurech'          => [Stat::JINY, 'sepa'],
        ];
    }

    #[Test]
    #[DataProvider('statyAVychoziQrPlatby')]
    public function vychoziQrPlatbaOdpovidaStatu(?string $kodStatu, string $ocekavanyTyp): void
    {
        self::assertSame($ocekavanyTyp, Finance::dejVychoziTypQrPlatbyProStat($kodStatu));
    }
}
