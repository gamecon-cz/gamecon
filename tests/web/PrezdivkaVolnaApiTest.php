<?php

declare(strict_types=1);

namespace Gamecon\Tests\web;

/**
 * Napovídání volné přezdívky (`/web/api/prezdivkaVolna`) přes skutečný Apache: JSON, který čte formulář,
 * a odpověď, kterou si nikdo neuloží do mezipaměti.
 */
class PrezdivkaVolnaApiTest extends AbstractTestWeb
{
    private const string ZABRANA_PREZDIVKA = 'test-prezdivka-volna-api';

    protected static function keepSingleTestMethodDbChangesInTransaction(): bool
    {
        return false;
    }

    protected static function getSetUpBeforeClassInitQueries(): array
    {
        return [
            ...parent::getSetUpBeforeClassInitQueries(),
            [
                <<<'SQL'
INSERT INTO uzivatele_hodnoty(login_uzivatele, jmeno_uzivatele, prijmeni_uzivatele, email1_uzivatele)
VALUES ($0, 'Test', 'Přezdívka', 'test-prezdivka-volna-api@example.invalid')
SQL,
                [self::ZABRANA_PREZDIVKA],
            ],
        ];
    }

    public function testOdpoviJsonemOStavuPrezdivky(): void
    {
        $zabrana = $this->stahniVerejnouStranku('web/api/prezdivkaVolna?prezdivka=' . rawurlencode(self::ZABRANA_PREZDIVKA));

        self::assertSame(200, $zabrana['status']);
        self::assertStringStartsWith('application/json', $zabrana['contentType']);
        self::assertSame(['no-store'], $zabrana['hlavicky']['cache-control'] ?? []);
        self::assertSame('{"stav":"zabrana","hlaska":null}', $zabrana['telo']);

        $volna = $this->stahniVerejnouStranku('web/api/prezdivkaVolna?prezdivka=' . rawurlencode('Nikdo Takový'));
        self::assertSame('{"stav":"volna","hlaska":null}', $volna['telo']);

        $neplatna = $this->stahniVerejnouStranku('web/api/prezdivkaVolna?prezdivka=' . rawurlencode('nekdo@example.test'));
        self::assertSame(200, $neplatna['status']);
        self::assertSame('neplatna', json_decode($neplatna['telo'], true, flags: JSON_THROW_ON_ERROR)['stav']);
        self::assertStringContainsString('zavináč', $neplatna['telo'], 'Hláška je v UTF-8, ne jako \u escape');
    }
}
