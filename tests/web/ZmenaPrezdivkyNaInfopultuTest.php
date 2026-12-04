<?php

declare(strict_types=1);

namespace Gamecon\Tests\web;

use Gamecon\Admin\FormularPracovnihoUzivatele;
use Gamecon\Role\Role;
use Gamecon\Uzivatel\ZmenaPrezdivkyVAdminu;

/**
 * Infopulťák mění účastníkovi přezdívku v osobních údajích na Infopultu: nevyhovující ani zabraná se neuloží
 * (a s ní ani nic dalšího z formuláře), nezměněná stará nevyhovující nebrání uložení ostatních údajů.
 * Přes skutečnou administraci.
 *
 * Každý test má vlastního účastníka, aby nezávisel na pořadí testů.
 */
class ZmenaPrezdivkyNaInfopultuTest extends AbstractTestWeb
{
    use ZadostiDoAdmina;

    private const int ID_INFOPULTAKA = 9971;
    private const int ID_NEVYHOVUJICI = 9972;
    private const int ID_ZABRANA = 9973;
    private const int ID_STARA = 9974;
    private const int ID_PLATNA = 9975;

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
INSERT INTO uzivatele_hodnoty(id_uzivatele, login_uzivatele, jmeno_uzivatele, prijmeni_uzivatele, email1_uzivatele, pohlavi)
VALUES
    (%1$d, 'test-prezdivka-infopultak', 'Test', 'Infopulťák', 'test-prezdivka-infopultak@example.invalid', 'f'),
    (%2$d, 'test-prezdivka-nevyhovujici', 'Test', 'Nevyhovující', 'test-prezdivka-nevyhovujici@example.invalid', 'm'),
    (%3$d, 'test-prezdivka-zabrana', 'Test', 'Zabraná', 'test-prezdivka-zabrana@example.invalid', 'm'),
    (%4$d, '-', 'Test', 'Stará', 'test-prezdivka-stara@example.invalid', 'f'),
    (%5$d, 'test-prezdivka-platna', 'Test', 'Platná', 'test-prezdivka-platna@example.invalid', 'm')
SQL,
                self::ID_INFOPULTAKA,
                self::ID_NEVYHOVUJICI,
                self::ID_ZABRANA,
                self::ID_STARA,
                self::ID_PLATNA,
            ),
            [
                <<<'SQL'
INSERT INTO uzivatele_role(id_uzivatele, id_role, posadil) VALUES ($0, $1, $0)
SQL,
                [
                    0 => self::ID_INFOPULTAKA,
                    1 => Role::LETOSNI_INFOPULT(ROCNIK),
                ],
            ],
        ];
    }

    /**
     * @test
     */
    public function nevyhovujiciPrezdivkaSeNeulozi(): void
    {
        $session = $this->prihlas('test-prezdivka-infopultak');
        $this->vyberPracovnihoUzivatele($session, self::ID_NEVYHOVUJICI);

        self::assertSame(303, $this->ulozUdaje($session, self::ID_NEVYHOVUJICI, 'jan@novak', 'Jan'));

        self::assertSame(
            ['test-prezdivka-nevyhovujici', 'Test'],
            $this->getPrezdivkaAJmeno(self::ID_NEVYHOVUJICI),
            's nevyhovující přezdívkou se neuloží nic z formuláře',
        );
        self::assertStringContainsString(
            'Přezdívka nesmí obsahovat zavináč, ať se nedá splést s e-mailem.',
            $this->stahni($session, 'infopult'),
        );
    }

    /**
     * @test
     */
    public function zabranaPrezdivkaSeNeuloziASpravnouHlaskou(): void
    {
        $session = $this->prihlas('test-prezdivka-infopultak');
        $this->vyberPracovnihoUzivatele($session, self::ID_ZABRANA);

        self::assertSame(303, $this->ulozUdaje($session, self::ID_ZABRANA, 'test-prezdivka-platna', 'Test'));

        self::assertSame(['test-prezdivka-zabrana', 'Test'], $this->getPrezdivkaAJmeno(self::ID_ZABRANA));
        $stranka = $this->stahni($session, 'infopult');
        self::assertStringContainsString(
            sprintf('Přezdívka už je zabraná, má ji Test Platná (ID %d).', self::ID_PLATNA),
            $stranka,
        );
        self::assertStringNotContainsString('Uživatel se stejným e-mailem již existuje.', $stranka);
    }

    /**
     * @test
     */
    public function staraNevyhovujiciPrezdivkaNebraniUlozeniOstatnichUdaju(): void
    {
        $session = $this->prihlas('test-prezdivka-infopultak');
        $this->vyberPracovnihoUzivatele($session, self::ID_STARA);

        self::assertSame(303, $this->ulozUdaje($session, self::ID_STARA, '-', 'Stanislava'));

        self::assertSame(['-', 'Stanislava'], $this->getPrezdivkaAJmeno(self::ID_STARA));
    }

    /**
     * @test
     */
    public function platnaPrezdivkaSeUloziOrezana(): void
    {
        $session = $this->prihlas('test-prezdivka-infopultak');
        $this->vyberPracovnihoUzivatele($session, self::ID_PLATNA);

        self::assertSame(303, $this->ulozUdaje($session, self::ID_PLATNA, '  Žluťoučký   kůň ', 'Test'));

        self::assertSame(['Žluťoučký kůň', 'Test'], $this->getPrezdivkaAJmeno(self::ID_PLATNA));
        self::assertStringNotContainsString(ZmenaPrezdivkyVAdminu::ZABRANA, $this->stahni($session, 'infopult'));
    }

    private function ulozUdaje(string $session, int $idUzivatele, string $prezdivka, string $jmeno): int
    {
        // curl pole v poli neumí, udaj[…] proto posíláme jako hotové tělo požadavku
        return $this->odesli($session, 'infopult', http_build_query([
            'zmenitUdaj'                         => 'uložit',
            FormularPracovnihoUzivatele::POST_ID => $idUzivatele,
            'udaj'                               => [
                'login_uzivatele' => $prezdivka,
                'jmeno_uzivatele' => $jmeno,
            ],
        ]));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function getPrezdivkaAJmeno(int $idUzivatele): array
    {
        $radek = dbOneLine(<<<'SQL'
SELECT login_uzivatele, jmeno_uzivatele FROM uzivatele_hodnoty WHERE id_uzivatele = $0
SQL, [
            0 => $idUzivatele,
        ]);

        return [$radek['login_uzivatele'], $radek['jmeno_uzivatele']];
    }
}
