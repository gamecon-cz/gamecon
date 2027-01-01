<?php

declare(strict_types=1);

namespace Gamecon\Tests\web;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Formuláře adminu, které skládají zápis do DB z klíčů v požadavku, přijmou jen svá pole.
 */
class FormulareAdminuPrijimajiJenSvaPoleTest extends AbstractTestWeb
{
    use ZadostiDoAdmina;

    private const int ID_UCASTNIKA = 9841;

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
            sprintf(
                <<<'SQL'
INSERT INTO uzivatele_hodnoty(id_uzivatele, login_uzivatele, jmeno_uzivatele, prijmeni_uzivatele, email1_uzivatele, heslo_md5)
VALUES (%d, 'test-pole', 'Test', 'Pole', 'test-pole@example.invalid', 'puvodni')
SQL,
                self::ID_UCASTNIKA,
            ),
        ];
    }

    /**
     * @return array<string, array{string, array<string, string>}>
     */
    public static function formulare(): array
    {
        return [
            'infopult přehled' => [
                'infopult', [
                    'udaje[heslo_md5]' => 'podvrh',
                ]],
            'osobní údaje' => [
                'uzivatel', [
                    'zmenitUdaj'      => '1',
                    'udaj[heslo_md5]' => 'podvrh',
                ]],
        ];
    }

    #[DataProvider('formulare')]
    public function testSloupecMimoFormularSeNezapise(string $stranka, array $pole): void
    {
        $relace = $this->prihlas(\Uzivatel::SYSTEM_LOGIN);
        $this->vyberPracovnihoUzivatele($relace, self::ID_UCASTNIKA);

        $this->odesli($relace, $stranka, $pole);

        self::assertSame(
            'puvodni',
            dbOneCol('SELECT heslo_md5 FROM uzivatele_hodnoty WHERE id_uzivatele = $0', [self::ID_UCASTNIKA]),
        );
    }

    public function testDrivUlozenaZnackaNebraniUlozeniOstatnichUdaju(): void
    {
        dbQuery('UPDATE uzivatele_hodnoty SET login_uzivatele = $0 WHERE id_uzivatele = $1', ['Ada <3', self::ID_UCASTNIKA]);
        $relace = $this->prihlas(\Uzivatel::SYSTEM_LOGIN);
        $this->vyberPracovnihoUzivatele($relace, self::ID_UCASTNIKA);

        $this->odesli($relace, 'uzivatel', [
            'zmenitUdaj'            => '1',
            'udaj[login_uzivatele]' => 'Ada <3',
            'udaj[jmeno_uzivatele]' => 'Ada',
        ]);

        self::assertSame(
            'Ada',
            dbOneCol('SELECT jmeno_uzivatele FROM uzivatele_hodnoty WHERE id_uzivatele = $0', [self::ID_UCASTNIKA]),
        );
    }

    public function testMistnostSeZpetnymiApostrofyVKlicíNeprojde(): void
    {
        $relace = $this->prihlas(\Uzivatel::SYSTEM_LOGIN);

        $this->odesli($relace, 'aktivity/mistnosti', [
            'upravit'          => '1',
            'fields[nazev]'    => 'Zkušební',
            'fields[dvere]'    => 'A1',
            'fields[poznamka]' => '',
            'fields[poradi]'   => '999',
        ]);

        self::assertSame(
            '0',
            (string) dbOneCol('SELECT COUNT(*) FROM lokace WHERE poradi = 999'),
        );
        self::assertSame(
            '1',
            (string) dbOneCol("SELECT COUNT(*) FROM lokace WHERE nazev = 'Zkušební'"),
        );
    }
}
