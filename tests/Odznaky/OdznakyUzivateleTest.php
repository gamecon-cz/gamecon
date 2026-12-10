<?php

declare(strict_types=1);

namespace Gamecon\Tests\Odznaky;

use Gamecon\Aktivita\StavAktivity;
use Gamecon\Aktivita\StavPrihlaseni;
use Gamecon\Aktivita\TypAktivity;
use Gamecon\Odznaky\DefiniceOdznaku;
use Gamecon\Odznaky\KategorieOdznaku;
use Gamecon\Odznaky\Odznak;
use Gamecon\Odznaky\OdznakyUzivatele;
use Gamecon\Odznaky\SouhrnUcasti;
use Gamecon\Odznaky\StupenOdznaku;
use Gamecon\Odznaky\Tip;
use Gamecon\Odznaky\TypTipu;
use Gamecon\Odznaky\UcastVLinii;
use Gamecon\Role\Role;
use Gamecon\Tests\Db\AbstractTestDb;

class OdznakyUzivateleTest extends AbstractTestDb
{
    private const int LETOS = 2026;

    /**
     * GameCon je v červenci, letošní aktivity z testů jsou 17. 7.
     */
    private const string TED_PO_GAMECONU = '2026-08-01 12:00:00';

    private const array LINIE_V_MENU = [
        TypAktivity::RPG,
        TypAktivity::LARP,
        TypAktivity::PREDNASKA,
        TypAktivity::WARGAMING,
        TypAktivity::EPIC,
        TypAktivity::DESKOHERNA,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // v menu je jen šest linií, DrD je aktivní typ mimo menu, workshopy jsou v menu, ale neaktivní
        dbQuery(<<<'SQL'
UPDATE akce_typy
SET zobrazit_v_menu = id_typu IN ($0), aktivni = id_typu NOT IN ($1)
SQL, [
            0 => [...self::LINIE_V_MENU, TypAktivity::WORKSHOP],
            1 => [TypAktivity::WORKSHOP],
        ]);
        foreach (range(2009, self::LETOS) as $rok) {
            dbQuery(<<<'SQL'
INSERT IGNORE INTO role_seznam(id_role, kod_role, nazev_role, popis_role, rocnik_role, typ_role, vyznam_role)
VALUES ($0, $1, $2, '', $3, $4, $5)
SQL, [
                0 => Role::pritomenNaRocniku($rok),
                1 => "TEST_GC{$rok}_PRITOMEN",
                2 => "Test přítomen {$rok}",
                3 => $rok,
                4 => Role::TYP_UCAST,
                5 => Role::VYZNAM_PRITOMEN,
            ]);
        }
    }

    public function testSouhrnPocitaRocnikyAktivityLinieAHodiny(): void
    {
        $hrac = $this->vlozUzivatele();
        $this->vlozPritomnost($hrac, 2023, 2024, self::LETOS);
        $this->vlozUcast($hrac, TypAktivity::RPG, 2023);
        $this->vlozUcast($hrac, TypAktivity::RPG, 2024);
        $this->vlozUcast($hrac, TypAktivity::RPG, 2024, StavPrihlaseni::DORAZIL_JAKO_NAHRADNIK, hodin: 5);
        $this->vlozUcast($hrac, TypAktivity::LARP, 2024, hodin: 3);
        $this->vlozUcast($hrac, TypAktivity::PREDNASKA, self::LETOS, hodin: 1);

        $souhrn = $this->odznaky($hrac)->getSouhrn();

        self::assertFalse($souhrn->isPrazdny());
        self::assertSame([2023, 2024, self::LETOS], $souhrn->getRocniky());
        self::assertSame(3, $souhrn->getPocetRocniku());
        self::assertSame(2023, $souhrn->getPrvniRocnik());
        self::assertSame(self::LETOS, $souhrn->getPosledniRocnik());
        self::assertSame(5, $souhrn->getPocetAktivit());
        self::assertSame(17, $souhrn->getPocetHodin());
        self::assertSame([
            2023        => 1,
            2024        => 3,
            self::LETOS => 1,
        ], $souhrn->getPocetAktivitPodleRocniku());
        self::assertSame(3, $souhrn->getNejvicAktivitZaRocnik());
        self::assertSame(3, $souhrn->getPocetLinii());
        self::assertSame(2, $souhrn->getNejvicLiniiZaRocnik());
        self::assertSame(1, $souhrn->getPocetNaskokuJakoNahradnik());
        self::assertSame(3, $souhrn->getPocetAktivitVLinii(TypAktivity::RPG));
        self::assertSame(0, $souhrn->getPocetAktivitVLinii(TypAktivity::WARGAMING));

        // od nejhranější, při shodě podle pořadí v menu
        self::assertSame(
            [[TypAktivity::RPG, 3, 13, [2023, 2024]], [TypAktivity::LARP, 1, 3, [2024]], [TypAktivity::PREDNASKA, 1, 1, [self::LETOS]]],
            array_map(
                static fn (UcastVLinii $linie) => [
                    $linie->getIdLinie(),
                    $linie->getPocetAktivit(),
                    $linie->getPocetHodin(),
                    $linie->getRocniky(),
                ],
                $souhrn->getLinie(),
            ),
        );
        self::assertSame((string) TypAktivity::zId(TypAktivity::RPG)->nazev(), $souhrn->getLinie()[0]->getNazev());
    }

    public function testNepotvrzenaUcastSePocitaJenVRocnikuSPritomnosti(): void
    {
        $hrac = $this->vlozUzivatele();
        $this->vlozPritomnost($hrac, 2010, self::LETOS);
        // docházka se v roce 2010 neevidovala, na ročníku ale byl
        $this->vlozUcast($hrac, TypAktivity::RPG, 2010, StavPrihlaseni::PRIHLASEN);
        // na ročníku 2011 nebyl, přihláška nic nedokazuje
        $this->vlozUcast($hrac, TypAktivity::LARP, 2011, StavPrihlaseni::PRIHLASEN);
        // letos je přítomen a aktivita už skončila
        $this->vlozUcast($hrac, TypAktivity::PREDNASKA, self::LETOS, StavPrihlaseni::PRIHLASEN);
        $this->vlozUcast($hrac, TypAktivity::WARGAMING, self::LETOS);
        // interní typy a budoucí ročník do historie nepatří
        $this->vlozUcast($hrac, TypAktivity::TECHNICKA, self::LETOS);
        $this->vlozUcast($hrac, TypAktivity::BRIGADNICKA, self::LETOS);
        $this->vlozUcast($hrac, TypAktivity::SYSTEMOVA, 2010, StavPrihlaseni::PRIHLASEN);
        $this->vlozUcast($hrac, TypAktivity::EPIC, self::LETOS + 1);
        // nedorazil a pozdě zrušil jsou v jiné tabulce
        dbQuery(<<<'SQL'
INSERT INTO akce_prihlaseni_spec(id_akce, id_uzivatele, id_stavu_prihlaseni) VALUES ($0, $1, $2)
SQL, [
            0 => $this->vlozAktivitu(TypAktivity::EPIC, 2024),
            1 => $hrac,
            2 => StavPrihlaseni::PRIHLASEN_ALE_NEDORAZIL,
        ]);

        $souhrn = $this->odznaky($hrac)->getSouhrn();

        self::assertSame([
            2010        => 1,
            self::LETOS => 2,
        ], $souhrn->getPocetAktivitPodleRocniku());
        self::assertEqualsCanonicalizing(
            [TypAktivity::RPG, TypAktivity::PREDNASKA, TypAktivity::WARGAMING],
            array_map(static fn (UcastVLinii $linie) => $linie->getIdLinie(), $souhrn->getLinie()),
        );
    }

    public function testLetosniNepotvrzenaUcastSePocitaAzPoKonciAktivityAJenPritomnemu(): void
    {
        $pritomny = $this->vlozUzivatele();
        $this->vlozPritomnost($pritomny, self::LETOS);
        // 17. 7. od 10 do 11 a od 10 do 14
        $this->vlozUcast($pritomny, TypAktivity::PREDNASKA, self::LETOS, StavPrihlaseni::PRIHLASEN, hodin: 1);
        $this->vlozUcast($pritomny, TypAktivity::LARP, self::LETOS, StavPrihlaseni::PRIHLASEN, hodin: 4);
        // potvrzená účast se počítá hned, i když aktivita ještě běží
        $this->vlozUcast($pritomny, TypAktivity::RPG, self::LETOS, StavPrihlaseni::PRIHLASEN_A_DORAZIL, hodin: 4);
        $nepritomny = $this->vlozUzivatele();
        $this->vlozUcast($nepritomny, TypAktivity::PREDNASKA, self::LETOS, StavPrihlaseni::PRIHLASEN, hodin: 1);

        $predGameconem = new OdznakyUzivatele($pritomny, self::LETOS, new \DateTimeImmutable('2026-07-17 09:00:00'));
        self::assertSame(1, $predGameconem->getSouhrn()->getPocetAktivit());
        self::assertSame(1, $predGameconem->getSouhrn()->getPocetAktivitVLinii(TypAktivity::RPG));

        $behemGameconu = new OdznakyUzivatele($pritomny, self::LETOS, new \DateTimeImmutable('2026-07-17 12:00:00'));
        self::assertSame(2, $behemGameconu->getSouhrn()->getPocetAktivit());
        self::assertSame(1, $behemGameconu->getSouhrn()->getPocetAktivitVLinii(TypAktivity::PREDNASKA));
        self::assertSame(0, $behemGameconu->getSouhrn()->getPocetAktivitVLinii(TypAktivity::LARP));

        // přesně v okamžiku konce už se počítá, stejně jako vedená aktivita
        $naKonci = new OdznakyUzivatele($pritomny, self::LETOS, new \DateTimeImmutable('2026-07-17 14:00:00'));
        self::assertSame(3, $naKonci->getSouhrn()->getPocetAktivit());
        self::assertSame(3, $this->odznaky($pritomny)->getSouhrn()->getPocetAktivit());

        // bez letošní role přítomnosti přihláška nic nedokazuje ani po skončení
        self::assertSame(0, $this->odznaky($nepritomny)->getSouhrn()->getPocetAktivit());
        self::assertTrue($this->odznaky($nepritomny)->getSouhrn()->isPrazdny());
    }

    public function testKolaJednohoTurnajeJsouJednaAktivitaVsude(): void
    {
        $hrac = $this->vlozUzivatele();
        $this->vlozPritomnost($hrac, 2024);
        $turnaj = $this->vlozTurnaj(2024);
        // první kolo (17. 7.) je vložené až jako druhé, linii turnaje určuje ono, ne pořadí vložení
        $this->vlozUcast($hrac, TypAktivity::LKD, 2024, StavPrihlaseni::DORAZIL_JAKO_NAHRADNIK, hodin: 3, idTurnaje: $turnaj, den: 18);
        $this->vlozUcast($hrac, TypAktivity::DRD, 2024, StavPrihlaseni::DORAZIL_JAKO_NAHRADNIK, hodin: 4, idTurnaje: $turnaj, den: 17);
        $this->vlozUcast($hrac, TypAktivity::LKD, 2024, hodin: 5, idTurnaje: $turnaj, den: 19);
        $druhyTurnaj = $this->vlozTurnaj(2024);
        $this->vlozUcast($hrac, TypAktivity::LKD, 2024, hodin: 2, idTurnaje: $druhyTurnaj);
        $this->vlozUcast($hrac, TypAktivity::LKD, 2024, hodin: 2, idTurnaje: $druhyTurnaj, den: 18);
        // instance jedné aktivity (patri_pod) turnaj nejsou, každá se počítá zvlášť
        $this->vlozUcast($hrac, TypAktivity::RPG, 2024, hodin: 1);
        $this->vlozUcast($hrac, TypAktivity::RPG, 2024, hodin: 1);
        dbQuery(<<<'SQL'
INSERT INTO akce_instance(id_hlavni_akce) SELECT MIN(id_akce) FROM akce_seznam WHERE typ = $0 AND rok = 2024
SQL, [
            0 => TypAktivity::RPG,
        ]);
        dbQuery(<<<'SQL'
UPDATE akce_seznam SET patri_pod = $0 WHERE typ = $1 AND rok = 2024
SQL, [
            0 => (int) dbInsertId(),
            1 => TypAktivity::RPG,
        ]);

        $odznaky = $this->odznaky($hrac);
        $souhrn = $odznaky->getSouhrn();

        self::assertSame(4, $souhrn->getPocetAktivit());
        // hodiny jsou skutečný součet všech kol
        self::assertSame(3 + 4 + 5 + 2 + 2 + 1 + 1, $souhrn->getPocetHodin());
        self::assertSame([
            2024 => 4,
        ], $souhrn->getPocetAktivitPodleRocniku());
        self::assertSame(4, $souhrn->getNejvicAktivitZaRocnik());
        self::assertSame(4, $odznaky->getOdznak('maraton')->getHodnota());
        self::assertSame(1, $souhrn->getPocetAktivitVLinii(TypAktivity::DRD));
        self::assertSame(1, $souhrn->getPocetAktivitVLinii(TypAktivity::LKD));
        self::assertSame(2, $souhrn->getPocetAktivitVLinii(TypAktivity::RPG));
        self::assertSame(3, $souhrn->getPocetLinii());
        self::assertSame(3, $souhrn->getNejvicLiniiZaRocnik());
        self::assertSame(1, $odznaky->getOdznak('linie-' . TypAktivity::DRD)->getHodnota());
        self::assertSame(1, $odznaky->getOdznak('linie-' . TypAktivity::LKD)->getHodnota());
        $hodinyPodleLinii = [];
        foreach ($souhrn->getLinie() as $linie) {
            $hodinyPodleLinii[$linie->getIdLinie()] = [$linie->getPocetAktivit(), $linie->getPocetHodin()];
        }
        // pořadí linií při shodě počtu je podle pořadí v menu, tady na něm nezáleží
        self::assertEquals([
            TypAktivity::RPG => [2, 2],
            TypAktivity::DRD => [1, 12],
            TypAktivity::LKD => [1, 4],
        ], $hodinyPodleLinii);
        // do dvou kol jednoho turnaje naskočil jako náhradník, je to jedno naskočení
        self::assertSame(1, $souhrn->getPocetNaskokuJakoNahradnik());
        self::assertSame(2, $souhrn->getPocetTurnaju());
    }

    public function testTurnajJeJenAktivitaTurnajoveLinie(): void
    {
        $hrac = $this->vlozUzivatele();
        $this->vlozPritomnost($hrac, 2024);
        // dvoudílné RPG a dvoudenní wargaming sdílejí id_turnaje, turnaj pro odznak to není
        $dvoudilneRpg = $this->vlozTurnaj(2024);
        $this->vlozUcast($hrac, TypAktivity::RPG, 2024, teamova: true, idTurnaje: $dvoudilneRpg);
        $this->vlozUcast($hrac, TypAktivity::RPG, 2024, teamova: true, idTurnaje: $dvoudilneRpg, den: 18);
        $dvoudenniWargaming = $this->vlozTurnaj(2024);
        $this->vlozUcast($hrac, TypAktivity::WARGAMING, 2024, idTurnaje: $dvoudenniWargaming);
        $this->vlozUcast($hrac, TypAktivity::WARGAMING, 2024, idTurnaje: $dvoudenniWargaming, den: 18);

        $souhrn = $this->odznaky($hrac)->getSouhrn();
        self::assertSame(0, $souhrn->getPocetTurnaju());
        self::assertNull($this->odznaky($hrac)->getOdznak('turnaje')->getStupen());
        // jedna aktivita z nich přesto je, i jedna týmová
        self::assertSame(2, $souhrn->getPocetAktivit());
        self::assertSame(1, $souhrn->getPocetAktivitVLinii(TypAktivity::RPG));
        self::assertSame(1, $souhrn->getPocetAktivitVLinii(TypAktivity::WARGAMING));
        self::assertSame(1, $souhrn->getPocetTymovychAktivit());

        // turnajové linie: s turnajem i bez něj
        foreach ([TypAktivity::TURNAJ_V_DESKOVKACH, TypAktivity::DRD, TypAktivity::DND, TypAktivity::LKD] as $turnajovaLinie) {
            $this->vlozUcast($hrac, $turnajovaLinie, 2024);
        }
        $finale = $this->vlozTurnaj(2024);
        $this->vlozUcast($hrac, TypAktivity::TURNAJ_V_DESKOVKACH, 2024, idTurnaje: $finale);
        $this->vlozUcast($hrac, TypAktivity::TURNAJ_V_DESKOVKACH, 2024, idTurnaje: $finale, den: 18);

        self::assertSame(5, $this->odznaky($hrac)->getSouhrn()->getPocetTurnaju());
        self::assertSame(StupenOdznaku::STRIBRNY, $this->odznaky($hrac)->getOdznak('turnaje')->getStupen());
    }

    public function testSerieRocnikuPreskociRocnikKteryNebyl(): void
    {
        $hrac = $this->vlozUzivatele();
        $this->vlozPritomnost($hrac, 2015, 2018, 2019, 2021, 2022, 2024);

        $odznaky = $this->odznaky($hrac);

        self::assertSame(4, $odznaky->getSouhrn()->getNejdelsiSerieRocniku());
        self::assertSame(StupenOdznaku::BRONZOVY, $odznaky->getOdznak('serie-rocniku')->getStupen());
        self::assertSame(StupenOdznaku::STRIBRNY, $odznaky->getOdznak('rocniky')->getStupen());
        // před rokem 2012 nebyl, odznak pamětníků nemá a jako legacy se mu ani nenabízí
        self::assertNull($odznaky->getOdznak('stara-skola'));
    }

    public function testTurnajeTymyAStaraSkola(): void
    {
        $hrac = $this->vlozUzivatele();
        $this->vlozPritomnost($hrac, 2011, 2024);
        $turnaj = $this->vlozTurnaj(2024);
        // tři kola jednoho týmového turnaje
        $this->vlozUcast($hrac, TypAktivity::LKD, 2024, teamova: true, idTurnaje: $turnaj);
        $this->vlozUcast($hrac, TypAktivity::LKD, 2024, teamova: true, idTurnaje: $turnaj);
        $this->vlozUcast($hrac, TypAktivity::LKD, 2024, teamova: true, idTurnaje: $turnaj);
        // turnaj v deskovkách bez záznamu turnaje je turnaj sám o sobě
        $this->vlozUcast($hrac, TypAktivity::TURNAJ_V_DESKOVKACH, 2024);
        // týmová aktivita, která turnajem není
        $this->vlozUcast($hrac, TypAktivity::LARP, 2024, teamova: true);

        $odznaky = $this->odznaky($hrac);

        self::assertSame(2, $odznaky->getSouhrn()->getPocetTurnaju());
        self::assertSame(2, $odznaky->getSouhrn()->getPocetTymovychAktivit());
        // kola turnaje jsou jedna aktivita
        self::assertSame(3, $odznaky->getSouhrn()->getPocetAktivit());
        self::assertSame(1, $odznaky->getSouhrn()->getPocetAktivitVLinii(TypAktivity::LKD));
        $staraSkola = $odznaky->getOdznak('stara-skola');
        self::assertNotNull($staraSkola);
        self::assertTrue($staraSkola->isZiskany());
        self::assertTrue($staraSkola->isLegacy());
        self::assertTrue($staraSkola->isBezStupnu());
        self::assertSame([
            'zlaty' => 1,
        ], $staraSkola->getPrahy());
        self::assertSame(StupenOdznaku::ZLATY, $staraSkola->getStupen());
    }

    public function testVypravecMaZapocteneJenAktivityKtereUzProbehly(): void
    {
        $vypravec = $this->vlozUzivatele();
        $this->vlozPritomnost($vypravec, 2024, self::LETOS);
        $this->vlozVedenou($vypravec, TypAktivity::RPG, 2023);
        $this->vlozVedenou($vypravec, TypAktivity::RPG, 2024);
        $this->vlozVedenou($vypravec, TypAktivity::LARP, 2024);
        $this->vlozVedenou($vypravec, TypAktivity::RPG, self::LETOS);
        // technickou vedou i lidé, kteří nic nevyprávějí
        $this->vlozVedenou($vypravec, TypAktivity::TECHNICKA, 2024);
        $this->vlozUcast($vypravec, TypAktivity::EPIC, 2024);

        $predGameconem = new OdznakyUzivatele($vypravec, self::LETOS, new \DateTimeImmutable('2026-07-01 12:00:00'));
        self::assertSame(3, $predGameconem->getSouhrn()->getPocetVedenychAktivit());
        self::assertSame([2023, 2024], $predGameconem->getSouhrn()->getRocnikyVypraveni());

        $souhrn = $this->odznaky($vypravec)->getSouhrn();
        self::assertSame(4, $souhrn->getPocetVedenychAktivit());
        self::assertSame([
            2023        => 1,
            2024        => 2,
            self::LETOS => 1,
        ], $souhrn->getPocetVedenychAktivitPodleRocniku());
        self::assertSame(3, $souhrn->getPocetRocnikuVypraveni());
        self::assertSame([
            TypAktivity::RPG  => 3,
            TypAktivity::LARP => 1,
        ], $souhrn->getPocetVedenychAktivitPodleLinii());
        self::assertSame(1, $souhrn->getPocetRocnikuHraniIVypraveni());
        // vedení se nepočítá jako účast hráče
        self::assertSame(1, $souhrn->getPocetAktivit());

        // rozpracovaný návrh aktivity se nikdy nekonal
        $this->vlozVedenou($vypravec, TypAktivity::WARGAMING, 2024, StavAktivity::NOVA);
        // staré ročníky se neuzavíraly, na uzavření ani zamčení se nečeká
        $this->vlozVedenou($vypravec, TypAktivity::EPIC, 2022, StavAktivity::AKTIVOVANA);
        $this->vlozVedenou($vypravec, TypAktivity::EPIC, 2022, StavAktivity::ZAMCENA);
        $sNavrhem = $this->odznaky($vypravec)->getSouhrn();
        self::assertSame(6, $sNavrhem->getPocetVedenychAktivit());
        self::assertSame([2022, 2023, 2024, self::LETOS], $sNavrhem->getRocnikyVypraveni());
        self::assertArrayNotHasKey(TypAktivity::WARGAMING, $sNavrhem->getPocetVedenychAktivitPodleLinii());
        self::assertSame(2, $sNavrhem->getPocetVedenychAktivitPodleRocniku()[2024]);

        $odznaky = $this->odznaky($vypravec);
        self::assertSame(StupenOdznaku::BRONZOVY, $odznaky->getOdznak('vedene-aktivity')->getStupen());
        self::assertSame(StupenOdznaku::BRONZOVY, $odznaky->getOdznak('rocniky-vypraveni')->getStupen());
        self::assertSame(StupenOdznaku::BRONZOVY, $odznaky->getOdznak('obe-strany-stolu')->getStupen());
    }

    public function testVedenaAktivitaKteraZustalaJenPublikovanaSeOdRoku2014Nepocita(): void
    {
        $vypravec = $this->vlozUzivatele();
        // do roku 2013 zůstávaly publikované i aktivity, které proběhly
        $this->vlozVedenou($vypravec, TypAktivity::RPG, 2012, StavAktivity::PUBLIKOVANA);
        $this->vlozVedenou($vypravec, TypAktivity::RPG, 2013, StavAktivity::PUBLIKOVANA);
        $this->vlozVedenou($vypravec, TypAktivity::LARP, 2013, StavAktivity::PRIPRAVENA);
        // od roku 2014 je to aktivita, která se vypsala, ale neproběhla
        $this->vlozVedenou($vypravec, TypAktivity::RPG, 2014, StavAktivity::PUBLIKOVANA);
        $this->vlozVedenou($vypravec, TypAktivity::RPG, 2014, StavAktivity::PRIPRAVENA);
        $this->vlozVedenou($vypravec, TypAktivity::EPIC, 2024, StavAktivity::PUBLIKOVANA);
        $this->vlozVedenou($vypravec, TypAktivity::EPIC, self::LETOS, StavAktivity::PRIPRAVENA);
        $this->vlozVedenou($vypravec, TypAktivity::WARGAMING, 2014, StavAktivity::AKTIVOVANA);

        $souhrn = $this->odznaky($vypravec)->getSouhrn();

        self::assertSame([
            2012 => 1,
            2013 => 2,
            2014 => 1,
        ], $souhrn->getPocetVedenychAktivitPodleRocniku());
        self::assertSame(4, $souhrn->getPocetVedenychAktivit());
        self::assertSame([
            TypAktivity::RPG       => 2,
            TypAktivity::LARP      => 1,
            TypAktivity::WARGAMING => 1,
        ], $souhrn->getPocetVedenychAktivitPodleLinii());
        // jen vedený ročník není ročník účasti
        self::assertSame([], $souhrn->getRocniky());
        self::assertFalse($souhrn->isPrazdny());
    }

    public function testOdkliknutaDochazkaDelaRocnikIBezRolePritomnosti(): void
    {
        $hrac = $this->vlozUzivatele();
        $this->vlozPritomnost($hrac, 2022);
        $this->vlozUcast($hrac, TypAktivity::RPG, 2022);
        // v roce 2023 roli přítomnosti nedostal, vypravěči ho ale odklikli
        $this->vlozUcast($hrac, TypAktivity::RPG, 2023);
        $this->vlozUcast($hrac, TypAktivity::LARP, 2023, StavPrihlaseni::DORAZIL_JAKO_NAHRADNIK);
        // přihláška bez docházky potřebuje roli, ročník odvozený z docházky jí nestačí
        $this->vlozUcast($hrac, TypAktivity::PREDNASKA, 2023, StavPrihlaseni::PRIHLASEN);
        // rok 2024 má jen přihlášku bez docházky a bez role: ročník to není
        $this->vlozUcast($hrac, TypAktivity::EPIC, 2024, StavPrihlaseni::PRIHLASEN);

        $odznaky = $this->odznaky($hrac);
        $souhrn = $odznaky->getSouhrn();

        self::assertSame([2022, 2023], $souhrn->getRocniky());
        self::assertSame(2, $souhrn->getPocetRocniku());
        self::assertSame(2022, $souhrn->getPrvniRocnik());
        self::assertSame(2023, $souhrn->getPosledniRocnik());
        self::assertSame(2, $souhrn->getNejdelsiSerieRocniku());
        self::assertSame(1, $souhrn->getPocetRocnikuPred(2023));
        self::assertSame(2, $odznaky->getOdznak('rocniky')->getHodnota());
        self::assertSame([
            2022 => 1,
            2023 => 2,
        ], $souhrn->getPocetAktivitPodleRocniku());
        self::assertSame(0, $souhrn->getPocetAktivitVLinii(TypAktivity::PREDNASKA));
        self::assertSame(0, $souhrn->getPocetAktivitVLinii(TypAktivity::EPIC));
        self::assertSoucetZaRocnikySedi($souhrn);

        // jediná odkliknutá aktivita bez jakékoli role: ročník i aktivita se ukážou spolu
        $bezRole = $this->vlozUzivatele();
        $this->vlozUcast($bezRole, TypAktivity::RPG, self::LETOS);
        $souhrnBezRole = $this->odznaky($bezRole)->getSouhrn();
        self::assertSame([self::LETOS], $souhrnBezRole->getRocniky());
        self::assertSame(1, $souhrnBezRole->getPocetAktivit());
        self::assertSoucetZaRocnikySedi($souhrnBezRole);
    }

    public function testLetosniNepotvrzenaUcastSePocitaAzNaZamceneNeboUzavreneAktivite(): void
    {
        $hrac = $this->vlozUzivatele();
        $this->vlozPritomnost($hrac, 2025, self::LETOS);
        // po konci, ale aktivita je pořád otevřená: vypravěč ještě může uložit docházku a přihlášku nedorazivšího smazat
        $this->vlozUcast($hrac, TypAktivity::RPG, self::LETOS, StavPrihlaseni::PRIHLASEN, stavAktivity: StavAktivity::AKTIVOVANA);
        $this->vlozUcast($hrac, TypAktivity::EPIC, self::LETOS, StavPrihlaseni::PRIHLASEN, stavAktivity: StavAktivity::PUBLIKOVANA);
        // přednáška, kterou po začátku zamkl automat a nikdo ji neuzavřel
        $this->vlozUcast($hrac, TypAktivity::PREDNASKA, self::LETOS, StavPrihlaseni::PRIHLASEN, hodin: 2, stavAktivity: StavAktivity::ZAMCENA);
        $this->vlozUcast($hrac, TypAktivity::LARP, self::LETOS, StavPrihlaseni::PRIHLASEN, stavAktivity: StavAktivity::UZAVRENA);
        // odkliknutá docházka na stavu aktivity nezávisí
        $this->vlozUcast($hrac, TypAktivity::WARGAMING, self::LETOS, stavAktivity: StavAktivity::AKTIVOVANA);
        // minulý ročník se neuzavíral všude, tam stav aktivity nerozhoduje
        $this->vlozUcast($hrac, TypAktivity::DESKOHERNA, 2025, StavPrihlaseni::PRIHLASEN, stavAktivity: StavAktivity::AKTIVOVANA);

        $souhrn = $this->odznaky($hrac)->getSouhrn();

        self::assertSame([
            2025        => 1,
            self::LETOS => 3,
        ], $souhrn->getPocetAktivitPodleRocniku());
        self::assertSame(0, $souhrn->getPocetAktivitVLinii(TypAktivity::RPG));
        self::assertSame(0, $souhrn->getPocetAktivitVLinii(TypAktivity::EPIC));
        self::assertSame(1, $souhrn->getPocetAktivitVLinii(TypAktivity::PREDNASKA));
        self::assertSame(1, $souhrn->getPocetAktivitVLinii(TypAktivity::LARP));
        self::assertSame(1, $souhrn->getPocetAktivitVLinii(TypAktivity::WARGAMING));
        self::assertSame(1, $souhrn->getPocetAktivitVLinii(TypAktivity::DESKOHERNA));
        // přihlášku tam ale má, tip na „novou linii“ nedostane
        self::assertTrue($souhrn->isLetosPrihlasenVLinii(TypAktivity::RPG));

        // zamčená se zamyká krátce po začátku, započte se až po konci (17. 7. 10:00 až 12:00)
        $behemPrednasky = new OdznakyUzivatele($hrac, self::LETOS, new \DateTimeImmutable('2026-07-17 11:00:00'));
        self::assertSame(0, $behemPrednasky->getSouhrn()->getPocetAktivitVLinii(TypAktivity::PREDNASKA));
    }

    public function testPrihlaseniNaAktivituKterouSamVedeNeniUcast(): void
    {
        $vypravec = $this->vlozUzivatele();
        $this->vlozPritomnost($vypravec, 2023, 2024);
        // vede aktivitu a je na ní i odkliknutý jako hráč: je to jen vedená aktivita
        foreach ([[2023, StavPrihlaseni::PRIHLASEN_A_DORAZIL], [2023, StavPrihlaseni::PRIHLASEN], [2024, StavPrihlaseni::DORAZIL_JAKO_NAHRADNIK]] as [$rok, $stav]) {
            $this->vlozOrganizatora($vypravec, $this->vlozUcast($vypravec, TypAktivity::RPG, $rok, $stav, teamova: true));
        }
        // rok 2025: bez role přítomnosti, odkliknutý jen na vlastní aktivitě, ročník účasti z toho není
        $this->vlozOrganizatora($vypravec, $this->vlozUcast($vypravec, TypAktivity::LARP, 2025));

        $odznaky = $this->odznaky($vypravec);
        $souhrn = $odznaky->getSouhrn();

        self::assertSame(4, $souhrn->getPocetVedenychAktivit());
        self::assertSame(0, $souhrn->getPocetAktivit());
        self::assertSame(0, $souhrn->getPocetHodin());
        self::assertSame(0, $souhrn->getPocetNaskokuJakoNahradnik());
        self::assertSame(0, $souhrn->getPocetTymovychAktivit());
        self::assertSame([], $souhrn->getLinie());
        self::assertSame([2023, 2024], $souhrn->getRocniky());
        self::assertSame(0, $souhrn->getPocetRocnikuHraniIVypraveni());
        self::assertNull($odznaky->getOdznak('obe-strany-stolu')->getStupen());

        // cizí aktivita ve stejném ročníku už obě strany stolu dává
        $this->vlozUcast($vypravec, TypAktivity::EPIC, 2024);
        // a cizí vypravěč na aktivitě nic nemění
        $this->vlozOrganizatora($this->vlozUzivatele(), $this->vlozUcast($vypravec, TypAktivity::EPIC, 2023));
        $sCizi = $this->odznaky($vypravec)->getSouhrn();
        self::assertSame(2, $sCizi->getPocetAktivit());
        self::assertSame(2, $sCizi->getPocetRocnikuHraniIVypraveni());
        self::assertSoucetZaRocnikySedi($sCizi);
    }

    public function testKoloTurnajeBezCasuSeRadiAzZaKolaSCasem(): void
    {
        $hrac = $this->vlozUzivatele();
        $this->vlozPritomnost($hrac, 2024);
        $turnaj = $this->vlozTurnaj(2024);
        // kolo bez času je vložené první (nižší id_akce), linii turnaje přesto určí kolo s časem
        $koloBezCasu = $this->vlozUcast($hrac, TypAktivity::LKD, 2024, idTurnaje: $turnaj);
        dbQuery(<<<'SQL'
UPDATE akce_seznam SET zacatek = NULL, konec = NULL WHERE id_akce = $0
SQL, [
            0 => $koloBezCasu,
        ]);
        $this->vlozUcast($hrac, TypAktivity::DRD, 2024, hodin: 3, idTurnaje: $turnaj, den: 19);
        // dvě kola bez času: rozhodne id_akce
        $druhyTurnaj = $this->vlozTurnaj(2024);
        $prvniVlozene = $this->vlozUcast($hrac, TypAktivity::TURNAJ_V_DESKOVKACH, 2024, idTurnaje: $druhyTurnaj);
        $druheVlozene = $this->vlozUcast($hrac, TypAktivity::DND, 2024, idTurnaje: $druhyTurnaj);
        dbQuery(<<<'SQL'
UPDATE akce_seznam SET zacatek = NULL, konec = NULL WHERE id_akce IN ($0)
SQL, [
            0 => [$prvniVlozene, $druheVlozene],
        ]);

        $souhrn = $this->odznaky($hrac)->getSouhrn();

        self::assertSame(2, $souhrn->getPocetAktivit());
        self::assertSame(1, $souhrn->getPocetAktivitVLinii(TypAktivity::DRD));
        self::assertSame(0, $souhrn->getPocetAktivitVLinii(TypAktivity::LKD));
        self::assertSame(1, $souhrn->getPocetAktivitVLinii(TypAktivity::TURNAJ_V_DESKOVKACH));
        self::assertSame(0, $souhrn->getPocetAktivitVLinii(TypAktivity::DND));
        // kolo bez času nepřidá žádné hodiny
        self::assertSame(3, $souhrn->getPocetHodin());
        self::assertSame(2, $souhrn->getPocetTurnaju());
    }

    public function testTurnajMaRocnikALiniiPodlePrvnihoZapoctenehoKola(): void
    {
        $hrac = $this->vlozUzivatele();
        // v roce 2023 roli přítomnosti nemá: první kolo s pouhou přihláškou se nepočítá
        $turnaj = $this->vlozTurnaj(2023);
        $this->vlozUcast($hrac, TypAktivity::DRD, 2023, StavPrihlaseni::PRIHLASEN, hodin: 5, teamova: true, idTurnaje: $turnaj, den: 17);
        $this->vlozUcast($hrac, TypAktivity::LKD, 2023, hodin: 3, idTurnaje: $turnaj, den: 18);
        $this->vlozUcast($hrac, TypAktivity::DRD, 2023, hodin: 2, idTurnaje: $turnaj, den: 19);
        // kolo, které sám vede, se mu jako hráči také nepočítá
        $this->vlozOrganizatora($hrac, $this->vlozUcast($hrac, TypAktivity::DND, 2023, hodin: 6, idTurnaje: $turnaj, den: 16));

        $souhrn = $this->odznaky($hrac)->getSouhrn();

        self::assertSame(1, $souhrn->getPocetAktivit());
        self::assertSame(1, $souhrn->getPocetAktivitVLinii(TypAktivity::LKD));
        self::assertSame(0, $souhrn->getPocetAktivitVLinii(TypAktivity::DRD));
        self::assertSame(0, $souhrn->getPocetAktivitVLinii(TypAktivity::DND));
        // hodiny jen ze započtených kol
        self::assertSame(5, $souhrn->getPocetHodin());
        // týmové bylo jen nezapočtené kolo
        self::assertSame(0, $souhrn->getPocetTymovychAktivit());
        self::assertSame(1, $souhrn->getPocetTurnaju());
        self::assertSame([2023], $souhrn->getRocniky());
        self::assertSoucetZaRocnikySedi($souhrn);
    }

    public function testTurnajSNekterymiKolyTymovymiASKolyRuznychLinii(): void
    {
        $hrac = $this->vlozUzivatele();
        $this->vlozPritomnost($hrac, 2024);
        // jedno týmové kolo stačí, aby byl turnaj týmová aktivita, a počítá se jednou
        $smiseny = $this->vlozTurnaj(2024);
        $this->vlozUcast($hrac, TypAktivity::LKD, 2024, idTurnaje: $smiseny, den: 17);
        $this->vlozUcast($hrac, TypAktivity::LKD, 2024, teamova: true, idTurnaje: $smiseny, den: 18);
        $this->vlozUcast($hrac, TypAktivity::LKD, 2024, teamova: true, idTurnaje: $smiseny, den: 19);
        // první kolo v turnajové linii, druhé v jiné: turnaj to je, linii má podle prvního kola
        $zacinaTurnajem = $this->vlozTurnaj(2024);
        $this->vlozUcast($hrac, TypAktivity::TURNAJ_V_DESKOVKACH, 2024, hodin: 2, idTurnaje: $zacinaTurnajem, den: 17);
        $this->vlozUcast($hrac, TypAktivity::EPIC, 2024, hodin: 3, idTurnaje: $zacinaTurnajem, den: 18);
        // první kolo v jiné linii, druhé v turnajové: podle prvního kola to turnaj není
        $zacinaJinde = $this->vlozTurnaj(2024);
        $this->vlozUcast($hrac, TypAktivity::RPG, 2024, hodin: 1, idTurnaje: $zacinaJinde, den: 17);
        $this->vlozUcast($hrac, TypAktivity::DRD, 2024, hodin: 1, idTurnaje: $zacinaJinde, den: 18);

        $souhrn = $this->odznaky($hrac)->getSouhrn();

        self::assertSame(3, $souhrn->getPocetAktivit());
        self::assertSame(1, $souhrn->getPocetTymovychAktivit());
        self::assertSame(2, $souhrn->getPocetTurnaju());
        self::assertSame(1, $souhrn->getPocetAktivitVLinii(TypAktivity::LKD));
        self::assertSame(1, $souhrn->getPocetAktivitVLinii(TypAktivity::TURNAJ_V_DESKOVKACH));
        self::assertSame(1, $souhrn->getPocetAktivitVLinii(TypAktivity::RPG));
        self::assertSame(0, $souhrn->getPocetAktivitVLinii(TypAktivity::EPIC));
        self::assertSame(0, $souhrn->getPocetAktivitVLinii(TypAktivity::DRD));
        self::assertSame(3, $souhrn->getPocetLinii());
        $hodinyPodleLinii = [];
        foreach ($souhrn->getLinie() as $linie) {
            $hodinyPodleLinii[$linie->getIdLinie()] = $linie->getPocetHodin();
        }
        // hodiny všech kol jdou linii prvního kola
        self::assertEquals([
            TypAktivity::LKD                 => 12,
            TypAktivity::TURNAJ_V_DESKOVKACH => 5,
            TypAktivity::RPG                 => 2,
        ], $hodinyPodleLinii);
    }

    public function testPrilisDlouhaNeboZapornaDelkaNepridaHodiny(): void
    {
        $hrac = $this->vlozUzivatele();
        $this->vlozPritomnost($hrac, 2024);
        // přesně 24 hodin se ještě počítá
        $this->nastavCas($this->vlozUcast($hrac, TypAktivity::RPG, 2024), '2024-07-17 10:00:00', '2024-07-18 10:00:00');
        // o minutu delší už ne (celodenní herna, chyba v čase)
        $this->nastavCas($this->vlozUcast($hrac, TypAktivity::DESKOHERNA, 2024), '2024-07-17 10:00:00', '2024-07-18 10:01:00');
        // konec před začátkem a nulová délka
        $this->nastavCas($this->vlozUcast($hrac, TypAktivity::LARP, 2024), '2024-07-17 10:00:00', '2024-07-17 08:00:00');
        $this->nastavCas($this->vlozUcast($hrac, TypAktivity::EPIC, 2024), '2024-07-17 10:00:00', '2024-07-17 10:00:00');
        $this->nastavCas($this->vlozUcast($hrac, TypAktivity::PREDNASKA, 2024), '2024-07-17 10:00:00', '2024-07-17 10:30:00');

        $souhrn = $this->odznaky($hrac)->getSouhrn();

        // aktivity se počítají všechny, jen bez hodin
        self::assertSame(5, $souhrn->getPocetAktivit());
        // 24 + 0,5 zaokrouhleno
        self::assertSame(25, $souhrn->getPocetHodin());
        $hodinyPodleLinii = [];
        foreach ($souhrn->getLinie() as $linie) {
            $hodinyPodleLinii[$linie->getIdLinie()] = $linie->getPocetHodin();
        }
        self::assertSame(24, $hodinyPodleLinii[TypAktivity::RPG]);
        self::assertSame(0, $hodinyPodleLinii[TypAktivity::DESKOHERNA]);
        self::assertSame(0, $hodinyPodleLinii[TypAktivity::LARP]);
        self::assertSame(0, $hodinyPodleLinii[TypAktivity::EPIC]);
    }

    public function testStupenOdznakuSeLamePresneNaPrahu(): void
    {
        $hrac = $this->vlozUzivatele();
        $this->vlozPritomnost($hrac, 2024);
        foreach (range(1, 4) as $ignored) {
            $this->vlozUcast($hrac, TypAktivity::RPG, 2024);
        }

        $podPrahem = $this->odznaky($hrac);
        $aktivity = $podPrahem->getOdznak('aktivity');
        self::assertSame([
            'bronzovy' => 5,
            'stribrny' => 25,
            'zlaty'    => 75,
        ], $aktivity->getPrahy());
        self::assertSame(4, $aktivity->getHodnota());
        self::assertFalse($aktivity->isZiskany());
        self::assertNull($aktivity->getStupen());
        self::assertSame(StupenOdznaku::BRONZOVY, $aktivity->getDalsiStupen());
        self::assertSame(5, $aktivity->getDalsiPrah());
        self::assertSame(1, $aktivity->getZbyvaDoDalsihoStupne());
        self::assertSame('1 aktivitu', $aktivity->getZbyvaSJednotkou());
        self::assertEqualsWithDelta(0.8, $aktivity->getPostup(), 0.0001);
        // linie RPG má práh stříbra na pěti
        self::assertSame(StupenOdznaku::BRONZOVY, $podPrahem->getOdznak('linie-' . TypAktivity::RPG)->getStupen());
        self::assertNotContains($aktivity, $podPrahem->getZiskaneOdznaky());

        $this->vlozUcast($hrac, TypAktivity::RPG, 2024);

        $naPrahu = $this->odznaky($hrac);
        $aktivity = $naPrahu->getOdznak('aktivity');
        self::assertTrue($aktivity->isZiskany());
        self::assertSame(StupenOdznaku::BRONZOVY, $aktivity->getStupen());
        self::assertSame(StupenOdznaku::STRIBRNY, $aktivity->getDalsiStupen());
        self::assertSame(20, $aktivity->getZbyvaDoDalsihoStupne());
        self::assertSame('20 aktivit', $aktivity->getZbyvaSJednotkou());
        self::assertFalse($aktivity->isNaMaximu());
        self::assertSame(StupenOdznaku::STRIBRNY, $naPrahu->getOdznak('linie-' . TypAktivity::RPG)->getStupen());
        self::assertSame(StupenOdznaku::BRONZOVY, $naPrahu->getOdznak('maraton')->getStupen());
        self::assertContains($aktivity, $naPrahu->getZiskaneOdznaky());
    }

    public function testOdznakNaVsechStupnichBezDatabaze(): void
    {
        $definice = new DefiniceOdznaku(
            kod: 'zkusebni',
            nazev: 'Zkušební',
            popis: 'Za zkoušení.',
            kategorie: KategorieOdznaku::HRANI,
            prahy: [2, 5, 10],
            hodnota: static fn () => 0,
            jednotka: ['aktivitu', 'aktivity', 'aktivit'],
        );
        $ocekavane = [
            0  => [null, StupenOdznaku::BRONZOVY, 2],
            1  => [null, StupenOdznaku::BRONZOVY, 1],
            2  => [StupenOdznaku::BRONZOVY, StupenOdznaku::STRIBRNY, 3],
            4  => [StupenOdznaku::BRONZOVY, StupenOdznaku::STRIBRNY, 1],
            5  => [StupenOdznaku::STRIBRNY, StupenOdznaku::ZLATY, 5],
            9  => [StupenOdznaku::STRIBRNY, StupenOdznaku::ZLATY, 1],
            10 => [StupenOdznaku::ZLATY, null, null],
            99 => [StupenOdznaku::ZLATY, null, null],
        ];
        foreach ($ocekavane as $hodnota => [$stupen, $dalsiStupen, $zbyva]) {
            $odznak = new Odznak($definice, $hodnota);
            self::assertSame($stupen, $odznak->getStupen(), "stupeň při hodnotě {$hodnota}");
            self::assertSame($dalsiStupen, $odznak->getDalsiStupen(), "další stupeň při hodnotě {$hodnota}");
            self::assertSame($zbyva, $odznak->getZbyvaDoDalsihoStupne(), "zbývá při hodnotě {$hodnota}");
            self::assertSame($hodnota >= 2, $odznak->isZiskany());
            self::assertSame($hodnota >= 10, $odznak->isNaMaximu());
        }
        self::assertSame('1 aktivitu', (new Odznak($definice, 1))->getHodnotaSJednotkou());
        self::assertSame('3 aktivity', (new Odznak($definice, 3))->getHodnotaSJednotkou());
        self::assertSame('5 aktivit', (new Odznak($definice, 5))->getHodnotaSJednotkou());
        self::assertSame(1.0, (new Odznak($definice, 10))->getPostup());

        $this->expectException(\LogicException::class);
        new DefiniceOdznaku('spatny', 'Špatný', '', KategorieOdznaku::HRANI, [5, 2, 10], static fn () => 0, ['a', 'b', 'c']);
    }

    public function testTextKeSdileniMaSpravnyTvarProKazdyStupenBezStupnuILegacy(): void
    {
        $definice = static fn (array $prahy, bool $legacy = false) => new DefiniceOdznaku(
            kod: 'zkusebni',
            nazev: 'V čele stolu',
            popis: 'Za zkoušení.',
            kategorie: KategorieOdznaku::VYPRAVENI,
            prahy: $prahy,
            hodnota: static fn () => 0,
            jednotka: ['vedenou aktivitu', 'vedené aktivity', 'vedených aktivit'],
            legacy: $legacy,
        );

        self::assertNull((new Odznak($definice([2, 5, 10]), 1))->getTextKeSdileni(), 'Nezískaným se nikdo nechlubí');
        self::assertSame(
            'Mám na GameConu bronzový odznak V čele stolu za 1 vedenou aktivitu. A ty?',
            (new Odznak($definice([1, 5, 10]), 1))->getTextKeSdileni(),
        );
        self::assertSame(
            'Mám na GameConu stříbrný odznak V čele stolu za 7 vedených aktivit. A ty?',
            (new Odznak($definice([1, 5, 10]), 7))->getTextKeSdileni(),
        );
        self::assertSame(
            'Mám na GameConu zlatý odznak V čele stolu za 92 vedených aktivit. A ty?',
            (new Odznak($definice([1, 5, 10]), 92))->getTextKeSdileni(),
        );
        self::assertSame(
            'Mám na GameConu odznak V čele stolu za 3 vedené aktivity. A ty?',
            (new Odznak($definice([2]), 3))->getTextKeSdileni(),
            'Odznak bez stupňů není „zlatý“',
        );
        self::assertSame(
            'Mám z GameConu na památku stříbrný odznak V čele stolu za 7 vedených aktivit. Pamatuješ?',
            (new Odznak($definice([1, 5, 10], true), 7))->getTextKeSdileni(),
        );
        self::assertSame(
            'Mám z GameConu na památku odznak V čele stolu za 2 vedené aktivity. Pamatuješ?',
            (new Odznak($definice([1], true), 2))->getTextKeSdileni(),
        );
    }

    public function testOdznakLinieKteraUzNebeziJeLegacyAUkazujeSeJenZiskany(): void
    {
        $pametnik = $this->vlozUzivatele();
        $this->vlozPritomnost($pametnik, 2018, 2019);
        foreach (range(1, 6) as $ignored) {
            $this->vlozUcast($pametnik, TypAktivity::DRD, 2018);
        }
        $this->vlozUcast($pametnik, TypAktivity::WORKSHOP, 2019);
        $novacek = $this->vlozUzivatele();
        $this->vlozPritomnost($novacek, 2024);
        $this->vlozUcast($novacek, TypAktivity::RPG, 2024);

        $odznakyPametnika = $this->odznaky($pametnik);
        $drd = $odznakyPametnika->getOdznak('linie-' . TypAktivity::DRD);
        self::assertNotNull($drd);
        self::assertTrue($drd->isLegacy());
        self::assertTrue($drd->isZiskany());
        self::assertSame(KategorieOdznaku::LINIE, $drd->getKategorie());
        self::assertSame(TypAktivity::DRD, $drd->getLinie()->id());
        self::assertSame(StupenOdznaku::STRIBRNY, $drd->getStupen());
        // v legacy odznaku už postoupit nejde
        self::assertNull($drd->getDalsiStupen());
        self::assertNull($drd->getDalsiPrah());
        self::assertNull($drd->getZbyvaDoDalsihoStupne());
        self::assertSame(1.0, $drd->getPostup());
        // neaktivní typ je legacy, i když v menu zůstal
        self::assertTrue($odznakyPametnika->getOdznak('linie-' . TypAktivity::WORKSHOP)->isLegacy());
        // běžící linie, kde nebyl, se ukazuje jako nezískaná
        $rpg = $odznakyPametnika->getOdznak('linie-' . TypAktivity::RPG);
        self::assertFalse($rpg->isLegacy());
        self::assertFalse($rpg->isZiskany());
        self::assertTrue($odznakyPametnika->getSouhrn()->getLinie()[0]->isLegacy());

        $odznakyNovacka = $this->odznaky($novacek);
        self::assertNull($odznakyNovacka->getOdznak('linie-' . TypAktivity::DRD));
        self::assertNull($odznakyNovacka->getOdznak('linie-' . TypAktivity::WORKSHOP));
        self::assertNull($odznakyNovacka->getOdznak('linie-' . TypAktivity::LKD));
        self::assertNull($odznakyNovacka->getOdznak('linie-' . TypAktivity::TECHNICKA));
        foreach ($odznakyNovacka->getOdznaky() as $odznak) {
            self::assertFalse($odznak->isLegacy(), $odznak->getKod());
        }
        foreach ([$odznakyPametnika, $odznakyNovacka] as $odznaky) {
            foreach ($odznaky->getTipy(50) as $tip) {
                self::assertFalse($tip->getOdznak()->isLegacy(), $tip->getText());
                self::assertNotContains(
                    $tip->getLinie()?->id(),
                    [TypAktivity::DRD, TypAktivity::WORKSHOP, TypAktivity::LKD, TypAktivity::TECHNICKA],
                    $tip->getText(),
                );
            }
        }
    }

    public function testTipyZvouNaNevyzkouseneLinieZMenuANaNejblizsiStupne(): void
    {
        $hrac = $this->vlozUzivatele();
        $this->vlozPritomnost($hrac, 2023, 2024);
        foreach (range(1, 4) as $ignored) {
            $this->vlozUcast($hrac, TypAktivity::RPG, 2024, hodin: 1);
        }
        $this->vlozUcast($hrac, TypAktivity::LARP, 2023, hodin: 1);
        $this->vlozUcast($hrac, TypAktivity::DRD, 2023, hodin: 1);

        $odznaky = $this->odznaky($hrac);

        $vsechny = $odznaky->getTipy(50);
        $noveLinie = array_values(array_filter($vsechny, static fn (Tip $tip) => $tip->getTyp() === TypTipu::NOVA_LINIE));
        $dalsiStupne = array_values(array_filter($vsechny, static fn (Tip $tip) => $tip->getTyp() === TypTipu::DALSI_STUPEN));
        $nevyzkousene = array_diff(self::LINIE_V_MENU, [TypAktivity::RPG, TypAktivity::LARP]);
        $idLinii = array_map(static fn (Tip $tip) => $tip->getLinie()->id(), $noveLinie);
        self::assertEqualsCanonicalizing($nevyzkousene, $idLinii);
        // v pořadí menu
        $poradi = array_map(static fn (Tip $tip) => (int) $tip->getLinie()->poradi(), $noveLinie);
        $serazene = $poradi;
        sort($serazene);
        self::assertSame($serazene, $poradi);
        foreach ($noveLinie as $tip) {
            self::assertSame($tip->getLinie()->url(), $tip->getUrl());
            self::assertStringContainsString((string) $tip->getLinie()->nazev(), $tip->getText());
            self::assertSame(0, $tip->getOdznak()->getHodnota());
        }

        // od nejrozpracovanějšího: 6 aktivit ze 25 je dál než 2 ročníky z 5
        $kody = array_map(static fn (Tip $tip) => $tip->getOdznak()->getKod(), $dalsiStupne);
        self::assertSame('linie-' . TypAktivity::RPG, $kody[0]);
        self::assertSame('Ještě 1 aktivitu do stříbrného odznaku Kostky a představivost.', $dalsiStupne[0]->getText());
        self::assertSame(TypAktivity::zId(TypAktivity::RPG)->url(), $dalsiStupne[0]->getUrl());
        self::assertContains('rocniky', $kody);
        self::assertContains('ruzne-linie', $kody);
        self::assertLessThan(array_search('aktivity', $kody, true), array_search('ruzne-linie', $kody, true));
        foreach ($dalsiStupne as $tip) {
            self::assertGreaterThan(0, $tip->getOdznak()->getHodnota(), $tip->getText());
            self::assertNotNull($tip->getOdznak()->getDalsiStupen());
        }
        // nejlepší ročník a řada ročníků se nedají jen tak „dohrát“, do tipů nepatří
        self::assertNotContains('maraton', $kody);
        self::assertNotContains('serie-rocniku', $kody);
        self::assertNotContains('pestry-rocnik', $kody);
        // kde nezačal, tam tip na stupeň nedostane
        self::assertNotContains('vedene-aktivity', $kody);

        $pet = $odznaky->getTipy();
        self::assertCount(5, $pet);
        self::assertSame(
            [TypTipu::DALSI_STUPEN, TypTipu::DALSI_STUPEN, TypTipu::DALSI_STUPEN, TypTipu::NOVA_LINIE, TypTipu::NOVA_LINIE],
            array_map(static fn (Tip $tip) => $tip->getTyp(), $pet),
        );
        self::assertCount(1, $odznaky->getTipy(1));
        self::assertSame([], $odznaky->getTipy(0));
    }

    public function testTipNaNovouLiniiVynechaLiniiSLetosniPrihlaskou(): void
    {
        $hrac = $this->vlozUzivatele();
        $this->vlozPritomnost($hrac, 2024);
        $this->vlozUcast($hrac, TypAktivity::RPG, 2024);
        // letos přihlášen, ale ještě nepřítomen: účast to zatím není
        $this->vlozUcast($hrac, TypAktivity::LARP, self::LETOS, StavPrihlaseni::PRIHLASEN);
        // loňská nezapočtená přihláška (na ročníku nebyl) tip neschová
        $this->vlozUcast($hrac, TypAktivity::EPIC, 2025, StavPrihlaseni::PRIHLASEN);
        $this->vlozUcast($hrac, TypAktivity::TECHNICKA, self::LETOS, StavPrihlaseni::PRIHLASEN);

        $odznaky = new OdznakyUzivatele($hrac, self::LETOS, new \DateTimeImmutable('2026-07-01 12:00:00'));
        $souhrn = $odznaky->getSouhrn();

        self::assertSame(1, $souhrn->getPocetAktivit());
        self::assertSame(0, $souhrn->getPocetAktivitVLinii(TypAktivity::LARP));
        self::assertSame([TypAktivity::LARP], $souhrn->getLinieSLetosniPrihlaskou());
        self::assertTrue($souhrn->isLetosPrihlasenVLinii(TypAktivity::LARP));
        self::assertFalse($souhrn->isLetosPrihlasenVLinii(TypAktivity::EPIC));
        self::assertFalse($souhrn->isLetosPrihlasenVLinii(TypAktivity::RPG));
        $noveLinie = array_map(
            static fn (Tip $tip) => $tip->getLinie()->id(),
            array_values(array_filter($odznaky->getTipy(50), static fn (Tip $tip) => $tip->getTyp() === TypTipu::NOVA_LINIE)),
        );
        self::assertEqualsCanonicalizing(
            array_diff(self::LINIE_V_MENU, [TypAktivity::RPG, TypAktivity::LARP]),
            $noveLinie,
        );
        // odznak linie se dál ukazuje jako nezískaný, jen se na ni nezve
        self::assertSame(0, $odznaky->getOdznak('linie-' . TypAktivity::LARP)->getHodnota());
    }

    public function testTipNaNovouLiniiVynechaLiniiKterouUzivatelVede(): void
    {
        $vypravec = $this->vlozUzivatele();
        // v RPG jen vede, nikdy nehrál
        $this->vlozVedenou($vypravec, TypAktivity::RPG, 2023);
        $this->vlozVedenou($vypravec, TypAktivity::RPG, 2024);
        // larp vede letos poprvé a aktivita teprve bude, zatím je jen publikovaná
        $this->vlozVedenou($vypravec, TypAktivity::LARP, self::LETOS, StavAktivity::PUBLIKOVANA);
        // letošní přednáška ještě nemá čas
        $prednaskaBezCasu = $this->vlozAktivitu(TypAktivity::PREDNASKA, self::LETOS, stav: StavAktivity::PRIPRAVENA);
        dbQuery(<<<'SQL'
UPDATE akce_seznam SET zacatek = NULL, konec = NULL WHERE id_akce = $0
SQL, [
            0 => $prednaskaBezCasu,
        ]);
        $this->vlozOrganizatora($vypravec, $prednaskaBezCasu);
        // rozpracovaný návrh linii vedenou nedělá, stejně jako loňská aktivita, která neproběhla, nebo cizí aktivita
        $this->vlozVedenou($vypravec, TypAktivity::EPIC, self::LETOS, StavAktivity::NOVA);
        $this->vlozVedenou($vypravec, TypAktivity::WARGAMING, 2025, StavAktivity::PUBLIKOVANA);
        $this->vlozVedenou($this->vlozUzivatele(), TypAktivity::DESKOHERNA, 2024);

        $odznaky = new OdznakyUzivatele($vypravec, self::LETOS, new \DateTimeImmutable('2026-07-01 12:00:00'));
        $souhrn = $odznaky->getSouhrn();

        self::assertSame(0, $souhrn->getPocetAktivit());
        // letošní, které ještě neproběhly, se do počtů vedených nepočítají
        self::assertSame(2, $souhrn->getPocetVedenychAktivit());
        self::assertSame([
            TypAktivity::RPG => 2,
        ], $souhrn->getPocetVedenychAktivitPodleLinii());
        self::assertSame([2023, 2024], $souhrn->getRocnikyVypraveni());
        self::assertTrue($souhrn->isVypravecVLinii(TypAktivity::RPG));
        self::assertTrue($souhrn->isVypravecVLinii(TypAktivity::LARP));
        self::assertTrue($souhrn->isVypravecVLinii(TypAktivity::PREDNASKA));
        self::assertFalse($souhrn->isVypravecVLinii(TypAktivity::EPIC));
        self::assertFalse($souhrn->isVypravecVLinii(TypAktivity::WARGAMING));
        self::assertFalse($souhrn->isVypravecVLinii(TypAktivity::DESKOHERNA));

        $noveLinie = array_map(
            static fn (Tip $tip) => $tip->getLinie()->id(),
            array_values(array_filter($odznaky->getTipy(50), static fn (Tip $tip) => $tip->getTyp() === TypTipu::NOVA_LINIE)),
        );
        self::assertEqualsCanonicalizing(
            [TypAktivity::EPIC, TypAktivity::WARGAMING, TypAktivity::DESKOHERNA],
            $noveLinie,
        );
        // odznak linie zůstává nezískaný, vedení se do něj nepočítá
        self::assertSame(0, $odznaky->getOdznak('linie-' . TypAktivity::RPG)->getHodnota());

        // po GameConu: publikovaná letošní aktivita neproběhla a ta bez času se nepočítá, v počtech nepřibude nic
        $poGameconu = $this->odznaky($vypravec)->getSouhrn();
        self::assertSame(2, $poGameconu->getPocetVedenychAktivit());
        self::assertSame([2023, 2024], $poGameconu->getRocnikyVypraveni());
        self::assertTrue($poGameconu->isVypravecVLinii(TypAktivity::LARP));
    }

    public function testLinieSeStejnymPoctemAktivitSeRadiPodlePoradiVMenuAPakCeskyPodleNazvu(): void
    {
        foreach ([
            [TypAktivity::LARP, 1, 'žonglování'],
            [TypAktivity::RPG, 5, 'RPG'],
            [TypAktivity::DESKOHERNA, 5, 'deskoherna'],
            [TypAktivity::PREDNASKA, 5, 'čtení'],
            [TypAktivity::WARGAMING, 5, 'Čaje'],
            [TypAktivity::EPIC, 9, 'epické deskovky'],
        ] as [$idTypu, $poradi, $nazev]) {
            dbQuery(<<<'SQL'
UPDATE akce_typy SET poradi = $0, typ_1pmn = $1 WHERE id_typu = $2
SQL, [
                0 => $poradi,
                1 => $nazev,
                2 => $idTypu,
            ]);
        }
        $hrac = $this->vlozUzivatele();
        $this->vlozPritomnost($hrac, 2024);
        foreach ([TypAktivity::RPG, TypAktivity::DESKOHERNA, TypAktivity::WARGAMING, TypAktivity::PREDNASKA, TypAktivity::LARP] as $linie) {
            $this->vlozUcast($hrac, $linie, 2024);
        }
        $this->vlozUcast($hrac, TypAktivity::EPIC, 2024);
        $this->vlozUcast($hrac, TypAktivity::EPIC, 2024);

        $linie = $this->odznaky($hrac)->getSouhrn()->getLinie();

        // nejdřív počet, potom pořadí v menu, při stejném pořadí název česky: „č“ je za „c“ a před „d“,
        // malé „d“ před velkým „R“ (bajtově by bylo RPG, deskoherna, Čaje, čtení)
        self::assertSame(
            ['epické deskovky', 'žonglování', 'Čaje', 'čtení', 'deskoherna', 'RPG'],
            array_map(static fn (UcastVLinii $ucastVLinii) => $ucastVLinii->getNazev(), $linie),
        );
        self::assertSame(
            [TypAktivity::EPIC, TypAktivity::LARP, TypAktivity::WARGAMING, TypAktivity::PREDNASKA, TypAktivity::DESKOHERNA, TypAktivity::RPG],
            array_map(static fn (UcastVLinii $ucastVLinii) => $ucastVLinii->getIdLinie(), $linie),
        );
    }

    public function testUzivatelBezHistorieMaVsechnoNaNuleADostaneTipyNaLinie(): void
    {
        $novy = $this->vlozUzivatele();

        $odznaky = $this->odznaky($novy);
        $souhrn = $odznaky->getSouhrn();

        self::assertTrue($souhrn->isPrazdny());
        self::assertSame([], $souhrn->getRocniky());
        self::assertNull($souhrn->getPrvniRocnik());
        self::assertNull($souhrn->getPosledniRocnik());
        self::assertSame(0, $souhrn->getNejdelsiSerieRocniku());
        self::assertSame(0, $souhrn->getPocetAktivit());
        self::assertSame(0, $souhrn->getPocetHodin());
        self::assertSame(0, $souhrn->getNejvicAktivitZaRocnik());
        self::assertSame(0, $souhrn->getNejvicLiniiZaRocnik());
        self::assertSame([], $souhrn->getLinie());
        self::assertSame([], $souhrn->getRocnikyVypraveni());

        self::assertNotEmpty($odznaky->getOdznaky());
        self::assertSame([], $odznaky->getZiskaneOdznaky());
        foreach ($odznaky->getOdznaky() as $odznak) {
            self::assertSame(0, $odznak->getHodnota(), $odznak->getKod());
            self::assertNull($odznak->getStupen());
            self::assertSame(0.0, $odznak->getPostup());
        }
        $kody = array_map(static fn (Odznak $odznak) => $odznak->getKod(), $odznaky->getOdznaky());
        self::assertSame(count($kody), count(array_unique($kody)));
        self::assertSame(
            ['ucast', 'hrani', 'objevovani', 'linie', 'vypraveni'],
            array_keys($odznaky->getOdznakyPodleKategorii()),
        );
        self::assertCount(count(self::LINIE_V_MENU), $odznaky->getOdznakyPodleKategorii()['linie']);

        $tipy = $odznaky->getTipy();
        self::assertCount(5, $tipy);
        foreach ($tipy as $tip) {
            self::assertSame(TypTipu::NOVA_LINIE, $tip->getTyp());
            self::assertContains($tip->getLinie()->id(), self::LINIE_V_MENU);
        }
    }

    private function odznaky(int $idUzivatele): OdznakyUzivatele
    {
        return new OdznakyUzivatele($idUzivatele, self::LETOS, new \DateTimeImmutable(self::TED_PO_GAMECONU));
    }

    /**
     * Ročníky, které stránka ukáže, musí dát dohromady celkový počet aktivit
     */
    private static function assertSoucetZaRocnikySedi(SouhrnUcasti $souhrn): void
    {
        $poRocnicich = $souhrn->getPocetAktivitPodleRocniku();
        $soucet = 0;
        foreach ($souhrn->getRocniky() as $rocnik) {
            $soucet += $poRocnicich[$rocnik] ?? 0;
        }
        self::assertSame($souhrn->getPocetAktivit(), $soucet);
    }

    private function vlozOrganizatora(
        int $idUzivatele,
        int $idAktivity,
    ): void {
        dbQuery(<<<'SQL'
INSERT INTO akce_organizatori(id_akce, id_uzivatele) VALUES ($0, $1)
SQL, [
            0 => $idAktivity,
            1 => $idUzivatele,
        ]);
    }

    private function nastavCas(
        int $idAktivity,
        string $zacatek,
        string $konec,
    ): void {
        dbQuery(<<<'SQL'
UPDATE akce_seznam SET zacatek = $0, konec = $1 WHERE id_akce = $2
SQL, [
            0 => $zacatek,
            1 => $konec,
            2 => $idAktivity,
        ]);
    }

    private function vlozUzivatele(): int
    {
        $login = uniqid('odznaky', false);
        dbQuery(<<<'SQL'
INSERT INTO uzivatele_hodnoty SET login_uzivatele = $0, email1_uzivatele = $1, jmeno_uzivatele = 'Odznak', prijmeni_uzivatele = 'Sběratelský'
SQL, [
            0 => $login,
            1 => "{$login}@example.org",
        ]);

        return (int) dbInsertId();
    }

    private function vlozPritomnost(
        int $idUzivatele,
        int ...$roky,
    ): void {
        foreach ($roky as $rok) {
            dbQuery(<<<'SQL'
INSERT INTO uzivatele_role(id_uzivatele, id_role, posadil) VALUES ($0, $1, $0)
SQL, [
                0 => $idUzivatele,
                1 => Role::pritomenNaRocniku($rok),
            ]);
        }
    }

    private function vlozTurnaj(int $rok): int
    {
        dbQuery(<<<'SQL'
INSERT INTO turnaje(nazev, rok) VALUES ('Zkušební turnaj', $0)
SQL, [
            0 => $rok,
        ]);

        return (int) dbInsertId();
    }

    private function vlozAktivitu(
        int $typ,
        int $rok,
        int $hodin = 4,
        bool $teamova = false,
        ?int $idTurnaje = null,
        int $stav = StavAktivity::UZAVRENA,
        int $den = 17,
    ): int {
        dbQuery(<<<'SQL'
INSERT INTO akce_seznam(
    nazev_akce, rok, stav, cena, typ, zacatek, konec,
    kapacita, kapacita_f, kapacita_m, teamova, id_turnaje, popis, popis_kratky, vybaveni, bez_slevy, nedava_bonus
)
VALUES ('Zkušební aktivita', $0, $6, 0, $1, $2, $3, 10, 0, 0, $4, $5, '', '', '', 0, 0)
SQL, [
            0 => $rok,
            1 => $typ,
            2 => sprintf('%d-07-%02d 10:00:00', $rok, $den),
            3 => sprintf('%d-07-%02d %02d:00:00', $rok, $den, 10 + $hodin),
            4 => (int) $teamova,
            5 => $idTurnaje,
            6 => $stav,
        ]);

        return (int) dbInsertId();
    }

    private function vlozUcast(
        int $idUzivatele,
        int $typ,
        int $rok,
        int $stav = StavPrihlaseni::PRIHLASEN_A_DORAZIL,
        int $hodin = 4,
        bool $teamova = false,
        ?int $idTurnaje = null,
        int $den = 17,
        int $stavAktivity = StavAktivity::UZAVRENA,
    ): int {
        $idAktivity = $this->vlozAktivitu($typ, $rok, $hodin, $teamova, $idTurnaje, $stavAktivity, $den);
        dbQuery(<<<'SQL'
INSERT INTO akce_prihlaseni(id_akce, id_uzivatele, id_stavu_prihlaseni) VALUES ($0, $1, $2)
SQL, [
            0 => $idAktivity,
            1 => $idUzivatele,
            2 => $stav,
        ]);

        return $idAktivity;
    }

    private function vlozVedenou(
        int $idUzivatele,
        int $typ,
        int $rok,
        int $stav = StavAktivity::UZAVRENA,
    ): void {
        dbQuery(<<<'SQL'
INSERT INTO akce_organizatori(id_akce, id_uzivatele) VALUES ($0, $1)
SQL, [
            0 => $this->vlozAktivitu($typ, $rok, stav: $stav),
            1 => $idUzivatele,
        ]);
    }
}
