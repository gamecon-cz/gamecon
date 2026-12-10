<?php

declare(strict_types=1);

namespace Gamecon\Tests\web;

use Gamecon\Aktivita\StavAktivity;
use Gamecon\Aktivita\StavPrihlaseni;
use Gamecon\Aktivita\TypAktivity;
use Gamecon\Role\Role;

/**
 * Stránka /odznaky přes skutečný Apache: jen pro přihlášené, odznaky a tipy z historie, prázdný stav bez historie.
 */
class OdznakyNaWebuTest extends AbstractTestWeb
{
    use ZadostiDoAdmina;

    private const int ID_PAMETNIKA = 9881;
    private const string LOGIN_PAMETNIKA = 'test-odznaky-pametnik';
    private const int ID_NOVACKA = 9882;
    private const string LOGIN_NOVACKA = 'test-odznaky-novacek';
    private const int ID_HRACE_DRD = 9883;
    private const string LOGIN_HRACE_DRD = 'test-odznaky-drd';
    private const int ID_ZAPSANEHO = 9884;
    private const string LOGIN_ZAPSANEHO = 'test-odznaky-zapsany';
    private const int ID_VYPRAVECE = 9885;
    private const string LOGIN_VYPRAVECE = 'test-odznaky-vypravec';
    private const int PRVNI_ID_AKTIVITY = 9881;
    private const int POCET_AKTIVIT = 5;
    private const int PRVNI_ID_AKTIVITY_DRD = 9891;
    private const int POCET_AKTIVIT_DRD = 5;
    private const int PRVNI_ID_VEDENE_AKTIVITY = 9896;
    private const int POCET_VEDENYCH_AKTIVIT = 3;
    private const int ID_PRED_LETOSNIMI_AKTIVITAMI = 9900;
    // ročník před rokem 2012: odznak Stará škola, jediný bez stupňů
    private const int DAVNY_ROCNIK = 2011;

    /**
     * @var list<string>
     */
    private array $kUklidu = [];

    /**
     * @return array<int, string|array{0: string, 1: array<int, mixed>}>
     */
    protected static function getSetUpBeforeClassInitQueries(): array
    {
        $loni = ROCNIK - 1;
        $predloni = ROCNIK - 2;
        $queries = [
            [
                <<<'SQL'
INSERT INTO uzivatele_hodnoty(id_uzivatele, login_uzivatele, jmeno_uzivatele, prijmeni_uzivatele, email1_uzivatele)
VALUES ($0, $1, 'Test', 'Pamětník', 'test-odznaky-pametnik@example.invalid'),
       ($2, $3, 'Test', 'Nováček', 'test-odznaky-novacek@example.invalid'),
       ($4, $5, 'Test', 'Drakobijec', 'test-odznaky-drd@example.invalid'),
       ($6, $7, 'Test', 'Zapsaný', 'test-odznaky-zapsany@example.invalid'),
       ($8, $9, 'Test', 'Vypravěč', 'test-odznaky-vypravec@example.invalid')
SQL,
                [
                    self::ID_PAMETNIKA,
                    self::LOGIN_PAMETNIKA,
                    self::ID_NOVACKA,
                    self::LOGIN_NOVACKA,
                    self::ID_HRACE_DRD,
                    self::LOGIN_HRACE_DRD,
                    self::ID_ZAPSANEHO,
                    self::LOGIN_ZAPSANEHO,
                    self::ID_VYPRAVECE,
                    self::LOGIN_VYPRAVECE,
                ],
            ],
            [
                // RPG a larpy běží: z RPG má pamětník odznak, larpy dostane jako tip
                <<<'SQL'
UPDATE akce_typy SET zobrazit_v_menu = 1, aktivni = 1 WHERE id_typu IN ($0)
SQL,
                [[TypAktivity::RPG, TypAktivity::LARP]],
            ],
            [
                // DrD už neběží (není v menu): odznak za něj je legacy
                <<<'SQL'
UPDATE akce_typy SET zobrazit_v_menu = 0, aktivni = 1 WHERE id_typu = $0
SQL,
                [TypAktivity::DRD],
            ],
        ];
        foreach ([self::DAVNY_ROCNIK, $predloni, $loni] as $rok) {
            $queries[] = [
                <<<'SQL'
INSERT IGNORE INTO role_seznam(id_role, kod_role, nazev_role, popis_role, rocnik_role, typ_role, vyznam_role)
VALUES ($0, $1, $2, '', $3, $4, $5)
SQL,
                [
                    Role::pritomenNaRocniku($rok),
                    "TEST_GC{$rok}_PRITOMEN",
                    "Test přítomen {$rok}",
                    $rok,
                    Role::TYP_UCAST,
                    Role::VYZNAM_PRITOMEN,
                ],
            ];
            if ($rok === self::DAVNY_ROCNIK) {
                continue;
            }
            $queries[] = [
                <<<'SQL'
INSERT INTO uzivatele_role(id_uzivatele, id_role, posadil) VALUES ($0, $1, $0)
SQL,
                [self::ID_PAMETNIKA, Role::pritomenNaRocniku($rok)],
            ];
        }
        // až po rolích: testovací databáze má role přítomnosti jen pro poslední ročníky
        foreach ([self::DAVNY_ROCNIK, $loni] as $rok) {
            $queries[] = [
                <<<'SQL'
INSERT INTO uzivatele_role(id_uzivatele, id_role, posadil) VALUES ($0, $1, $0)
SQL,
                [self::ID_HRACE_DRD, Role::pritomenNaRocniku($rok)],
            ];
        }
        for ($poradi = 0; $poradi < self::POCET_AKTIVIT; ++$poradi) {
            $idAktivity = self::PRVNI_ID_AKTIVITY + $poradi;
            $queries[] = [
                <<<'SQL'
INSERT INTO akce_seznam(id_akce, nazev_akce, url_akce, typ, rok, stav, popis, cena, kapacita, kapacita_f, kapacita_m,
                        teamova, zacatek, konec)
VALUES ($0, $1, $2, $3, $4, 1, 'Popis', 0, 10, 0, 0, 0, $5, $6)
SQL,
                [
                    $idAktivity,
                    "Odznaková hra {$poradi}",
                    "test-odznaky-hra-{$poradi}",
                    TypAktivity::RPG,
                    $loni,
                    "{$loni}-07-17 10:00:00",
                    "{$loni}-07-17 14:00:00",
                ],
            ];
            $queries[] = [
                <<<'SQL'
INSERT INTO akce_prihlaseni(id_akce, id_uzivatele, id_stavu_prihlaseni) VALUES ($0, $1, $2)
SQL,
                [$idAktivity, self::ID_PAMETNIKA, StavPrihlaseni::PRIHLASEN_A_DORAZIL],
            ];
        }
        // stříbro v DrD (práh 4), na zlato (10) už nedosáhne
        for ($poradi = 0; $poradi < self::POCET_AKTIVIT_DRD; ++$poradi) {
            $idAktivity = self::PRVNI_ID_AKTIVITY_DRD + $poradi;
            $queries[] = [
                <<<'SQL'
INSERT INTO akce_seznam(id_akce, nazev_akce, url_akce, typ, rok, stav, popis, cena, kapacita, kapacita_f, kapacita_m,
                        teamova, zacatek, konec)
VALUES ($0, $1, $2, $3, $4, 1, 'Popis', 0, 10, 0, 0, 0, $5, $6)
SQL,
                [
                    $idAktivity,
                    "Odznakové DrD {$poradi}",
                    "test-odznaky-drd-{$poradi}",
                    TypAktivity::DRD,
                    $loni,
                    "{$loni}-07-18 10:00:00",
                    "{$loni}-07-18 14:00:00",
                ],
            ];
            $queries[] = [
                <<<'SQL'
INSERT INTO akce_prihlaseni(id_akce, id_uzivatele, id_stavu_prihlaseni) VALUES ($0, $1, $2)
SQL,
                [$idAktivity, self::ID_HRACE_DRD, StavPrihlaseni::PRIHLASEN_A_DORAZIL],
            ];
        }
        // vypravěč loni jen vedl (uzavřené aktivity s časem), na ročníku nebyl a nic nehrál
        for ($poradi = 0; $poradi < self::POCET_VEDENYCH_AKTIVIT; ++$poradi) {
            $idAktivity = self::PRVNI_ID_VEDENE_AKTIVITY + $poradi;
            $queries[] = [
                <<<'SQL'
INSERT INTO akce_seznam(id_akce, nazev_akce, url_akce, typ, rok, stav, popis, cena, kapacita, kapacita_f, kapacita_m,
                        teamova, zacatek, konec)
VALUES ($0, $1, $2, $3, $4, $5, 'Popis', 0, 10, 0, 0, 0, $6, $7)
SQL,
                [
                    $idAktivity,
                    "Odznaková vedená hra {$poradi}",
                    "test-odznaky-vedena-{$poradi}",
                    TypAktivity::RPG,
                    $loni,
                    StavAktivity::UZAVRENA,
                    "{$loni}-07-19 10:00:00",
                    "{$loni}-07-19 14:00:00",
                ],
            ];
            $queries[] = [
                <<<'SQL'
INSERT INTO akce_organizatori(id_akce, id_uzivatele) VALUES ($0, $1)
SQL,
                [$idAktivity, self::ID_VYPRAVECE],
            ];
        }
        // zapsaný je letos přihlášený v každé běžící linii, ale na ročníku (zatím) není: nic se mu nepočítá
        // a žádnou linii nemá jako tip, protože už se do všech zapsal
        $letos = ROCNIK;
        $queries[] = [
            <<<'SQL'
INSERT INTO akce_seznam(id_akce, nazev_akce, url_akce, typ, rok, stav, popis, cena, kapacita, kapacita_f, kapacita_m,
                        teamova, zacatek, konec)
SELECT $0 + akce_typy.id_typu, CONCAT('Odznaková letošní ', akce_typy.id_typu),
       CONCAT('test-odznaky-letos-', akce_typy.id_typu), akce_typy.id_typu, $1, 1, 'Popis', 0, 10, 0, 0, 0, $2, $3
FROM akce_typy
WHERE akce_typy.zobrazit_v_menu = 1 AND akce_typy.aktivni = 1
SQL,
            [
                self::ID_PRED_LETOSNIMI_AKTIVITAMI,
                $letos,
                "{$letos}-07-16 10:00:00",
                "{$letos}-07-16 14:00:00",
            ],
        ];
        $queries[] = [
            <<<'SQL'
INSERT INTO akce_prihlaseni(id_akce, id_uzivatele, id_stavu_prihlaseni)
SELECT akce_seznam.id_akce, $0, $1 FROM akce_seznam WHERE akce_seznam.url_akce LIKE 'test-odznaky-letos-%'
SQL,
            [self::ID_ZAPSANEHO, StavPrihlaseni::PRIHLASEN],
        ];

        return array_merge(parent::getSetUpBeforeClassInitQueries(), $queries);
    }

    /**
     * @test
     */
    public function neprihlasenehoPosleSePrihlasit(): void
    {
        $odpoved = $this->stahniVerejnouStranku('web/odznaky');

        self::assertSame(401, $odpoved['status']);
        self::assertStringContainsString('<a href="prihlaseni">přihlásit</a>', $odpoved['telo']);
        self::assertStringNotContainsString('class="odznak ', $odpoved['telo']);
    }

    /**
     * @test
     */
    public function ucastnikSHistoriiVidiSouhrnZiskanyOdznakATip(): void
    {
        $relace = $this->prihlas(self::LOGIN_PAMETNIKA);

        $telo = $this->stahniVerejnou($relace, $this->cestaWebu() . '/odznaky');

        self::assertStringContainsString('<a href="odznaky">Odznaky</a>', $telo, 'Odkaz v menu přihlášeného');
        self::assertStringContainsString('<li><b>2</b> ročníky</li>', $telo);
        self::assertStringContainsString('<li><b>5</b> aktivit</li>', $telo);
        self::assertStringContainsString('<li><b>1</b> linie</li>', $telo);
        self::assertStringNotContainsString('odveden', $telo, 'Nic nevedl');
        self::assertStringNotContainsString('Tvoje sbírka teprve začne', $telo);

        // přehledy pod čísly říkají totéž co čísla
        $loni = ROCNIK - 1;
        $predloni = ROCNIK - 2;
        self::assertStringContainsString("Poprvé v roce {$predloni}.", $telo);
        self::assertSame(
            [
                (string) $predloni => 0,
                (string) $loni     => 5,
            ],
            $this->aktivityPodleStitkuRocniku($telo),
            'Štítky ročníků: předloni bez aktivit, loni všech pět',
        );
        self::assertSame(
            $this->cisloSouhrnu($telo, 'aktivit'),
            array_sum($this->aktivityPodleStitkuRocniku($telo)),
            'Aktivity ve štítcích ročníků dávají dohromady číslo v souhrnu',
        );
        self::assertSame(
            [
                'RPG' => [
                    'aktivit' => 5,
                    'sirka'   => 100,
                    'bezi'    => true,
                ],
            ],
            $this->pruhyLinii($telo),
            'Jediná linie s pěti aktivitami má plný pruh',
        );

        $plnyProgram = $this->odznak($telo, 'aktivity');
        self::assertStringContainsString('odznak-bronzovy', $plnyProgram);
        self::assertStringContainsString('Plný program', $plnyProgram);
        self::assertStringContainsString('Bronzový stupeň', $plnyProgram, 'Stupeň je i slovy, ne jen barvou');
        self::assertStringContainsString('Máš 5 aktivit.', $plnyProgram);
        self::assertStringContainsString('5 z 25', $plnyProgram);
        self::assertStringContainsString('Ještě 20 aktivit do stříbrného stupně.', $plnyProgram);

        $hodiny = $this->odznak($telo, 'hodiny');
        self::assertStringContainsString('odznak-neziskany', $hodiny);
        self::assertStringContainsString('Zatím nezískaný', $hodiny);
        self::assertStringContainsString('Ještě 4 hodiny do bronzového stupně.', $hodiny);

        // sdílet jde jen získaný odznak; text i adresu (titulka, /odznaky je jen pro přihlášené) skládá server
        self::assertSame(
            [
                'aria-label'   => 'Sdílet odznak Plný program',
                'data-nazev'   => 'Plný program',
                'data-stupen'  => 'Bronzový stupeň',
                'data-hodnota' => 'za 5 aktivit',
                'data-text'    => 'Mám na GameConu bronzový odznak Plný program za 5 aktivit. A ty?',
                'data-url'     => URL_WEBU,
            ],
            $this->atributyTlacitkaSdileni($plnyProgram, ['aria-label', 'data-nazev', 'data-stupen', 'data-hodnota', 'data-text', 'data-url']),
        );
        self::assertStringNotContainsString('odznaky_sdilet', $hodiny, 'Nezískaný odznak se nesdílí');
        self::assertSame(1, preg_match('~<div class="odznaky_sdileni odznaky_sdileni-souhrn">.*?</div>~s', $telo, $sdileniSouhrnu));
        self::assertSame(
            [
                'data-text'  => 'Můj GameCon v číslech: 2 ročníky, 5 aktivit, 20 hodin ve hře a 1 linie. A ty?',
                'data-cisla' => '[[2,"ročníky"],[5,"aktivit"],[20,"hodin ve hře"],[1,"linie"]]',
                'data-url'   => URL_WEBU,
            ],
            $this->atributyTlacitkaSdileni($sdileniSouhrnu[0], ['data-text', 'data-cisla', 'data-url']),
        );
        self::assertStringContainsString('>Sdílet můj GameCon v číslech</button>', $sdileniSouhrnu[0]);
        self::assertStringContainsString('/soubory/blackarrow/odznaky/odznaky.js?version=', $telo, 'Skript sdílení');

        self::assertStringContainsString('Co zkusit příště', $telo);
        self::assertStringContainsString('Ještě 4 hodiny do bronzového odznaku Hodiny ve hře.', $telo);
        self::assertStringContainsString('Nová linie k vyzkoušení: ', $telo);
        self::assertStringContainsString('<a href="program"', $telo);
    }

    /**
     * @test
     */
    public function ucastnikBezHistorieVidiPrazdnyStav(): void
    {
        $relace = $this->prihlas(self::LOGIN_NOVACKA);

        $telo = $this->stahniVerejnou($relace, $this->cestaWebu() . '/odznaky');

        self::assertStringContainsString('Tvoje sbírka teprve začne', $telo);
        self::assertStringNotContainsString('Tvůj GameCon v číslech', $telo);
        self::assertStringContainsString('Zatím žádný nemáš', $telo);
        self::assertStringContainsString('<details class="odznaky_vse">', $telo, 'Nezískané odznaky jsou sbalené');
        self::assertStringNotContainsString('odznak-bronzovy', $telo);
        self::assertStringNotContainsString('odznaky_sdilet', $telo, 'Bez historie není co sdílet, souhrn ani odznak');
        self::assertStringContainsString('Nová linie k vyzkoušení: ', $telo);
    }

    /**
     * @test
     */
    public function kdoJenVedlSdiliJenNenulovaCisla(): void
    {
        $relace = $this->prihlas(self::LOGIN_VYPRAVECE);

        $telo = $this->stahniVerejnou($relace, $this->cestaWebu() . '/odznaky');

        self::assertStringNotContainsString('Tvoje sbírka teprve začne', $telo, 'Vedené aktivity jsou historie');
        self::assertSame(0, $this->cisloSouhrnu($telo, 'ročníků'), 'Na stránce nuly zůstávají');
        self::assertSame(0, $this->cisloSouhrnu($telo, 'aktivit'));
        self::assertSame(3, $this->cisloSouhrnu($telo, 'odvedené aktivity'));
        self::assertSame(1, preg_match('~<div class="odznaky_sdileni odznaky_sdileni-souhrn">.*?</div>~s', $telo, $sdileniSouhrnu));
        self::assertSame(
            [
                'data-text'  => 'Můj GameCon v číslech: 3 odvedené aktivity. A ty?',
                'data-cisla' => '[[3,"odvedené aktivity"]]',
            ],
            $this->atributyTlacitkaSdileni($sdileniSouhrnu[0], ['data-text', 'data-cisla']),
            'Do sdílení nejdou nuly, jen to, co člověk má',
        );
    }

    /**
     * @test
     */
    public function ucastnikZapsanyDoVsechLiniiNemaTipy(): void
    {
        $relace = $this->prihlas(self::LOGIN_ZAPSANEHO);

        $telo = $this->stahniVerejnou($relace, $this->cestaWebu() . '/odznaky');

        self::assertStringContainsString('Tvoje sbírka teprve začne', $telo, 'Přihlášky bez přítomnosti se nepočítají');
        self::assertStringContainsString('Konkrétní tip teď pro tebe nemáme.', $telo);
        self::assertStringNotContainsString('odznaky_seznamTipu', $telo, 'Žádný prázdný seznam tipů');
        self::assertStringNotContainsString('Nová linie k vyzkoušení: ', $telo);
        self::assertStringContainsString('<a href="program" class="odznaky_tlacitko">', $telo);
    }

    /**
     * @test
     */
    public function odznakBezStupnuToMaNapsane(): void
    {
        $relace = $this->prihlas(self::LOGIN_HRACE_DRD);

        $telo = $this->stahniVerejnou($relace, $this->cestaWebu() . '/odznaky');

        self::assertStringContainsString('pokud u něj není napsáno jinak', $telo, 'Úvod sbírky na výjimku odkazuje');
        $staraSkola = $this->odznak($telo, 'stara-skola');
        self::assertStringContainsString('<p class="odznak_stav">Získaný, bez stupňů', $staraSkola);
        self::assertSame(1, substr_count($staraSkola, '<circle '), 'Jediná tečka');
        self::assertStringNotContainsString('odznak_prahy', $staraSkola, 'Prahy stupňů nemá');
        self::assertSame(
            [
                'aria-label'   => 'Sdílet odznak Stará škola',
                'data-stupen'  => 'Získaný odznak · vzpomínka',
                'data-hodnota' => 'za 1 ročník',
                'data-text'    => 'Mám z GameConu na památku odznak Stará škola za 1 ročník. Pamatuješ?',
            ],
            $this->atributyTlacitkaSdileni($staraSkola, ['aria-label', 'data-stupen', 'data-hodnota', 'data-text']),
            'Odznak bez stupňů není ve sdílení „zlatý“',
        );
    }

    /**
     * @test
     */
    public function legacyOdznakUkazujeJenDosazeneStupne(): void
    {
        $relace = $this->prihlas(self::LOGIN_HRACE_DRD);

        $telo = $this->stahniVerejnou($relace, $this->cestaWebu() . '/odznaky');

        $draciDoupe = $this->odznak($telo, 'linie-' . TypAktivity::DRD);
        self::assertStringContainsString('odznak-stribrny', $draciDoupe);
        self::assertStringContainsString('odznak-legacy', $draciDoupe);
        self::assertStringContainsString('Stříbrný stupeň', $draciDoupe);
        self::assertStringContainsString('Dnes už ho získat nejde', $draciDoupe);
        self::assertStringContainsString('Máš 5 aktivit.', $draciDoupe);
        self::assertStringContainsString('bronz od 1', $draciDoupe);
        self::assertStringContainsString('stříbro od 4', $draciDoupe);
        self::assertStringNotContainsString('zlato', $draciDoupe, 'Stupeň, na který už nejde dosáhnout');
        self::assertSame(2, substr_count($draciDoupe, 'class="odznak_tecka-ziskana"'), 'Tečky jen za dosažené stupně');
        self::assertStringNotContainsString('class="odznak_tecka"', $draciDoupe, 'Žádná prázdná tečka');
        self::assertStringNotContainsString('odznak_postup', $draciDoupe, 'Žádný ukazatel postupu');
        self::assertStringNotContainsString('Ještě ', $draciDoupe);
        self::assertStringNotContainsString('nejvyšší', $draciDoupe);
        self::assertStringNotContainsString('bez stupňů', $draciDoupe);

        // linie, která už neběží, je v přehledu bez odkazu
        self::assertSame(5, $this->cisloSouhrnu($telo, 'aktivit'));
        self::assertSame(
            [
                'Mistrovství v DrD' => [
                    'aktivit' => 5,
                    'sirka'   => 100,
                    'bezi'    => false,
                ],
            ],
            $this->pruhyLinii($telo),
        );
        self::assertSame(
            [
                (string) self::DAVNY_ROCNIK => 0,
                (string) (ROCNIK - 1)       => 5,
            ],
            $this->aktivityPodleStitkuRocniku($telo),
        );

        // běžící linie má dál všechny stupně
        $rpg = $this->odznak($telo, 'linie-' . TypAktivity::RPG);
        self::assertStringContainsString('zlato od 15', $rpg);
        self::assertSame(3, substr_count($rpg, 'class="odznak_tecka"'));
    }

    private function odznak(string $telo, string $kod): string
    {
        self::assertSame(
            1,
            preg_match('~<li class="odznak [^"]*" id="odznak-' . preg_quote($kod, '~') . '">(?:(?!</li>).)*</li>~s', $telo, $odznak),
            "Odznak '{$kod}' na stránce není",
        );

        return $odznak[0];
    }

    /**
     * Tlačítko sdílení je bez JavaScriptu skryté (obrázek se kreslí v prohlížeči).
     *
     * @param list<string> $nazvy
     *
     * @return array<string, string> název atributu => hodnota po odescapování
     */
    private function atributyTlacitkaSdileni(string $html, array $nazvy): array
    {
        self::assertSame(
            1,
            preg_match('~<button type="button" class="odznaky_sdilet" hidden [^>]*>~', $html, $tlacitko),
            'Skryté tlačítko sdílení chybí',
        );
        $atributy = [];
        foreach ($nazvy as $nazev) {
            self::assertSame(
                1,
                preg_match('~ ' . preg_quote($nazev, '~') . '="([^"]*)"~', $tlacitko[0], $hodnota),
                "Tlačítko sdílení nemá atribut '{$nazev}'",
            );
            $atributy[$nazev] = html_entity_decode($hodnota[1], ENT_QUOTES | ENT_HTML5);
        }

        return $atributy;
    }

    private function cisloSouhrnu(string $telo, string $popisek): int
    {
        self::assertSame(
            1,
            preg_match('~<li><b>(\d+)</b> ' . preg_quote($popisek, '~') . '</li>~', $telo, $cislo),
            "Číslo '{$popisek}' v souhrnu není",
        );

        return (int) $cislo[1];
    }

    /**
     * @return array<string, int> ročník => počet aktivit na jeho štítku (0 = štítek bez počtu)
     */
    private function aktivityPodleStitkuRocniku(string $telo): array
    {
        self::assertSame(1, preg_match('~<ul class="odznaky_rocniky">(.*?)</ul>~s', $telo, $seznam), 'Štítky ročníků chybí');
        preg_match_all('~<li><b>(\d{4})</b>(?: <span>(\d+) [^<]+</span>)?</li>~', $seznam[1], $stitky, PREG_SET_ORDER);
        $aktivity = [];
        foreach ($stitky as $stitek) {
            $aktivity[$stitek[1]] = (int) ($stitek[2] ?? 0);
        }

        return $aktivity;
    }

    /**
     * @return array<string, array{aktivit: int, sirka: int, bezi: bool}> název linie => počet u pruhu, šířka pruhu
     *                                                                    v procentech a jestli linie vede na svou stránku
     */
    private function pruhyLinii(string $telo): array
    {
        self::assertSame(1, preg_match('~<ul class="odznaky_linie">(.*?)</ul>~s', $telo, $seznam), 'Přehled linií chybí');
        preg_match_all(
            '~<span class="odznaky_linie_nazev">\s*(?:<a href="[^"]+">([^<]+)</a>|([^<]+?) <em>\(už neběží\)</em>)\s*</span>\s*'
            . '<span class="odznaky_linie_pocet">(\d+) [^<]+</span>\s*'
            . '<span class="odznaky_linie_pruh" aria-hidden="true"><span style="width: (\d+)%"></span></span>~',
            $seznam[1],
            $radky,
            PREG_SET_ORDER,
        );
        $pruhy = [];
        foreach ($radky as $radek) {
            $bezi = $radek[1] !== '';
            $pruhy[$bezi ? $radek[1] : $radek[2]] = [
                'aktivit' => (int) $radek[3],
                'sirka'   => (int) $radek[4],
                'bezi'    => $bezi,
            ];
        }

        return $pruhy;
    }

    private function cestaWebu(): string
    {
        return (string) parse_url(URL_WEBU, PHP_URL_PATH);
    }
}
