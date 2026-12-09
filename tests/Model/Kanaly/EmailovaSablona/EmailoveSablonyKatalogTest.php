<?php

declare(strict_types=1);

namespace Gamecon\Tests\Model\Kanaly\EmailovaSablona;

use Gamecon\Jazyk\Jazyk;
use Gamecon\Kanaly\EmailovaSablona\EmailovaSablonaRepository;
use Gamecon\Kanaly\EmailovaSablona\EmailovaSablonaValidator;
use Gamecon\Kanaly\EmailovaSablona\EmailovaSablonaVykreslovac;
use Gamecon\Kanaly\EmailovaSablona\EmailoveSablonyKatalog;
use Gamecon\Kanaly\EmailovaSablona\KodEmailoveSablonyEnum;
use Gamecon\Kanaly\EmailovaSablona\SystemoveHodnotyProSablony;
use Gamecon\SystemoveNastaveni\SystemoveNastaveni;
use Gamecon\Tests\Db\AbstractTestDb;

/**
 * The catalog in code and the default wording seeded by the migration must match, otherwise
 * an e-mail would either be missing in the admin or could not be sent.
 */
class EmailoveSablonyKatalogTest extends AbstractTestDb
{
    /**
     * @test
     */
    public function kazdaSablonaZKataloguMaVDatabaziVyplnenyRadek(): void
    {
        $ulozene = (new EmailovaSablonaRepository())->vsechny();

        foreach (array_keys(EmailoveSablonyKatalog::vsechny()) as $kod) {
            self::assertArrayHasKey($kod, $ulozene, "Migrace nezaložila výchozí znění šablony '{$kod}'");
            self::assertTrue($ulozene[$kod]->jeVyplnena(), "Šablona '{$kod}' je prázdná");
        }
    }

    /**
     * @test
     */
    public function kazdyKodMaVKatalozeDefiniciKromeVlastnihoZneniUpominky(): void
    {
        $kodyBezDefinice = array_filter(
            KodEmailoveSablonyEnum::cases(),
            static fn (KodEmailoveSablonyEnum $kod) => ! EmailoveSablonyKatalog::existuje($kod),
        );

        self::assertSame([KodEmailoveSablonyEnum::UPOMINKA_VLASTNI], array_values($kodyBezDefinice));
    }

    /**
     * @test
     */
    public function vDatabaziNeniSablonaKteraNeniVKatalogu(): void
    {
        // Straight from the table: the repository skips a row whose code is not a case of the enum
        $ulozene = array_column(dbFetchAll('SELECT kod FROM emailova_sablona'), 'kod');

        self::assertSame([], array_values(array_diff($ulozene, array_keys(EmailoveSablonyKatalog::vsechny()))));
    }

    /**
     * @test
     */
    public function vychoziZneniProjdeStejnouValidaciJakoUlozeniVAdminu(): void
    {
        $validator = new EmailovaSablonaValidator(new SystemoveHodnotyProSablony(SystemoveNastaveni::zGlobals()));

        foreach (Jazyk::cases() as $jazyk) {
            foreach ($this->ulozenaZneni($jazyk) as $kod => [$definice, $ulozena]) {
                self::assertSame(
                    [],
                    $validator->validuj($definice, $ulozena->predmet, $ulozena->text),
                    "Výchozí znění šablony '{$kod}' ({$jazyk->value}) by se v adminu nedalo uložit",
                );
            }
        }
    }

    /**
     * @test
     */
    public function vychoziZneniSeUmiVykreslitSUkazkovymiHodnotamiBezZbytkuSymbolu(): void
    {
        $vykreslovac = new EmailovaSablonaVykreslovac(new SystemoveHodnotyProSablony(SystemoveNastaveni::zGlobals()));

        foreach (Jazyk::cases() as $jazyk) {
            foreach ($this->ulozenaZneni($jazyk) as $kod => [$definice, $ulozena]) {
                $vykresleno = $vykreslovac->vykresli($definice, $ulozena->predmet, $ulozena->text, $definice->ukazky());

                self::assertDoesNotMatchRegularExpression(
                    '~%[A-Za-z_]+%~',
                    $vykresleno->predmet . $vykresleno->text,
                    "Po vykreslení šablony '{$kod}' ({$jazyk->value}) zbyl nedosazený symbol",
                );
            }
        }
    }

    /**
     * @test
     */
    public function kazdaDeklarovanaPromennaSeVSablonePouzije(): void
    {
        foreach (Jazyk::cases() as $jazyk) {
            foreach ($this->ulozenaZneni($jazyk) as $kod => [$definice, $ulozena]) {
                foreach ($definice->promenne as $promenna) {
                    // Czech grammar (the ending by gender) has no place in another language
                    if ($promenna->volitelna || ($promenna->jenCeskaGramatika && $jazyk !== Jazyk::CESTINA)) {
                        continue;
                    }
                    self::assertStringContainsString(
                        $promenna->symbol(),
                        $ulozena->predmet . "\n" . $ulozena->text,
                        "Proměnná {$promenna->symbol()} šablony '{$kod}' se ve výchozím znění ({$jazyk->value}) nikde nepoužije - buď ji z katalogu odeber, nebo ji použij",
                    );
                }
            }
        }
    }

    /**
     * @test
     */
    public function anglickeZneniMajiPraveSablonyProUcastniky(): void
    {
        // Straight from the table, the repository would skip a row with an unknown code
        $anglicke = array_column(
            dbFetchAll(<<<'SQL'
SELECT kod FROM emailova_sablona WHERE jazyk = 'en' ORDER BY kod
SQL),
            'kod',
        );
        $sAnglickouVerzi = array_keys(array_filter(
            EmailoveSablonyKatalog::vsechny(),
            static fn ($definice) => $definice->maAnglickouVerzi,
        ));
        sort($sAnglickouVerzi);

        self::assertSame(
            [],
            array_values(array_diff($anglicke, $sAnglickouVerzi)),
            'Anglické znění má jen e-mail pro účastníky (maAnglickouVerzi v katalogu), e-maily týmu jsou jen česky',
        );
        self::assertSame(
            [],
            array_values(array_diff($sAnglickouVerzi, $anglicke)),
            'E-mail s maAnglickouVerzi nemá výchozí anglické znění z migrace',
        );
    }

    /**
     * @test
     */
    public function gramatickaPromennaJeJenKoncovka(): void
    {
        foreach (EmailoveSablonyKatalog::vsechny() as $kod => $definice) {
            foreach ($definice->promenne as $promenna) {
                if ($promenna->jenCeskaGramatika) {
                    self::assertSame('a', $promenna->nazev, "Šablona '{$kod}': jen česká gramatika smí být jen koncovka, obsah musí být i v angličtině");
                }
            }
        }
    }

    /**
     * @return array<string, array{0: \Gamecon\Kanaly\EmailovaSablona\EmailovaSablonaDefinice, 1: \Gamecon\Kanaly\EmailovaSablona\UlozenaEmailovaSablona}>
     */
    private function ulozenaZneni(Jazyk $jazyk): array
    {
        $ulozene = (new EmailovaSablonaRepository())->vsechny($jazyk);
        $zneni = [];
        foreach (EmailoveSablonyKatalog::vsechny() as $kod => $definice) {
            if (isset($ulozene[$kod])) {
                $zneni[$kod] = [$definice, $ulozene[$kod]];
            }
        }

        return $zneni;
    }
}
