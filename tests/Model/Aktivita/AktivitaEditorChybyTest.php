<?php

declare(strict_types=1);

namespace Gamecon\Tests\Model\Aktivita;

use Gamecon\Aktivita\Aktivita;
use Gamecon\Aktivita\SqlStruktura\AkceSeznamSqlStruktura as Sql;
use Gamecon\Tests\Db\AbstractTestDb;

class AktivitaEditorChybyTest extends AbstractTestDb
{
    private static function zavolejEditorChyby(array $a): array
    {
        $reflection = new \ReflectionMethod(Aktivita::class, 'editorChyby');

        return $reflection->invoke(null, $a);
    }

    private static function zakladniData(int $zacatek, int $konec): array
    {
        return [
            'den'          => '2026-07-15',
            Sql::ZACATEK   => $zacatek,
            Sql::KONEC     => $konec,
            Sql::ID_AKCE   => 0,
            Sql::URL_AKCE  => 'test-aktivita-' . $zacatek . '-' . $konec,
            Sql::PATRI_POD => null,
        ];
    }

    public function testKonecPredZacatkemJeChyba(): void
    {
        $chyby = self::zavolejEditorChyby(self::zakladniData(18, 14));

        $this->assertNotEmpty($chyby, 'Měla by být chyba když konec je před začátkem');
        $this->assertStringContainsString(
            'Konec aktivity musí být po jejím začátku',
            implode('; ', $chyby),
        );
    }

    /**
     * Den „?“ posílá editor jako 0. S vyplněným časem se aktivita uloží bez času, nesmí spadnout.
     */
    public function testDenNevyplnenySCasemNevyhodiVyjimku(): void
    {
        $chyby = self::zavolejEditorChyby([
            'den' => '0',
        ] + self::zakladniData(14, 16));

        $casoveChyby = array_filter($chyby, static fn (string $chyba): bool => str_contains($chyba, 'začátku'));
        $this->assertEmpty($casoveChyby);
    }

    public function testValidniCasNeniChyba(): void
    {
        $chyby = self::zavolejEditorChyby(self::zakladniData(13, 14));

        $casoveChyby = array_filter($chyby, static function (string $chyba): bool {
            return str_contains($chyba, 'začátku');
        });
        $this->assertEmpty($casoveChyby, 'Neměla by být chyba pro validní čas 13-14');
    }

    public function testPrechodPresPulnocJeValidni(): void
    {
        $chyby = self::zavolejEditorChyby(self::zakladniData(22, 2));

        $casoveChyby = array_filter($chyby, static function (string $chyba): bool {
            return str_contains($chyba, 'začátku');
        });
        $this->assertEmpty($casoveChyby, 'Neměla by být chyba pro přechod přes půlnoc 22-2');
    }

    public function testCasMimoCtvrthodinyJeUNoveAktivityChyba(): void
    {
        $chyby = self::zavolejEditorChyby([
            Sql::ZACATEK => '14:10',
            Sql::KONEC   => '16:00',
        ] + self::zakladniData(14, 16));

        $this->assertStringContainsString('po čtvrthodinách', implode('; ', $chyby));
    }

    /**
     * Starší aktivita mimo čtvrthodiny i mimo hodiny programu (7:10–9:00 při začátku programu v 8:00)
     * musí jít uložit beze změny: editor posílá její vlastní den a časy.
     */
    public function testPuvodniCasAktivityMimoCtvrthodinyAHodinyProgramuNeniChyba(): void
    {
        $zacatek = (new \DateTimeImmutable(PROGRAM_OD))->setTime(PROGRAM_ZACATEK - 1, 10);
        $konec = $zacatek->setTime(PROGRAM_ZACATEK + 1, 0);
        dbQuery(<<<'SQL'
            INSERT INTO akce_seznam(id_akce, nazev_akce, url_akce, typ, rok, stav, popis, cena, kapacita, kapacita_f, kapacita_m, zacatek, konec)
            VALUES (987601, 'Mimo čtvrthodiny', 'mimo-ctvrthodiny', 1, $0, 1, '', 0, 0, 0, 0, $1, $2)
            SQL,
            [
                0 => ROCNIK,
                1 => $zacatek->format('Y-m-d H:i:s'),
                2 => $konec->format('Y-m-d H:i:s'),
            ],
        );
        $aktivita = Aktivita::zId(987601, true);
        self::assertNotNull($aktivita);

        $data = [
            'den'        => $aktivita->denProgramu()->format('Y-m-d'),
            Sql::ZACATEK => $zacatek->format('G:i'),
            Sql::KONEC   => $konec->format('G:i'),
            Sql::ID_AKCE => 987601,
        ] + self::zakladniData(14, 16);

        self::assertSame([], self::zavolejEditorChyby($data));

        // posun začátku na jiný čas mimo čtvrthodiny už chyba je
        $data[Sql::ZACATEK] = $zacatek->modify('+10 minutes')->format('G:i');
        $this->assertStringContainsString('po čtvrthodinách', implode('; ', self::zavolejEditorChyby($data)));
    }

    public function testPopisKratkyValidniDelkaNeniChyba(): void
    {
        $data = self::zakladniData(13, 14);
        $data[Sql::POPIS_KRATKY] = str_repeat('a', Aktivita::LIMIT_POPIS_KRATKY); // exactly 180 chars

        $chyby = self::zavolejEditorChyby($data);

        $popisChyby = array_filter($chyby, static function (string $chyba): bool {
            return str_contains($chyba, 'Krátký popis překračuje maximální povolenou délku');
        });
        $this->assertEmpty($popisChyby, 'Neměla by být chyba pro popisek s délkou na hranici limitu');
    }

    public function testPopisKratkyPrekrocujeLimitJeChyba(): void
    {
        $data = self::zakladniData(13, 14);
        $data[Sql::POPIS_KRATKY] = str_repeat('a', Aktivita::LIMIT_POPIS_KRATKY + 1); // 181 chars

        $chyby = self::zavolejEditorChyby($data);

        $this->assertNotEmpty($chyby, 'Měla by být chyba pro popisek přesahující limit');
        $this->assertStringContainsString(
            'Krátký popis překračuje maximální povolenou délku',
            implode('; ', $chyby),
        );
    }

    public function testPopisKratkyPrekrocujeLimitZpusobiChybuAPrerusiUkladani(): void
    {
        $data = self::zakladniData(13, 14);
        $data[Sql::NAZEV_AKCE] = 'Aktivitka s moc dlouhym textem ' . uniqid();
        $data[Sql::URL_AKCE] = 'aktivitka-s-moc-dlouhym-textem-' . uniqid();
        $data[Sql::POPIS_KRATKY] = str_repeat('a', Aktivita::LIMIT_POPIS_KRATKY + 1);
        $data[Sql::POPIS] = 'Popis';

        $_POST[Aktivita::POST_KLIC] = $data;

        $pocetAktivitPred = (int) dbOneCol('SELECT COUNT(*) FROM akce_seznam');
        \Chyba::vyzvedniHtml();

        try {
            $ulozenaAktivita = Aktivita::editorZpracuj(false);
        } finally {
            unset($_POST[Aktivita::POST_KLIC]);
        }

        $pocetAktivitPo = (int) dbOneCol('SELECT COUNT(*) FROM akce_seznam');
        $this->assertNull($ulozenaAktivita, 'Aktivita s příliš dlouhým krátkým popisem se nesmí uložit.');
        $this->assertStringContainsString(
            'Krátký popis překračuje maximální povolenou délku',
            \Chyba::vyzvedniHtml(),
        );
        $this->assertSame($pocetAktivitPred, $pocetAktivitPo, 'Žádná nová aktivita nesměla být uložena do DB.');
    }
}
