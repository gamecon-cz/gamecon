<?php

declare(strict_types=1);

namespace Gamecon\Tests\web;

/**
 * Přezdívku a jméno si vyplňuje uživatel, v adminu se proto nesmí vykonat jako HTML. Totéž platí pro parametry z URL.
 */
class AdminEscapujeUdajeUzivateleTest extends AbstractTestWeb
{
    use ZadostiDoAdmina;

    private const int ID_UZIVATELE = 9861;

    private const string ZNACKA = '<i data-x="1">';

    /**
     * @var list<string>
     */
    private array $kUklidu = [];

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
INSERT INTO uzivatele_hodnoty(id_uzivatele, login_uzivatele, jmeno_uzivatele, prijmeni_uzivatele, email1_uzivatele)
VALUES ($0, $1, $1, 'Testovací', 'test-escapovani@example.invalid')
SQL,
                [self::ID_UZIVATELE, self::ZNACKA],
            ],
        ];
    }

    public function testJmenoVybranehoUzivateleSeVypiseJakoText(): void
    {
        $relace = $this->prihlas(\Uzivatel::SYSTEM_LOGIN);
        $this->vyberPracovnihoUzivatele($relace, self::ID_UZIVATELE);

        foreach (['uzivatel', 'infopult', 'prava'] as $stranka) {
            $telo = $this->stahni($relace, $stranka);

            self::assertStringNotContainsString(self::ZNACKA, $telo, $stranka);
        }
        self::assertStringContainsString(htmlspecialchars(self::ZNACKA), $this->stahni($relace, 'uzivatel'));
    }

    public function testPoznamkaNaInfopultuSeVypiseJakoText(): void
    {
        dbQuery(<<<'SQL'
UPDATE uzivatele_hodnoty SET poznamka = $0 WHERE id_uzivatele = $1
SQL, ['</textarea>' . self::ZNACKA, self::ID_UZIVATELE]);
        $relace = $this->prihlas(\Uzivatel::SYSTEM_LOGIN);
        $this->vyberPracovnihoUzivatele($relace, self::ID_UZIVATELE);

        self::assertStringNotContainsString(self::ZNACKA, $this->stahni($relace, 'infopult'));
    }

    public function testCisloPokojeSPismenemZustane(): void
    {
        dbQuery(<<<'SQL'
INSERT INTO ubytovani(id_uzivatele, den, pokoj, rok) VALUES ($0, 1, '12A', $1)
SQL, [self::ID_UZIVATELE, ROCNIK]);
        $relace = $this->prihlas(\Uzivatel::SYSTEM_LOGIN);

        self::assertStringContainsString('value="12A"', $this->stahni($relace, 'uzivatel?pokoj=12A'));
    }

    public function testParametryZUrlSeNevypisouJakoHtml(): void
    {
        $relace = $this->prihlas(\Uzivatel::SYSTEM_LOGIN);
        $parametr = rawurlencode(self::ZNACKA);

        foreach (["uzivatel?pokoj={$parametr}", "infopult?pokoj={$parametr}", "prezence?cas={$parametr}"] as $adresa) {
            self::assertStringNotContainsString(self::ZNACKA, $this->otevri($relace, $adresa)['telo'], $adresa);
        }
    }
}
