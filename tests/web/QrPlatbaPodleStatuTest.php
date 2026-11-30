<?php

declare(strict_types=1);

namespace Gamecon\Tests\web;

use Gamecon\Role\Role;
use Gamecon\Stat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * QR platba se předvybírá podle státu účastníka, na infopultu i na webu v Přehledu financí, a kdo není z Česka,
 * dostane varování, že koruny ze zahraničního účtu nejsou platba SEPA a banka si za ně strhne poplatek.
 * Slovák, který na infopultu naskenoval české QR, nás tak stál 100 Kč.
 */
class QrPlatbaPodleStatuTest extends AbstractTestWeb
{
    use ZadostiDoAdmina;

    private const int ID_INFOPULTAKA = 9531;
    private const string LOGIN_INFOPULTAKA = 'test-qr-stat-infopultak';
    private const int ID_CECHA = 9532;
    private const int ID_SLOVAKA = 9533;
    private const int ID_CIZINCE = 9534;
    /**
     * Dlužníci (záporný zůstatek z minula) vidí na webu blok s částkou k zaplacení, ostatní platbu do zásoby.
     */
    private const int ID_CECHA_S_DLUHEM = 9535;
    private const int ID_SLOVAKA_S_DLUHEM = 9536;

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
INSERT INTO uzivatele_hodnoty(id_uzivatele, login_uzivatele, jmeno_uzivatele, prijmeni_uzivatele, email1_uzivatele, stat_uzivatele)
VALUES
    ($0, $1, 'Test', 'Infopulťák', 'test-qr-stat-infopultak@example.invalid', $5),
    ($2, 'test-qr-stat-cech', 'Test', 'Čech', 'test-qr-stat-cech@example.invalid', $5),
    ($3, 'test-qr-stat-slovak', 'Test', 'Slovák', 'test-qr-stat-slovak@example.invalid', $6),
    ($4, 'test-qr-stat-cizinec', 'Test', 'Cizinec', 'test-qr-stat-cizinec@example.invalid', $7)
SQL,
                [
                    0 => self::ID_INFOPULTAKA,
                    1 => self::LOGIN_INFOPULTAKA,
                    2 => self::ID_CECHA,
                    3 => self::ID_SLOVAKA,
                    4 => self::ID_CIZINCE,
                    5 => Stat::CZ_ID,
                    6 => Stat::SK_ID,
                    7 => Stat::JINY_ID,
                ],
            ],
            [
                <<<'SQL'
INSERT INTO uzivatele_hodnoty(id_uzivatele, login_uzivatele, jmeno_uzivatele, prijmeni_uzivatele, email1_uzivatele, stat_uzivatele, zustatek)
VALUES
    ($0, 'test-qr-stat-cech-dluh', 'Test', 'Čech s dluhem', 'test-qr-stat-cech-dluh@example.invalid', $2, -500),
    ($1, 'test-qr-stat-slovak-dluh', 'Test', 'Slovák s dluhem', 'test-qr-stat-slovak-dluh@example.invalid', $3, -500)
SQL,
                [
                    0 => self::ID_CECHA_S_DLUHEM,
                    1 => self::ID_SLOVAKA_S_DLUHEM,
                    2 => Stat::CZ_ID,
                    3 => Stat::SK_ID,
                ],
            ],
            [
                <<<'SQL'
INSERT INTO uzivatele_role(id_uzivatele, id_role, posadil) VALUES ($0, $1, $0)
SQL,
                [
                    0 => self::ID_INFOPULTAKA,
                    1 => Role::LETOSNI_INFOPULT(ROCNIK),
                ],
            ],
            [
                <<<'SQL'
INSERT INTO uzivatele_role(id_uzivatele, id_role, posadil)
VALUES ($0, $5, $0), ($1, $5, $1), ($2, $5, $2), ($3, $5, $3), ($4, $5, $4)
SQL,
                [
                    0 => self::ID_CECHA,
                    1 => self::ID_SLOVAKA,
                    2 => self::ID_CIZINCE,
                    3 => self::ID_CECHA_S_DLUHEM,
                    4 => self::ID_SLOVAKA_S_DLUHEM,
                    5 => Role::PRIHLASEN_NA_LETOSNI_GC,
                ],
            ],
        ];
    }

    /**
     * @return array<string, array{0: int, 1: string, 2: ?string}>
     */
    public static function ucastniciNaInfopultu(): array
    {
        return [
            'z Česka'      => [self::ID_CECHA, 'cz', null],
            'ze Slovenska' => [self::ID_SLOVAKA, 'sk', 'Účastník je ze Slovenska'],
            'odjinud'      => [self::ID_CIZINCE, 'sepa', 'Účastník je ze zahraničí'],
        ];
    }

    #[Test]
    #[DataProvider('ucastniciNaInfopultu')]
    public function infopultPredvybereQrPodleStatuAVarujeCizince(
        int $idUcastnika,
        string $vychoziTyp,
        ?string $nadpisVarovani,
    ): void {
        $session = $this->prihlas(self::LOGIN_INFOPULTAKA);
        $this->vyberPracovnihoUzivatele($session, $idUcastnika);

        $stranka = $this->stahni($session, 'infopult');

        self::assertStringContainsString('data-qr-prepinac-plateb="' . $vychoziTyp . '"', $stranka);
        foreach (['cz', 'sk', 'sepa'] as $typ) {
            $jeVychozi = $typ === $vychoziTyp;
            self::assertMatchesRegularExpression(
                sprintf(
                    '~class="qr-platby__tlacitko%s" data-qr-tlacitko="%s" aria-pressed="%s"~',
                    $jeVychozi ? ' is-aktivni' : '',
                    $typ,
                    $jeVychozi ? 'true' : 'false',
                ),
                $stranka,
                "tlačítko {$typ} má být bez JS " . ($jeVychozi ? 'aktivní' : 'neaktivní'),
            );
            self::assertStringContainsString(
                sprintf('data-qr-karta="%s"%s>', $typ, $jeVychozi ? '' : ' hidden'),
                $stranka,
            );
        }

        if ($nadpisVarovani === null) {
            self::assertStringNotContainsString('class="warning fullwidth qr-platby__varovani"', $stranka);
        } else {
            self::assertStringContainsString('class="warning fullwidth qr-platby__varovani"', $stranka);
            self::assertStringContainsString($nadpisVarovani, $stranka);
        }
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: bool, 3: bool}>
     */
    public static function ucastniciNaWebu(): array
    {
        return [
            'z Česka bez dluhu'      => ['test-qr-stat-cech', 'cz', false, false],
            'ze Slovenska bez dluhu' => ['test-qr-stat-slovak', 'sk', true, false],
            'odjinud bez dluhu'      => ['test-qr-stat-cizinec', 'sepa', true, false],
            'z Česka s dluhem'       => ['test-qr-stat-cech-dluh', 'cz', false, true],
            'ze Slovenska s dluhem'  => ['test-qr-stat-slovak-dluh', 'sk', true, true],
        ];
    }

    #[Test]
    #[DataProvider('ucastniciNaWebu')]
    public function financeNaWebuPredvybirajiQrPodleStatuAVarujiCizince(
        string $loginUcastnika,
        string $vychoziTyp,
        bool $ocekavaVarovani,
        bool $sDluhem,
    ): void {
        $session = $this->prihlas($loginUcastnika);

        $stranka = $this->stahniVerejnou($session, parse_url(URL_WEBU, PHP_URL_PATH) . '/finance');

        // blok s dluhem ukazuje částku k zaplacení, platba do zásoby ne
        if ($sDluhem) {
            self::assertStringContainsString('<strong>Částka k zaplacení:</strong>', $stranka);
        } else {
            self::assertStringNotContainsString('<strong>Částka k zaplacení:</strong>', $stranka);
        }
        self::assertStringContainsString('data-qr-prepinac-plateb="' . $vychoziTyp . '"', $stranka);
        foreach (['cz', 'sk', 'sepa'] as $typ) {
            $jeVychozi = $typ === $vychoziTyp;
            self::assertMatchesRegularExpression(
                sprintf(
                    '~class="payment-methods__switch-button%s"\s+data-qr-tlacitko="%s"\s+aria-pressed="%s"~',
                    $jeVychozi ? ' is-aktivni' : '',
                    $typ,
                    $jeVychozi ? 'true' : 'false',
                ),
                $stranka,
                "tlačítko {$typ} má být bez JS " . ($jeVychozi ? 'aktivní' : 'neaktivní'),
            );
            self::assertStringContainsString(
                sprintf('data-qr-karta="%s"%s>', $typ, $jeVychozi ? '' : ' hidden'),
                $stranka,
            );
        }
        self::assertStringContainsString('V korunách plať jen z českého účtu.', $stranka);
        if ($ocekavaVarovani) {
            self::assertStringContainsString('class="payment-methods__varovani"', $stranka);
        } else {
            self::assertStringNotContainsString('class="payment-methods__varovani"', $stranka);
        }
    }
}
