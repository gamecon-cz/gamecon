<?php

declare(strict_types=1);

namespace Gamecon\Tests\Uzivatel;

use Gamecon\Jazyk\Jazyk;
use Gamecon\Tests\Db\AbstractTestDb;
use Gamecon\Uzivatel\MedailonekKeSchvaleni;
use Gamecon\Uzivatel\MedailonekKeSchvaleniException;
use Gamecon\Uzivatel\TextOSobe;

/**
 * Schvalování textu o sobě česky i anglicky: jedno odeslání z Nastavení čeká jako jeden řádek, který drží jen jazyk,
 * který vypravěč změnil, a schválení zapíše jen ten.
 */
class MedailonekKeSchvaleniTest extends AbstractTestDb
{
    private const int ID_VYPRAVECE = 99561;
    private const int ID_ORGA = 99562;

    protected static function getSetUpBeforeClassInitQueries(): array
    {
        return [
            ...parent::getSetUpBeforeClassInitQueries(),
            sprintf(
                <<<'SQL'
INSERT INTO uzivatele_hodnoty(id_uzivatele, login_uzivatele, jmeno_uzivatele, prijmeni_uzivatele, email1_uzivatele)
VALUES
    (%1$d, 'test-schvaleni-vypravec', 'Test', 'Vypravěč', 'test-schvaleni-vypravec@example.invalid'),
    (%2$d, 'test-schvaleni-org', 'Test', 'Org', 'test-schvaleni-org@example.invalid')
SQL,
                self::ID_VYPRAVECE,
                self::ID_ORGA,
            ),
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        dbQuery(<<<'SQL'
INSERT INTO medailonky(id_uzivatele, o_sobe, o_sobe_en, drd) VALUES ($0, 'Hraju deskovky.', NULL, '')
SQL, [
            0 => self::ID_VYPRAVECE,
        ]);
    }

    public function testZmenaJenAnglickehoTextuCekaBezCeskeho(): void
    {
        self::assertTrue(MedailonekKeSchvaleni::odesli(
            self::ID_VYPRAVECE,
            new TextOSobe("Hraju deskovky.\r\n", "I play board games.\r\n"),
        ));

        $keSchvaleni = MedailonekKeSchvaleni::zUzivatele(self::ID_VYPRAVECE);
        self::assertNotNull($keSchvaleni);
        self::assertTrue($keSchvaleni->isCekajici());
        self::assertSame('Hraju deskovky.', $keSchvaleni->text->cesky);
        self::assertSame('I play board games.', $keSchvaleni->text->anglicky);
        self::assertFalse($keSchvaleni->isZmeneny(Jazyk::CESTINA));
        self::assertTrue($keSchvaleni->isZmeneny(Jazyk::ANGLICTINA));
        self::assertSame([
            'o_sobe'    => null,
            'o_sobe_en' => 'I play board games.',
        ], $this->cekajici());
        self::assertSame([
            'o_sobe'    => 'Hraju deskovky.',
            'o_sobe_en' => null,
        ], $this->zverejneny());
    }

    public function testNezmenenyJazykCekajicihoTextuJeTenZverejneny(): void
    {
        MedailonekKeSchvaleni::odesli(self::ID_VYPRAVECE, new TextOSobe('Vedu RPG.', ''));
        $this->upravVAdminu('o_sobe_en', "I run RPGs.\r\nAnd larps.");

        $keSchvaleni = MedailonekKeSchvaleni::zUzivatele(self::ID_VYPRAVECE);
        self::assertSame('Vedu RPG.', $keSchvaleni?->text->cesky);
        // formulář v Nastavení tak vypravěči ukáže text z adminu a pošle ho zpět beze změny
        self::assertSame("I run RPGs.\r\nAnd larps.", $keSchvaleni?->text->anglicky);
        $odeslano = $keSchvaleni?->getOdeslanoProFormular();
        self::assertTrue(MedailonekKeSchvaleni::odesli(
            self::ID_VYPRAVECE,
            new TextOSobe('Vedu RPG.', "I run RPGs.\nAnd larps."),
        ));
        self::assertSame($odeslano, MedailonekKeSchvaleni::zUzivatele(self::ID_VYPRAVECE)?->getOdeslanoProFormular());
        self::assertSame([
            'o_sobe'    => 'Vedu RPG.',
            'o_sobe_en' => null,
        ], $this->cekajici());
    }

    public function testSchvaleniCeskehoTextuNechaAnglickyUpravenyMezitimVAdminu(): void
    {
        $this->upravVAdminu('o_sobe_en', 'I play board games.');
        MedailonekKeSchvaleni::odesli(self::ID_VYPRAVECE, new TextOSobe('Vedu RPG.', 'I play board games.'));
        $keSchvaleni = MedailonekKeSchvaleni::zUzivatele(self::ID_VYPRAVECE);
        self::assertNotNull($keSchvaleni);
        $this->upravVAdminu('o_sobe_en', 'I play board games and run larps.');

        // organizátor měl schválení otevřené ještě s původním anglickým textem
        MedailonekKeSchvaleni::schval(
            self::ID_VYPRAVECE,
            new TextOSobe('Vedu RPG.', 'I play board games.'),
            $keSchvaleni->getOdeslanoProFormular(),
            self::ID_ORGA,
        );

        self::assertSame([
            'o_sobe'    => 'Vedu RPG.',
            'o_sobe_en' => 'I play board games and run larps.',
        ], $this->zverejneny());
    }

    public function testSchvaleniAnglickehoTextuNechaCeskyUpravenyMezitimVAdminu(): void
    {
        MedailonekKeSchvaleni::odesli(self::ID_VYPRAVECE, new TextOSobe('Hraju deskovky.', 'I play board games.'));
        $keSchvaleni = MedailonekKeSchvaleni::zUzivatele(self::ID_VYPRAVECE);
        self::assertNotNull($keSchvaleni);
        $this->upravVAdminu('o_sobe', 'Hraju deskovky a vedu larpy.');

        MedailonekKeSchvaleni::schval(
            self::ID_VYPRAVECE,
            new TextOSobe('Hraju deskovky.', 'I play board games.'),
            $keSchvaleni->getOdeslanoProFormular(),
            self::ID_ORGA,
        );

        self::assertSame([
            'o_sobe'    => 'Hraju deskovky a vedu larpy.',
            'o_sobe_en' => 'I play board games.',
        ], $this->zverejneny());
    }

    public function testSmazanyTextJeZmenaASchvaleniHoSmaze(): void
    {
        $this->upravVAdminu('o_sobe_en', 'I play board games.');

        self::assertTrue(MedailonekKeSchvaleni::odesli(self::ID_VYPRAVECE, new TextOSobe('Hraju deskovky.', '')));
        $keSchvaleni = MedailonekKeSchvaleni::zUzivatele(self::ID_VYPRAVECE);
        self::assertNotNull($keSchvaleni);
        self::assertTrue($keSchvaleni->isZmeneny(Jazyk::ANGLICTINA));
        self::assertSame([
            'o_sobe'    => null,
            'o_sobe_en' => '',
        ], $this->cekajici());

        MedailonekKeSchvaleni::schval(
            self::ID_VYPRAVECE,
            $keSchvaleni->text,
            $keSchvaleni->getOdeslanoProFormular(),
            self::ID_ORGA,
        );

        self::assertSame([
            'o_sobe'    => 'Hraju deskovky.',
            'o_sobe_en' => '',
        ], $this->zverejneny());
    }

    public function testStejneTextyJakoZverejneneCekaniZrusi(): void
    {
        MedailonekKeSchvaleni::odesli(self::ID_VYPRAVECE, new TextOSobe('Hraju deskovky.', 'I play board games.'));

        // anglický zveřejněný NULL je totéž co prázdný text z formuláře
        self::assertFalse(MedailonekKeSchvaleni::odesli(self::ID_VYPRAVECE, new TextOSobe('Hraju deskovky.', '')));
        self::assertNull(MedailonekKeSchvaleni::zUzivatele(self::ID_VYPRAVECE));
    }

    public function testStejneTextyJakoCekajiciCekajiOdPuvodnihoCasu(): void
    {
        MedailonekKeSchvaleni::odesli(self::ID_VYPRAVECE, new TextOSobe('Vedu RPG.', 'I run RPGs.'));
        $odeslano = MedailonekKeSchvaleni::zUzivatele(self::ID_VYPRAVECE)?->getOdeslanoProFormular();

        MedailonekKeSchvaleni::odesli(self::ID_VYPRAVECE, new TextOSobe("Vedu RPG.\r\n", "I run RPGs.\r\n"));
        self::assertSame($odeslano, MedailonekKeSchvaleni::zUzivatele(self::ID_VYPRAVECE)?->getOdeslanoProFormular());

        // jiný anglický text je nové odeslání
        MedailonekKeSchvaleni::odesli(self::ID_VYPRAVECE, new TextOSobe('Vedu RPG.', 'I run role-playing games.'));
        self::assertNotSame($odeslano, MedailonekKeSchvaleni::zUzivatele(self::ID_VYPRAVECE)?->getOdeslanoProFormular());
    }

    public function testSchvaleniZverejniObaTextyIUpraveneOrganizatorem(): void
    {
        MedailonekKeSchvaleni::odesli(self::ID_VYPRAVECE, new TextOSobe('Vedu RPG.', 'I run RPGs.'));
        $keSchvaleni = MedailonekKeSchvaleni::zUzivatele(self::ID_VYPRAVECE);
        self::assertNotNull($keSchvaleni);

        MedailonekKeSchvaleni::schval(
            self::ID_VYPRAVECE,
            new TextOSobe('Vedu RPG.', 'I run role-playing games.'),
            $keSchvaleni->getOdeslanoProFormular(),
            self::ID_ORGA,
        );

        self::assertSame([
            'o_sobe'    => 'Vedu RPG.',
            'o_sobe_en' => 'I run role-playing games.',
        ], $this->zverejneny());
        self::assertFalse(MedailonekKeSchvaleni::zUzivatele(self::ID_VYPRAVECE)?->isCekajici());
    }

    public function testSchvaleniOdmitneKdyzVypravecMezitimPoslalNovyAnglickyText(): void
    {
        MedailonekKeSchvaleni::odesli(self::ID_VYPRAVECE, new TextOSobe('Vedu RPG.', 'I run RPGs.'));
        $videny = MedailonekKeSchvaleni::zUzivatele(self::ID_VYPRAVECE)?->getOdeslanoProFormular();
        // DATETIME(6), ať se čas odeslání liší i na rychlém stroji
        usleep(1000);
        MedailonekKeSchvaleni::odesli(self::ID_VYPRAVECE, new TextOSobe('Vedu RPG.', 'I run larps too.'));

        try {
            MedailonekKeSchvaleni::schval(
                self::ID_VYPRAVECE,
                new TextOSobe('Vedu RPG.', 'I run RPGs.'),
                (string) $videny,
                self::ID_ORGA,
            );
            self::fail('Schválil se text, který organizátor neviděl');
        } catch (MedailonekKeSchvaleniException) {
        }
        self::assertSame([
            'o_sobe'    => 'Hraju deskovky.',
            'o_sobe_en' => null,
        ], $this->zverejneny());
    }

    /**
     * Organizátor v adminu (Aktivity → Medailonky) zveřejňuje rovnou
     */
    private function upravVAdminu(string $sloupec, string $text): void
    {
        dbUpdate('medailonky', [
            $sloupec => $text,
        ], [
            'id_uzivatele' => self::ID_VYPRAVECE,
        ]);
    }

    /**
     * @return array{o_sobe: string|null, o_sobe_en: string|null} co je uložené ke schválení, NULL = jazyk beze změny
     */
    private function cekajici(): array
    {
        return dbOneLine(<<<'SQL'
SELECT o_sobe, o_sobe_en FROM medailonky_ke_schvaleni WHERE id_uzivatele = $0
SQL, [
            0 => self::ID_VYPRAVECE,
        ]);
    }

    /**
     * @return array{o_sobe: string, o_sobe_en: string|null}
     */
    private function zverejneny(): array
    {
        return dbOneLine(<<<'SQL'
SELECT o_sobe, o_sobe_en FROM medailonky WHERE id_uzivatele = $0
SQL, [
            0 => self::ID_VYPRAVECE,
        ]);
    }
}
