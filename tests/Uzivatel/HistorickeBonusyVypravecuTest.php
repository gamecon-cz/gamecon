<?php

declare(strict_types=1);

namespace Gamecon\Tests\Uzivatel;

use Gamecon\Aktivita\Aktivita;
use Gamecon\Aktivita\TypAktivity;
use Gamecon\Pravo;
use Gamecon\SystemoveNastaveni\SystemoveNastaveni;
use Gamecon\SystemoveNastaveni\SystemoveNastaveniKlice;
use Gamecon\Tests\Db\AbstractTestDb;
use Gamecon\Uzivatel\HistorickeBonusyVypravecu;

class HistorickeBonusyVypravecuTest extends AbstractTestDb
{
    /**
     * Ročník „letos“ v budoucnu, aby všechny testované ročníky byly minulé.
     */
    private const LETOSNI_ROCNIK = 2030;

    private static int $dalsiIdAktivity = 990100;

    private function historickeBonusy(): HistorickeBonusyVypravecu
    {
        return new HistorickeBonusyVypravecu(SystemoveNastaveni::zGlobals(rocnik: self::LETOSNI_ROCNIK));
    }

    public function testRocnikyPredBonusemPodleDelkyBonusNemaji(): void
    {
        self::assertNull($this->historickeBonusy()->bonusyZaVedeniAktivity(2013));
    }

    /**
     * @dataProvider provideBonusyZDobyKdyBylyVKodu
     *
     * @param array<int, int> $ocekavaneBonusy
     */
    public function testBonusyZDobyKdyBylyVKodu(int $rocnik, array $ocekavaneBonusy): void
    {
        self::assertSame($ocekavaneBonusy, $this->historickeBonusy()->bonusyZaVedeniAktivity($rocnik));
    }

    /**
     * @return iterable<string, array{int, array<int, int>}>
     */
    public static function provideBonusyZDobyKdyBylyVKodu(): iterable
    {
        $bonusy2014 = [
            1  => 60,
            2  => 90,
            5  => 180,
            7  => 270,
            9  => 360,
            11 => 450,
            13 => 540,
        ];
        $bonusy2016 = [
            1  => 55,
            2  => 110,
            5  => 220,
            7  => 330,
            9  => 440,
            11 => 550,
            13 => 660,
        ];
        yield '2014' => [2014, $bonusy2014];
        yield '2015' => [2015, $bonusy2014];
        yield '2016' => [2016, $bonusy2016];
        yield '2020' => [2020, $bonusy2016];
        yield '2021' => [
            2021, [
                1  => 65,
                2  => 130,
                5  => 260,
                7  => 390,
                9  => 520,
                11 => 650,
                13 => 870,
            ]];
    }

    public function testBonusZNastaveniPlatnyNaKonciGameconuSvehoRocniku(): void
    {
        $this->smazLogBonusu();
        // jako na ostré: psaní po znacích, změna na další ročník až na jaře
        $this->zalogujBonus('36', '2024-03-24 14:21:04');
        $this->zalogujBonus('360', '2024-03-24 14:21:05');
        $this->zalogujBonus('3', '2024-05-01 15:28:13');
        $this->zalogujBonus('380', '2024-05-01 15:28:16');
        $this->zalogujBonus(null, '2024-06-01 10:00:00'); // změna příznaku vlastní nemá hodnotu
        $this->zalogujBonus('999', '2024-09-01 10:00:00'); // po Gameconu 2024
        $this->zalogujBonus('440', '2025-05-11 20:57:36');

        $historickeBonusy = $this->historickeBonusy();

        self::assertSame(280, $historickeBonusy->bonusyZaVedeniAktivity(2022)[5], 'Před první změnou v logu platí počáteční hodnota');
        self::assertSame(280, $historickeBonusy->bonusyZaVedeniAktivity(2023)[5]);
        self::assertSame(
            [
                1  => 95,
                2  => 190,
                5  => 380,
                7  => 570,
                9  => 760,
                11 => 950,
                13 => 1140,
            ],
            $historickeBonusy->bonusyZaVedeniAktivity(2024),
        );
        self::assertSame(440, $historickeBonusy->bonusyZaVedeniAktivity(2025)[5]);
        self::assertSame(440, $historickeBonusy->bonusyZaVedeniAktivity(2026)[5], 'Bez další změny platí poslední hodnota');
    }

    public function testLetosniRocnikBereBonusZAktualnihoNastaveni(): void
    {
        $systemoveNastaveni = SystemoveNastaveni::zGlobals(rocnik: self::LETOSNI_ROCNIK);
        $historickeBonusy = new HistorickeBonusyVypravecu($systemoveNastaveni);

        self::assertSame(
            $systemoveNastaveni->bonusyZaVedeniAktivity(),
            $historickeBonusy->bonusyZaVedeniAktivity(self::LETOSNI_ROCNIK),
        );
    }

    public function testBonusZaAktivituPodleJejihoRocniku(): void
    {
        $historickeBonusy = $this->historickeBonusy();

        self::assertSame(220, $historickeBonusy->bonusZaAktivitu($this->vlozAktivitu(2016)));
        self::assertSame(110, $historickeBonusy->bonusZaAktivitu($this->vlozAktivitu(2016, delkaVHodinach: 2)));
        self::assertSame(0, $historickeBonusy->bonusZaAktivitu($this->vlozAktivitu(2016, nedavaBonus: true)));
        self::assertSame(870, $historickeBonusy->bonusZaAktivitu($this->vlozAktivitu(2021, delkaVHodinach: 13)), 'Ve 2021 nebyl bonus za 13 h trojnásobkem');
        self::assertNull($historickeBonusy->bonusZaAktivitu($this->vlozAktivitu(2010)));
    }

    public function testNarokNaBonusPodleRoliRocnikuAktivity(): void
    {
        $roleVypravec2024 = $this->vlozRoli(2024, 'rocnikova', Pravo::PORADANI_AKTIVIT);
        $roleVypravec2025 = $this->vlozRoli(2025, 'rocnikova', Pravo::PORADANI_AKTIVIT);
        $roleOrgBezBonusu = $this->vlozRoli(SystemoveNastaveni::JAKYKOLI_ROCNIK, 'trvala', Pravo::BEZ_BONUSU_ZA_VEDENI_AKTIVIT);
        $vypravec2024 = $this->vlozUzivatele([$roleVypravec2024]);
        $vypravec2025 = $this->vlozUzivatele([$roleVypravec2025]);
        $orgBezBonusu = $this->vlozUzivatele([$roleVypravec2024, $roleOrgBezBonusu]);
        $bezRoli = $this->vlozUzivatele([]);
        $trvalyVypravec = $this->vlozUzivatele([$this->vlozRoli(SystemoveNastaveni::JAKYKOLI_ROCNIK, 'trvala', Pravo::PORADANI_AKTIVIT)]);
        $bezBonusu2024 = $this->vlozUzivatele([$roleVypravec2024, $this->vlozRoli(2024, 'rocnikova', Pravo::BEZ_BONUSU_ZA_VEDENI_AKTIVIT)]);
        $vsichniVypraveci = [$vypravec2024, $vypravec2025, $orgBezBonusu, $bezRoli, $trvalyVypravec, $bezBonusu2024];
        $historickeBonusy = $this->historickeBonusy();

        $aktivita2024 = $this->vlozAktivitu(2024, $vsichniVypraveci);
        self::assertSame([$vypravec2024, $trvalyVypravec], $this->idsOrganizatoruSBonusem($historickeBonusy, $aktivita2024));

        // před ročníkovými rolemi nevíme, kdo měl právo pořádat aktivity, bonus nebere jen ten bez nároku
        $aktivita2019 = $this->vlozAktivitu(2019, $vsichniVypraveci);
        self::assertSame(
            [$vypravec2024, $vypravec2025, $bezRoli, $trvalyVypravec, $bezBonusu2024],
            $this->idsOrganizatoruSBonusem($historickeBonusy, $aktivita2019),
        );
    }

    /**
     * @return list<int>
     */
    private function idsOrganizatoruSBonusem(HistorickeBonusyVypravecu $historickeBonusy, Aktivita $aktivita): array
    {
        $ids = array_map(
            static fn (\Uzivatel $organizator) => $organizator->id(),
            $historickeBonusy->organizatoriSBonusem($aktivita),
        );
        sort($ids);

        return array_values($ids);
    }

    private function smazLogBonusu(): void
    {
        dbQuery(<<<'SQL'
DELETE systemove_nastaveni_log
FROM systemove_nastaveni_log
JOIN systemove_nastaveni ON systemove_nastaveni.id_nastaveni = systemove_nastaveni_log.id_nastaveni
WHERE systemove_nastaveni.klic = $0
SQL,
            [
                0 => SystemoveNastaveniKlice::BONUS_ZA_STANDARDNI_3H_AZ_5H_AKTIVITU,
            ],
        );
    }

    private function zalogujBonus(?string $hodnota, string $kdy): void
    {
        dbQuery(<<<'SQL'
INSERT INTO systemove_nastaveni_log(id_uzivatele, id_nastaveni, hodnota, vlastni, kdy)
SELECT $0, id_nastaveni, $1, $2, $3
FROM systemove_nastaveni
WHERE klic = $4
SQL,
            [
                0 => \Uzivatel::SYSTEM,
                1 => $hodnota,
                2 => $hodnota === null ? 1 : null,
                3 => $kdy,
                4 => SystemoveNastaveniKlice::BONUS_ZA_STANDARDNI_3H_AZ_5H_AKTIVITU,
            ],
        );
    }

    /**
     * @param list<int> $idsOrganizatoru
     */
    private function vlozAktivitu(
        int $rocnik,
        array $idsOrganizatoru = [],
        int $delkaVHodinach = 3,
        bool $nedavaBonus = false,
    ): Aktivita {
        $idAktivity = self::$dalsiIdAktivity++;
        dbQuery(<<<'SQL'
INSERT INTO akce_seznam(
    id_akce, nazev_akce, rok, cena, typ, zacatek, konec,
    kapacita, kapacita_f, kapacita_m,
    bez_slevy, nedava_bonus, teamova,
    popis, popis_kratky, vybaveni
)
VALUES($0, $1, $2, 0, $3, $4, $5, 10, 0, 0, 0, $6, 0, '', '', '')
SQL,
            [
                0 => $idAktivity,
                1 => 'Historický bonus ' . $idAktivity,
                2 => $rocnik,
                3 => TypAktivity::LARP,
                4 => $rocnik . '-07-17 10:00:00',
                5 => $rocnik . '-07-17 ' . (10 + $delkaVHodinach) . ':00:00',
                6 => $nedavaBonus ? 1 : 0,
            ],
        );
        foreach ($idsOrganizatoru as $idOrganizatora) {
            dbQuery(<<<'SQL'
INSERT INTO akce_organizatori(id_akce, id_uzivatele) VALUES ($0, $1)
SQL,
                [
                    0 => $idAktivity,
                    1 => $idOrganizatora,
                ],
            );
        }

        return Aktivita::zId($idAktivity) ?? throw new \RuntimeException("Aktivita {$idAktivity} se nevložila");
    }

    private function vlozRoli(int $rocnik, string $typ, int $pravo): int
    {
        $idRole = -random_int(100000, 999999);
        $kod = uniqid('TEST_BONUS_', false);
        dbQuery(<<<'SQL'
INSERT IGNORE INTO r_prava_soupis(id_prava, jmeno_prava, popis_prava) VALUES ($0, $1, 'test')
SQL,
            [
                0 => $pravo,
                1 => 'test_pravo_' . $pravo,
            ],
        );
        dbQuery(<<<'SQL'
INSERT INTO role_seznam(id_role, kod_role, nazev_role, popis_role, rocnik_role, typ_role, vyznam_role)
VALUES ($0, $1, $1, '', $2, $3, '')
SQL,
            [
                0 => $idRole,
                1 => $kod,
                2 => $rocnik,
                3 => $typ,
            ],
        );
        dbQuery(<<<'SQL'
INSERT INTO prava_role(id_role, id_prava) VALUES ($0, $1)
SQL,
            [
                0 => $idRole,
                1 => $pravo,
            ],
        );

        return $idRole;
    }

    /**
     * @param list<int> $idsRoli
     */
    private function vlozUzivatele(array $idsRoli): int
    {
        $login = uniqid('test_bonus_', false);
        dbQuery(<<<'SQL'
INSERT INTO uzivatele_hodnoty SET
    login_uzivatele = $0,
    email1_uzivatele = $1,
    jmeno_uzivatele = 'Test',
    prijmeni_uzivatele = 'Bonus'
SQL,
            [
                0 => $login,
                1 => $login . '@example.org',
            ],
        );
        $idUzivatele = dbInsertId();
        foreach ($idsRoli as $idRole) {
            dbQuery(<<<'SQL'
INSERT INTO uzivatele_role(id_uzivatele, id_role, posadil) VALUES ($0, $1, $0)
SQL,
                [
                    0 => $idUzivatele,
                    1 => $idRole,
                ],
            );
        }

        return $idUzivatele;
    }
}
