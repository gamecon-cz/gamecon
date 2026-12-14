<?php

declare(strict_types=1);

namespace Gamecon\Tests\Model\Aktivita;

use Gamecon\Aktivita\Aktivita;
use Gamecon\Aktivita\JazykAktivity;
use Gamecon\Aktivita\SqlStruktura\AkceSeznamSqlStruktura as Sql;
use Gamecon\Aktivita\ZmenyAktivitySPrihlasenymi;
use Gamecon\Cas\DateTimeCz;
use PHPUnit\Framework\TestCase;

class ZmenyAktivitySPrihlasenymiTest extends TestCase
{
    /**
     * @param array<string, int> $rawDbData
     */
    private function vytvorAktivituSMocky(
        int $pocetPrihlasenych,
        ?string $den,
        ?string $zacatek,
        ?string $konec,
        int $cena,
        array $rawDbData = [],
        ?int $pocetPrihlasenychVcetneInstanci = null,
    ): Aktivita {
        $aktivitaMock = $this->createMock(Aktivita::class);

        $aktivitaMock->method('pocetPrihlasenych')
            ->willReturn($pocetPrihlasenych);
        $aktivitaMock->method('pocetPrihlasenychVcetneInstanci')
            ->willReturn($pocetPrihlasenychVcetneInstanci ?? $pocetPrihlasenych);

        $denDateTime = $den ? new DateTimeCz($den) : null;
        $aktivitaMock->method('denProgramu')
            ->willReturn($denDateTime);

        $zacatekDateTime = $zacatek ? new DateTimeCz($zacatek) : null;
        $aktivitaMock->method('zacatek')
            ->willReturn($zacatekDateTime);

        $konecDateTime = $konec ? new DateTimeCz($konec) : null;
        $aktivitaMock->method('konec')
            ->willReturn($konecDateTime);

        $aktivitaMock->method('jazyk')
            ->willReturn(JazykAktivity::CESKY);

        $aktivitaMock->method('rawDb')
            ->willReturn(array_merge([
                Sql::CENA       => $cena,
                Sql::TEAMOVA    => 0,
                Sql::KAPACITA   => 0,
                Sql::KAPACITA_F => 0,
                Sql::KAPACITA_M => 0,
                Sql::TEAM_MAX   => 0,
                Sql::TEAM_MIN   => 0,
            ], $rawDbData));

        return $aktivitaMock;
    }

    public function testZadniPrihlaseniZadnaZmena(): void
    {
        $aktivita = $this->vytvorAktivituSMocky(0, '2026-07-16', '2026-07-16 10:00:00', '2026-07-16 12:00:00', 100);

        $dataZFormulare = [
            'den'         => '2026-07-17',
            Sql::ZACATEK  => '11',
            Sql::KONEC    => '15',
            Sql::CENA     => '200',
            Sql::KAPACITA => 10,
        ];

        $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
        self::assertFalse($zmeny->maZmenySPrihlasenymi());
    }

    public function testPrazdnaInstanceSPrihlasenymiNaJineInstanciNevarujeProZmenuDne(): void
    {
        // Den je per-instance pole. Tato instance je prázdná (0 přihlášených) – byť sourozenecká
        // instance má hráče, změna dne se jich nedotkne, takže se upozornění nemá objevit.
        $aktivita = $this->vytvorAktivituSMocky(
            0,
            '2026-07-16',
            '2026-07-16 10:00:00',
            '2026-07-16 12:00:00',
            100,
            [],
            2,
        );

        $dataZFormulare = [
            'den'        => '2026-07-17',
            Sql::ZACATEK => '10',
            Sql::KONEC   => '12',
            Sql::CENA    => 100,
        ];

        $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
        self::assertFalse($zmeny->maZmenySPrihlasenymi());
    }

    public function testPrazdnaInstanceVaruujeProZmenuCenyKvuliPrihlasenymVRodine(): void
    {
        // Cena se propaguje na celou rodinu instancí. Tato instance je prázdná, ale sourozenecká
        // instance má 2 hráče → změna ceny se jich dotkne, takže upozornění musí vyskočit.
        $aktivita = $this->vytvorAktivituSMocky(
            0,
            '2026-07-16',
            '2026-07-16 10:00:00',
            '2026-07-16 12:00:00',
            100,
            [],
            2,
        );

        $dataZFormulare = [
            'den'        => '2026-07-16',
            Sql::ZACATEK => '10',
            Sql::KONEC   => '12',
            Sql::CENA    => 150, // změna ceny propagovaná na celou rodinu
        ];

        $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
        self::assertTrue($zmeny->maZmenySPrihlasenymi());
        self::assertStringContainsString('cenu', $zmeny->dejTextPotvrzeniZmenyUdajuSPrihlasenymi());
        self::assertStringContainsString('(2)', $zmeny->dejTextPotvrzeniZmenyUdajuSPrihlasenymi());
    }

    public function testPrazdnaInstanceVaruujeProZmenuKapacityKvuliPrihlasenymVRodine(): void
    {
        // Kapacita se propaguje na celou rodinu instancí – stejná logika jako u ceny.
        $aktivita = $this->vytvorAktivituSMocky(
            0,
            '2026-07-16',
            '2026-07-16 10:00:00',
            '2026-07-16 12:00:00',
            100,
            [
                Sql::KAPACITA => 5,
            ],
            2,
        );

        $dataZFormulare = [
            'den'         => '2026-07-16',
            Sql::ZACATEK  => '10',
            Sql::KONEC    => '12',
            Sql::CENA     => 100,
            Sql::KAPACITA => 6, // změna kapacity propagovaná na celou rodinu
        ];

        $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
        self::assertTrue($zmeny->maZmenySPrihlasenymi());
        self::assertStringContainsString('kapacitu', $zmeny->dejTextPotvrzeniZmenyUdajuSPrihlasenymi());
    }

    public function testSPrihlasenymiZadneZmenyUdaju(): void
    {
        $aktivita = $this->vytvorAktivituSMocky(2, '2026-07-16', '2026-07-16 10:00:00', '2026-07-16 12:00:00', 100, [
            Sql::KAPACITA => 5,
        ]);

        $dataZFormulare = [
            'den'         => '2026-07-16',
            Sql::ZACATEK  => '10', // stejný začátek (v hodinách)
            Sql::KONEC    => '12', // stejný konec
            Sql::CENA     => 100,
            Sql::KAPACITA => 5,
            Sql::TEAMOVA  => 0,
        ];

        $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
        self::assertFalse($zmeny->maZmenySPrihlasenymi(), 'Očekáváno bez změn.');
    }

    public function testSPrihlasenymiZmenenDen(): void
    {
        $aktivita = $this->vytvorAktivituSMocky(2, '2026-07-16', '2026-07-16 10:00:00', '2026-07-16 12:00:00', 100);

        $dataZFormulare = [
            'den'        => '2026-07-17',
            Sql::ZACATEK => '10',
            Sql::KONEC   => '12',
            Sql::CENA    => 100,
        ];

        $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
        self::assertTrue($zmeny->maZmenySPrihlasenymi());
        self::assertStringContainsString('den', $zmeny->dejTextPotvrzeniZmenyUdajuSPrihlasenymi());
    }

    public function testSPrihlasenymiZmenenCasZacatek(): void
    {
        $aktivita = $this->vytvorAktivituSMocky(2, '2026-07-16', '2026-07-16 10:00:00', '2026-07-16 12:00:00', 100);

        $dataZFormulare = [
            'den'        => '2026-07-16',
            Sql::ZACATEK => '9', // změna z 10 na 9
            Sql::KONEC   => '12',
            Sql::CENA    => 100,
        ];

        $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
        self::assertTrue($zmeny->maZmenySPrihlasenymi());
        self::assertStringContainsString('čas', $zmeny->dejTextPotvrzeniZmenyUdajuSPrihlasenymi());
    }

    public function testSPrihlasenymiZmenenCasKonec(): void
    {
        $aktivita = $this->vytvorAktivituSMocky(2, '2026-07-16', '2026-07-16 10:00:00', '2026-07-16 12:00:00', 100);

        $dataZFormulare = [
            'den'        => '2026-07-16',
            Sql::ZACATEK => '10',
            Sql::KONEC   => '13', // změna z 12 na 13
            Sql::CENA    => 100,
        ];

        $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
        self::assertTrue($zmeny->maZmenySPrihlasenymi());
        self::assertStringContainsString('čas', $zmeny->dejTextPotvrzeniZmenyUdajuSPrihlasenymi());
    }

    public function testSPrihlasenymiStejnyCasVeCtvrthodinach(): void
    {
        $aktivita = $this->vytvorAktivituSMocky(2, '2026-07-16', '2026-07-16 10:15:00', '2026-07-17 00:00:00', 100);

        $dataZFormulare = [
            'den'        => '2026-07-16',
            Sql::ZACATEK => '10:15',
            Sql::KONEC   => '24:00', // půlnoc na konci dne
            Sql::CENA    => 100,
        ];

        $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
        self::assertFalse($zmeny->maZmenySPrihlasenymi(), 'Očekáváno bez změn.');
    }

    /**
     * Starší čas mimo čtvrthodiny editor nabízí jako volbu navíc; uložení beze změny ho pošle
     * zpátky stejný a nesmí hlásit změnu času (varování by se vracelo pořád dokola).
     */
    public function testSPrihlasenymiCasMimoCtvrthodinyUlozenyBezeZmeny(): void
    {
        $aktivita = $this->vytvorAktivituSMocky(2, '2026-07-16', '2026-07-16 14:10:00', '2026-07-16 16:50:00', 100);

        $dataZFormulare = [
            'den'        => '2026-07-16',
            Sql::ZACATEK => '14:10',
            Sql::KONEC   => '16:50',
            Sql::CENA    => 100,
        ];

        $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
        self::assertFalse($zmeny->maZmenySPrihlasenymi(), 'Očekáváno bez změn.');
    }

    /**
     * Posun staršího času na nejbližší čtvrthodinu je změna času jako každá jiná.
     */
    public function testSPrihlasenymiCasMimoCtvrthodinyPosunutyNaCtvrthodinu(): void
    {
        $aktivita = $this->vytvorAktivituSMocky(2, '2026-07-16', '2026-07-16 14:10:00', '2026-07-16 16:50:00', 100);

        $dataZFormulare = [
            'den'        => '2026-07-16',
            Sql::ZACATEK => '14:00',
            Sql::KONEC   => '16:45',
            Sql::CENA    => 100,
        ];

        $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
        self::assertTrue($zmeny->maZmenySPrihlasenymi());
        self::assertStringContainsString('čas', $zmeny->dejTextPotvrzeniZmenyUdajuSPrihlasenymi());
    }

    public function testSPrihlasenymiZmenenCasOCtvrthodinu(): void
    {
        $aktivita = $this->vytvorAktivituSMocky(2, '2026-07-16', '2026-07-16 10:00:00', '2026-07-16 12:00:00', 100);

        $dataZFormulare = [
            'den'        => '2026-07-16',
            Sql::ZACATEK => '10:00',
            Sql::KONEC   => '12:15', // změna z 12:00 na 12:15
            Sql::CENA    => 100,
        ];

        $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
        self::assertTrue($zmeny->maZmenySPrihlasenymi());
        self::assertStringContainsString('čas', $zmeny->dejTextPotvrzeniZmenyUdajuSPrihlasenymi());
    }

    public function testSPrihlasenymiZmenenaCena(): void
    {
        $aktivita = $this->vytvorAktivituSMocky(2, '2026-07-16', '2026-07-16 10:00:00', '2026-07-16 12:00:00', 100);

        $dataZFormulare = [
            'den'        => '2026-07-16',
            Sql::ZACATEK => '10',
            Sql::KONEC   => '12',
            Sql::CENA    => 150, // změna ze 100 na 150
        ];

        $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
        self::assertTrue($zmeny->maZmenySPrihlasenymi());
        self::assertStringContainsString('cenu', $zmeny->dejTextPotvrzeniZmenyUdajuSPrihlasenymi());
    }

    public function testSPrihlasenymiZmenenaKapacitaNeteamova(): void
    {
        $aktivita = $this->vytvorAktivituSMocky(2, '2026-07-16', '2026-07-16 10:00:00', '2026-07-16 12:00:00', 100, [
            Sql::KAPACITA => 5,
        ]);

        $dataZFormulare = [
            'den'         => '2026-07-16',
            Sql::ZACATEK  => '10',
            Sql::KONEC    => '12',
            Sql::CENA     => 100,
            Sql::KAPACITA => 6, // změna z 5 na 6
        ];

        $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
        self::assertTrue($zmeny->maZmenySPrihlasenymi());
        self::assertStringContainsString('kapacitu', $zmeny->dejTextPotvrzeniZmenyUdajuSPrihlasenymi());
    }

    public function testSPrihlasenymiZmenenaKapacitaTeamova(): void
    {
        $aktivita = $this->vytvorAktivituSMocky(2, '2026-07-16', '2026-07-16 10:00:00', '2026-07-16 12:00:00', 100, [
            Sql::TEAMOVA  => 1,
            Sql::TEAM_MAX => 5,
            Sql::TEAM_MIN => 2,
        ]);

        $dataZFormulare = [
            'den'         => '2026-07-16',
            Sql::ZACATEK  => '10',
            Sql::KONEC    => '12',
            Sql::CENA     => 100,
            Sql::TEAMOVA  => 1,
            Sql::TEAM_MAX => 6, // změna z 5 na 6
            Sql::TEAM_MIN => 2,
        ];

        $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
        self::assertTrue($zmeny->maZmenySPrihlasenymi());
        self::assertStringContainsString('kapacitu', $zmeny->dejTextPotvrzeniZmenyUdajuSPrihlasenymi());
    }

    public function testTeamovaBezZmeny(): void
    {
        $aktivita = $this->vytvorAktivituSMocky(2, '2026-07-16', '2026-07-16 10:00:00', '2026-07-16 12:00:00', 100, [
            Sql::TEAMOVA  => 1,
            Sql::TEAM_MAX => 5,
            Sql::TEAM_MIN => 2,
        ]);

        $dataZFormulare = [
            'den'           => '2026-07-16',
            Sql::ZACATEK    => '10',
            Sql::KONEC      => '12',
            Sql::CENA       => 100,
            Sql::TEAMOVA    => 1,
            Sql::TEAM_MAX   => 5,
            Sql::TEAM_MIN   => 2,
            Sql::KAPACITA_F => 999, // změna neteamové vlastnosti u teamové hry
        ];

        $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
        self::assertFalse($zmeny->maZmenySPrihlasenymi());
    }

    public function testSPrihlasenymiZmenenJazyk(): void
    {
        $aktivita = $this->vytvorAktivituSMocky(2, '2026-07-16', '2026-07-16 10:00:00', '2026-07-16 12:00:00', 100);

        $dataZFormulare = [
            'den'        => '2026-07-16',
            Sql::ZACATEK => '10',
            Sql::KONEC   => '12',
            Sql::CENA    => 100,
            Sql::JAZYK   => JazykAktivity::ANGLICKY->value, // změna z češtiny
        ];

        $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
        self::assertTrue($zmeny->maZmenySPrihlasenymi());
        self::assertStringContainsString('jazyk', $zmeny->dejTextPotvrzeniZmenyUdajuSPrihlasenymi());
    }

    public function testSPrihlasenymiStejnyJazykNevaruje(): void
    {
        $aktivita = $this->vytvorAktivituSMocky(2, '2026-07-16', '2026-07-16 10:00:00', '2026-07-16 12:00:00', 100);

        $dataZFormulare = [
            'den'        => '2026-07-16',
            Sql::ZACATEK => '10',
            Sql::KONEC   => '12',
            Sql::CENA    => 100,
            Sql::JAZYK   => JazykAktivity::CESKY->value,
        ];

        $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
        self::assertFalse($zmeny->maZmenySPrihlasenymi());
    }

    public function testSPrihlasenymiNeznamyJazykNevarujeKdyzSeUloziStejny(): void
    {
        $aktivita = $this->vytvorAktivituSMocky(2, '2026-07-16', '2026-07-16 10:00:00', '2026-07-16 12:00:00', 100);

        foreach (['', 'klingonsky'] as $jazyk) {
            $dataZFormulare = [
                'den'        => '2026-07-16',
                Sql::ZACATEK => '10',
                Sql::KONEC   => '12',
                Sql::CENA    => 100,
                Sql::JAZYK   => $jazyk, // uloží se jako výchozí čeština, tedy beze změny
            ];

            $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
            self::assertFalse($zmeny->maZmenySPrihlasenymi(), "Jazyk '{$jazyk}'");
        }
    }

    public function testPrazdnaInstanceVarujeProZmenuJazykaKvuliPrihlasenymVRodine(): void
    {
        // Jazyk se jako cena propaguje na celou rodinu instancí, takže se dotkne i hráčů na sourozeneckých instancích.
        $aktivita = $this->vytvorAktivituSMocky(
            0,
            '2026-07-16',
            '2026-07-16 10:00:00',
            '2026-07-16 12:00:00',
            100,
            [],
            3,
        );

        $dataZFormulare = [
            'den'        => '2026-07-16',
            Sql::ZACATEK => '10',
            Sql::KONEC   => '12',
            Sql::CENA    => 100,
            Sql::JAZYK   => JazykAktivity::NEZAVISLA->value,
        ];

        $zmeny = new ZmenyAktivitySPrihlasenymi($aktivita, $dataZFormulare);
        self::assertTrue($zmeny->maZmenySPrihlasenymi());
        self::assertStringContainsString('(3)', $zmeny->dejTextPotvrzeniZmenyUdajuSPrihlasenymi());
    }
}
