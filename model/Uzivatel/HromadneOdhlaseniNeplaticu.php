<?php

declare(strict_types=1);

namespace Gamecon\Uzivatel;

use Gamecon\Aktivita\Aktivita;
use Gamecon\Aktivita\HromadneAkceAktivit;
use Gamecon\Cas\DateTimeCz;
use Gamecon\Cas\DateTimeGamecon;
use Gamecon\Cas\DateTimeImmutableStrict;
use Gamecon\Kanaly\EmailovaSablona\EmailoveSablony;
use Gamecon\Logger\LogHomadnychAkciTrait;
use Gamecon\Logger\Zaznamnik;
use Gamecon\Role\Role;
use Gamecon\SystemoveNastaveni\SystemoveNastaveni;
use Gamecon\Uzivatel\Exceptions\HromadneOdhlasovaniJePrilisBrzyPoVlne;
use Gamecon\Uzivatel\Exceptions\NaHromadneOdhlasovaniJeBrzy;
use Gamecon\Uzivatel\Exceptions\NaHromadneOdhlasovaniJePozde;
use Gamecon\Uzivatel\Exceptions\VlnaAktivitUzBylaOtevrena;
use Chyba;
use Gamecon\Kanaly\EmailovaSablona\KodEmailoveSablonyEnum;

class HromadneOdhlaseniNeplaticu
{
    private const SKUPINA = 'uzivatele';

    /**
     * Jak dlouho po naplánovaném čase vlny smí ještě proběhnout odhlášení naplánované před ní, když aktivace vlny
     * v logu není. Cron běží každou hodinu a v jobu `aktivity_hromadne` pouští aktivaci vlny až po odhlášení,
     * takže odhlášení a aktivace, které se zpozdí spolu (až o hodinu), poběží ve správném pořadí a odhlášení
     * nic nepokazí. Déle už věříme spíš tomu, že vlnu otevřel někdo jinak než cronem, nebo že záznam o aktivaci chybí.
     */
    public const NEJPOZDEJI_PO_NAPLANOVANE_VLNE_MINUT = 60;
    private const NEJPOZDEJI_PO_NAPLANOVANE_VLNE = '+' . self::NEJPOZDEJI_PO_NAPLANOVANE_VLNE_MINUT . ' minutes';

    /**
     * Ruční hromadná aktivace (tlačítko v modulu Aktivity) se loguje bez času vlny. Aktivuje ale všechny připravené
     * aktivity ročníku, takže den před vlnou nebo po ní je to otevření té vlny (typicky když cron nepoběží).
     * Předchozí vlny jsou týdny pryč, den je bezpečné okno.
     */
    private const RUCNI_AKTIVACE_OTEVIRA_VLNU_OD = '-1 day';

    use LogHomadnychAkciTrait;

    private int $odhlasenoCelkem = 0;

    public function __construct(private readonly SystemoveNastaveni $systemoveNastaveni)
    {
    }

    /**
     * @throws NaHromadneOdhlasovaniJeBrzy
     * @throws NaHromadneOdhlasovaniJePozde
     * @throws VlnaAktivitUzBylaOtevrena
     */
    public function hromadneOdhlasit(
        string             $zdrojOdhlaseniZaklad,
        ?Zaznamnik         $zaznamnik,
        \DateTimeInterface $platnostZpetneKDatu = null,
        \DateTimeInterface $nejblizsiHromadneOdhlasovaniKdy = null,
    ): int
    {
        $nejblizsiHromadneOdhlasovaniKdy ??= $this->systemoveNastaveni->nejblizsiHromadneOdhlasovaniKdy($platnostZpetneKDatu);
        $poradiHromadnehoOdhlasovani     = DateTimeGamecon::poradiHromadnehoOdhlasovani(
            $nejblizsiHromadneOdhlasovaniKdy,
            $this->systemoveNastaveni,
        );
        $zdrojOdhlaseni                  = "$zdrojOdhlaseniZaklad-$poradiHromadnehoOdhlasovani";
        $uzivatelSystem                  = \Uzivatel::zId(\Uzivatel::SYSTEM);
        $puvodniCasovyLimit              = (int) ini_get('max_execution_time');
        try {
            foreach ($this->neplaticiAKategorie($nejblizsiHromadneOdhlasovaniKdy, $platnostZpetneKDatu)
                     as ['neplatic' => $neplatic, 'kategorie_neplatice' => $kategorieNeplatice]
            ) {
                set_time_limit(30); // jenom pro jistotu, mělo by to trvat maximálně sekundu
                /**
                 * @var \Uzivatel $neplatic
                 * @var KategorieNeplatice $kategorieNeplatice
                 */
                if ($kategorieNeplatice->melByBytOdhlasen()) {
                    if ($kategorieNeplatice->maSmyslOdhlasitMuJenNeco()) {
                        $vysledekOdhlaseniJenNeco = null;
                        $predtimCelkemOdlhaseno   = 0;
                        do {
                            $vysledekOdhlaseniJenNeco = $this->odhlasMuJenNeco($neplatic, $zdrojOdhlaseni, $uzivatelSystem, $vysledekOdhlaseniJenNeco);
                            if ($vysledekOdhlaseniJenNeco->celkemOdhlaseno() > $predtimCelkemOdlhaseno) {
                                $kategorieNeplatice->obnovUdaje(false /* platby se nezměnily */);
                            }
                            $predtimCelkemOdlhaseno = $vysledekOdhlaseniJenNeco->celkemOdhlaseno();
                        } while ($vysledekOdhlaseniJenNeco->jesteNecoNeodhlasovano() && $kategorieNeplatice->melByBytOdhlasen());
                        if (!$kategorieNeplatice->melByBytOdhlasen()) {
                            $this->emailUcastnikoviSOdhlasenymiPolozkami($neplatic, $zdrojOdhlaseni);
                            continue; // povedlo se, postupným odhlašováním položek jsme se dostali až k tomu, že nemusíme odhlásit samotného účastníka
                        }
                    }
                    try {
                        $neplatic->odhlasZGc(
                            zdrojOdhlaseni: $zdrojOdhlaseni,
                            odhlasujici: $uzivatelSystem,
                            zaznamnik: $zaznamnik,
                            odeslatMailPokudSeNeodhlasilSam: true,
                        );
                        $zaznamnik?->pridejEntitu($neplatic);
                        $this->odhlasenoCelkem++;
                    } catch (Chyba $chyba) {
                        $potiz = sprintf(
                            "Nelze ohlásit účastníka %s s ID %d: '%s'",
                            $neplatic->jmenoNick(),
                            $neplatic->id(),
                            $chyba->getMessage(),
                        );
                        $zaznamnik?->pridejZpravu("Potíže: $potiz");
                    }
                }
            }
        } finally {
            // PHP keeps the last limit set for the rest of the process, so give back what the caller had.
            set_time_limit($puvodniCasovyLimit);
        }

        $this->zalogujHromadneOdhlaseni(
            $this->odhlasenoCelkem,
            $nejblizsiHromadneOdhlasovaniKdy,
            \Uzivatel::zId(\Uzivatel::SYSTEM, true),
        );

        return $this->odhlasenoCelkem;
    }

    private function odhlasMuJenNeco(
        \Uzivatel                $uzivatel,
        string                   $zdrojOdhlaseni,
        \Uzivatel                $odhlasujici,
        VysledekOdhlaseniJenNeco $vysledekOdhlaseniJenNeco = null,
    ): VysledekOdhlaseniJenNeco
    {
        $vysledekOdhlaseniJenNeco ??= new VysledekOdhlaseniJenNeco();

        if ($vysledekOdhlaseniJenNeco->odhlasenoUbytovani() === null) {
            $vysledekOdhlaseniJenNeco->nastavOdhlasenoUbytovani(
                $uzivatel->shop($this->systemoveNastaveni)->zrusLetosniObjednaneUbytovani($zdrojOdhlaseni),
            );
            if ($vysledekOdhlaseniJenNeco->odhlasenoUbytovani() > 0) {
                return $vysledekOdhlaseniJenNeco;
            }
        }

        if ($vysledekOdhlaseniJenNeco->odhlasenoLarpu() === null) {
            $vysledekOdhlaseniJenNeco->nastavOdhlasenoLarpu(
                $uzivatel->shop($this->systemoveNastaveni)->zrusPrihlaseniNaLetosniLarpy(
                    $odhlasujici,
                    $zdrojOdhlaseni,
                ),
            );
            if ($vysledekOdhlaseniJenNeco->odhlasenoLarpu() > 0) {
                return $vysledekOdhlaseniJenNeco;
            }
        }

        if ($vysledekOdhlaseniJenNeco->odhlasenoRpg() === null) {
            $vysledekOdhlaseniJenNeco->nastavOdhlasenoRpg(
                $uzivatel->shop($this->systemoveNastaveni)->zrusPrihlaseniNaLetosniRpg(
                    $odhlasujici,
                    $zdrojOdhlaseni,
                ),
            );
            if ($vysledekOdhlaseniJenNeco->odhlasenoRpg() > 0) {
                return $vysledekOdhlaseniJenNeco;
            }
        }

        if ($vysledekOdhlaseniJenNeco->odhlasenoOstatnichAktivit() === null) {
            $vysledekOdhlaseniJenNeco->nastavOdhlasenoOstatnichAktivit(
            // respektive na zbývající
                $uzivatel->shop($this->systemoveNastaveni)->zrusPrihlaseniNaVsechnyAktivity(
                    $odhlasujici,
                    $zdrojOdhlaseni,
                ),
            );
        }
        return $vysledekOdhlaseniJenNeco;
    }

    private function zalogujHromadneOdhlaseni(
        int                $odhlaseno,
        \DateTimeInterface $hromadneOdhlasovaniKdy,
        \Uzivatel          $odhlasujici,
    )
    {
        $this->zalogujHromadnouAkci(
            self::SKUPINA,
            $this->sestavNazevAkceHromadnehoOdhlaseni($hromadneOdhlasovaniKdy),
            $odhlaseno,
            $odhlasujici,
        );
    }

    private function sestavNazevAkceHromadnehoOdhlaseni(\DateTimeInterface $hromadneOdhlasovaniKdy): string
    {
        return 'odhlaseni-' . $hromadneOdhlasovaniKdy->format(DateTimeCz::FORMAT_CAS_SOUBOR);
    }

    private function uzivateleKeKontrole(): \Generator
    {
        $prihlasenNaLetosniGc = Role::PRIHLASEN_NA_LETOSNI_GC;
        $neodhlasovat         = Role::LETOSNI_NEODHLASOVAT;

        $result = dbQuery(<<<SQL
SELECT uzivatele_hodnoty.id_uzivatele
FROM uzivatele_hodnoty
WHERE EXISTS(SELECT * FROM platne_role_uzivatelu AS role
      WHERE uzivatele_hodnoty.id_uzivatele = role.id_uzivatele
        AND role.id_role = {$prihlasenNaLetosniGc}
    )
    AND NOT EXISTS(SELECT * FROM platne_role_uzivatelu AS role
        WHERE uzivatele_hodnoty.id_uzivatele = role.id_uzivatele
        AND role.id_role = {$neodhlasovat}
    )
SQL,
            dbConnectTemporary(), // abychom nevyblokovali globální sdílené connection při postupném zpracovávání tohoto generátoru
        );
        while ($idUzivatele = mysqli_fetch_column($result)) {
            yield \Uzivatel::zId($idUzivatele, true);
        }
    }

    public function odhlasenoCelkem(): int
    {
        return $this->odhlasenoCelkem;
    }

    public function odhlaseniProvedenoKdy(\DateTimeInterface $hromadneOdhlasovaniKdy = null): ?DateTimeImmutableStrict
    {
        $hromadneOdhlasovaniKdy ??= $this->systemoveNastaveni->nejblizsiHromadneOdhlasovaniKdy();
        $nazevAkce              = $this->sestavNazevAkceHromadnehoOdhlaseni($hromadneOdhlasovaniKdy);

        return $this->posledniHromadnaAkceKdy(self::SKUPINA, $nazevAkce);
    }

    /**
     * @return \Generator{array{neplatic: \Uzivatel, kategorie_neplatice: KategorieNeplatice}}
     * @throws NaHromadneOdhlasovaniJeBrzy
     * @throws NaHromadneOdhlasovaniJePozde
     * @throws VlnaAktivitUzBylaOtevrena
     */
    public function neplaticiAKategorie(
        \DateTimeInterface $nejblizsiHromadneOdhlasovaniKdy = null,
        \DateTimeInterface $platnostZpetneKDatu = null,
        \DateTimeInterface $kDatu = null,
    ): \Generator
    {
        $nejblizsiHromadneOdhlasovaniKdy ??= $this->systemoveNastaveni->nejblizsiHromadneOdhlasovaniKdy();
        $kDatu                           ??= $this->systemoveNastaveni->ted();

        if ($nejblizsiHromadneOdhlasovaniKdy > $kDatu) {
            throw new NaHromadneOdhlasovaniJeBrzy(
                sprintf(
                    "Hromadné odhlášení může být spuštěno nejdříve v '%s' (%s)",
                    $nejblizsiHromadneOdhlasovaniKdy->format(DateTimeCz::FORMAT_DB),
                    $nejblizsiHromadneOdhlasovaniKdy->relativniVBudoucnu($this->systemoveNastaveni->ted()),
                )
            );
        }

        $platnostZpetneKDatu ??= $kDatu->modify(DateTimeGamecon::VYCHOZI_PLATNOST_HROMADNYCH_AKCI_ZPETNE);
        if ($nejblizsiHromadneOdhlasovaniKdy < $platnostZpetneKDatu) {
            $rozdil                      = $kDatu->diff($platnostZpetneKDatu);
            $posledniMoznaPlatnostZpetne = $nejblizsiHromadneOdhlasovaniKdy->add($rozdil);
            throw new NaHromadneOdhlasovaniJePozde(
                sprintf(
                    "Hromadné odhlášení může být spuštěno nanejvýš den po platnosti.
Platnost současného hromadného odhlašování byla '%s' (%s), teď je '%s' a nejpozději šlo hromadně odhlásit '%s' (%s).
Čas hromadného odhlašování se řídí časem třetí vlny aktivit, %s",
                    $nejblizsiHromadneOdhlasovaniKdy->format(DateTimeCz::FORMAT_DB),
                    $nejblizsiHromadneOdhlasovaniKdy->relativni(),
                    $kDatu->format(DateTimeCz::FORMAT_DB),
                    $posledniMoznaPlatnostZpetne->format(DateTimeCz::FORMAT_DB),
                    $posledniMoznaPlatnostZpetne->relativni(),
                    URL_ADMIN . '/nastaveni?zvyrazni=TRETI_VLNA_KDY#TRETI_VLNA_KDY',
                )
            );
        }

        $nejblizsiVlnaKdy = $this->systemoveNastaveni->nejblizsiVlnaKdy($platnostZpetneKDatu, false);
        if ($nejblizsiHromadneOdhlasovaniKdy < $nejblizsiVlnaKdy) {
            $this->overVlnaJesteNeniOtevrena($nejblizsiHromadneOdhlasovaniKdy, $nejblizsiVlnaKdy);
        } else {
            $tydenPoVlne = (clone $nejblizsiVlnaKdy)->modify('+1 week');
            if ($nejblizsiHromadneOdhlasovaniKdy < $tydenPoVlne) {
                throw new HromadneOdhlasovaniJePrilisBrzyPoVlne(
                    sprintf(
                        "Nejbližší vlna aktivit už začala v '%s', hromadně odhlašovat můžeme až od '%s', ne k okamžiku '%s'",
                        $nejblizsiVlnaKdy->format(DateTimeCz::FORMAT_DB),
                        $tydenPoVlne->format(DateTimeCz::FORMAT_DB),
                        $nejblizsiHromadneOdhlasovaniKdy->format(DateTimeCz::FORMAT_DB),
                    )
                );
            }
        }

        foreach ($this->uzivateleKeKontrole() as $uzivatel) {
            $kategorieNeplatice = KategorieNeplatice::vytvorZHromadnehoOdhlasovani(
                $uzivatel,
                $nejblizsiHromadneOdhlasovaniKdy,
                $this->systemoveNastaveni,
            );
            if ($kategorieNeplatice->melByBytOdhlasen()) {
                yield [
                    'neplatic'            => $uzivatel,
                    'kategorie_neplatice' => $kategorieNeplatice,
                ];
            }
        }
    }

    /**
     * Odhlašování naplánované před vlnou aktivit (to první, deset minut před třetí vlnou) smí běžet jen
     * dokud vlna není otevřená. Jinak by odhlásilo i přihlášky, které si účastníci ve vlně právě udělali
     * (Trello 1464: cron se zpozdil o hodinu a odhlásil 219 přihlášek, část z nich čerstvých ze třetí vlny).
     *
     * Časová záloha se porovnává s časem spuštění požadavku (`ted()`), ne s `$kDatu`: varovné e-maily volají
     * `neplaticiAKategorie()` s časem posunutým do budoucna (teď + posun), a s ním by po jediném vynechaném
     * běhu cronu varování neodešlo vůbec. Druhá kontrola v cron jobu běží až po stažení plateb a záloze databáze,
     * takže hranici může překročit asi o minutu; to nevadí, rozhoduje hlavně záznam o aktivaci.
     *
     * @throws VlnaAktivitUzBylaOtevrena
     */
    private function overVlnaJesteNeniOtevrena(
        \DateTimeInterface $hromadneOdhlasovaniKdy,
        \DateTimeInterface $vlnaKdy,
    ): void {
        $ted = $this->systemoveNastaveni->ted();
        $nejpozdejiKdy = DateTimeImmutableStrict::createFromInterface($vlnaKdy)
            ->modifyStrict(self::NEJPOZDEJI_PO_NAPLANOVANE_VLNE);
        // Škodu dělá otevření vlny, ne naplánovaný čas: rozhoduje proto hlavně záznam o aktivaci vlny,
        // automatické (cronem) i ruční (tlačítko v modulu Aktivity, třeba když cron nepoběží).
        $hromadneAkceAktivit = new HromadneAkceAktivit($this->systemoveNastaveni);
        $aktivaceVlnyKdy = $hromadneAkceAktivit->automatickaAktivaceProvedenaKdy($vlnaKdy);
        $rucniAktivaceKdy = $hromadneAkceAktivit->rucniAktivaceProvedenaKdy(
            DateTimeImmutableStrict::createFromInterface($vlnaKdy)->modifyStrict(self::RUCNI_AKTIVACE_OTEVIRA_VLNU_OD),
        );
        if ($aktivaceVlnyKdy === null && $rucniAktivaceKdy === null && $ted <= $nejpozdejiKdy) {
            return;
        }

        $vlna = $vlnaKdy->format(DateTimeCz::FORMAT_DB);
        $proc = match (true) {
            $aktivaceVlnyKdy !== null => sprintf(
                "vlna aktivit naplánovaná na '%s' už je otevřená (aktivace vlny proběhla v '%s')",
                $vlna,
                $aktivaceVlnyKdy->format(DateTimeCz::FORMAT_DB),
            ),
            $rucniAktivaceKdy !== null => sprintf(
                "vlna aktivit naplánovaná na '%s' už je otevřená (aktivity byly hromadně aktivovány ručně v '%s')",
                $vlna,
                $rucniAktivaceKdy->format(DateTimeCz::FORMAT_DB),
            ),
            default => sprintf(
                "od naplánovaného času vlny aktivit '%s' uběhlo víc než %d minut a vlna mohla být otevřená jinak než cronem (aktivace vlny v logu není)",
                $vlna,
                self::NEJPOZDEJI_PO_NAPLANOVANE_VLNE_MINUT,
            ),
        };

        throw new VlnaAktivitUzBylaOtevrena(
            sprintf(
                "Hromadné odhlášení naplánované na '%s' neproběhlo, protože %s. Odhlášení po otevření vlny by zrušilo i přihlášky, které si účastníci ve vlně právě udělali. Odhlašování bylo spuštěno v '%s'.",
                $hromadneOdhlasovaniKdy->format(DateTimeCz::FORMAT_DB),
                $proc,
                $ted->format(DateTimeCz::FORMAT_DB),
            ),
        );
    }

    public function cfoNotifikovanOPreskoceniHromadnehoOdhlaseniKdy(
        \DateTimeInterface $hromadneOdhlasovaniKdy,
    ): ?DateTimeImmutableStrict {
        return $this->posledniHromadnaAkceKdy(
            self::SKUPINA,
            $this->sestavNazevAkceEmailuCfoOPreskoceni($hromadneOdhlasovaniKdy),
        );
    }

    public function zalogujNotifikovaniCfoOPreskoceniHromadnehoOdhlaseni(
        \DateTimeInterface $hromadneOdhlasovaniKdy,
        \Uzivatel          $odeslal,
        \DateTimeInterface $stalaSeKdy = null,
    ): void {
        $this->zalogujHromadnouAkci(
            self::SKUPINA,
            $this->sestavNazevAkceEmailuCfoOPreskoceni($hromadneOdhlasovaniKdy),
            1,
            $odeslal,
            $stalaSeKdy,
        );
    }

    private function sestavNazevAkceEmailuCfoOPreskoceni(\DateTimeInterface $hromadneOdhlasovaniKdy): string
    {
        return 'email-cfo-odhlaseni-preskoceno-' . $hromadneOdhlasovaniKdy->format(DateTimeCz::FORMAT_CAS_SOUBOR);
    }

    public function cfoNotifikovanOBrzkemHromadnemOdhlaseniKdy(
        \DateTimeInterface $hromadneOdhlasovaniKdy,
        int                $poradiOznameni,
    ): ?DateTimeImmutableStrict
    {
        return $this->posledniHromadnaAkceKdy(
            self::SKUPINA,
            $this->sestavNazevAkceEmailuCfoInfo($poradiOznameni, $hromadneOdhlasovaniKdy),
        );
    }

    public function neplaticiNotifikovaniOBrzkemHromadnemOdhlaseniKdy(
        \DateTimeInterface $hromadneOdhlasovaniKdy,
        int                $poradiOznameni,
    ): ?DateTimeImmutableStrict
    {
        return $this->posledniHromadnaAkceKdy(
            self::SKUPINA,
            $this->sestavNazevAkceEmailuSVarovanim($poradiOznameni, $hromadneOdhlasovaniKdy),
        );
    }

    private function sestavNazevAkceEmailuSVarovanim(
        int                $poradiOznameni,
        \DateTimeInterface $hromadneOdhlasovaniKdy,
    ): string
    {
        return "email-varovani-neplaticum-brzke-odhlaseni-$poradiOznameni-" . $hromadneOdhlasovaniKdy->format(DateTimeCz::FORMAT_CAS_SOUBOR);
    }

    public function zalogujNotifikovaniCfoOBrzkemHromadnemOdhlaseni(
        int                $budeOdhlasenoPocet,
        \DateTimeInterface $hromadneOdhlasovaniKdy,
        int                $poradiOznameni,
        \Uzivatel          $odeslal,
        \DateTimeInterface $stalaSeKdy = null,
    )
    {
        $this->zalogujHromadnouAkci(
            self::SKUPINA,
            $this->sestavNazevAkceEmailuCfoInfo($poradiOznameni, $hromadneOdhlasovaniKdy),
            $budeOdhlasenoPocet,
            $odeslal,
            $stalaSeKdy,
        );
    }

    private function sestavNazevAkceEmailuCfoInfo(
        int                $poradiOznameni,
        \DateTimeInterface $hromadneOdhlasovaniKdy,
    ): string
    {
        return "email-cfo-brzke-odhlaseni-$poradiOznameni-" . $hromadneOdhlasovaniKdy->format(DateTimeCz::FORMAT_CAS_SOUBOR);
    }

    public function zalogujNotifikovaniNeplaticuOBrzkemHromadnemOdhlaseni(
        int                $pocetPotencialnichNeplaticu,
        \DateTimeInterface $hromadneOdhlasovaniKdy,
        int                $poradiOznameni,
        \Uzivatel          $odeslal,
        \DateTimeInterface $staloSeKdy = null,
    )
    {

        $this->zalogujHromadnouAkci(
            self::SKUPINA,
            $this->sestavNazevAkceEmailuSVarovanim($poradiOznameni, $hromadneOdhlasovaniKdy),
            $pocetPotencialnichNeplaticu,
            $odeslal,
            $staloSeKdy,
        );
    }

    private function emailUcastnikoviSOdhlasenymiPolozkami(\Uzivatel $uzivatel, string $zdrojOdhlaseni)
    {
        $zruseneAktivityUzivatele = Aktivita::dejZruseneAktivityUzivatele(
            $uzivatel,
            $zdrojOdhlaseni,
            $this->systemoveNastaveni->rocnik(),
        );

        $nazvyZrusenychNakupu = $uzivatel->shop($this->systemoveNastaveni)->dejNazvyZrusenychNakupu($zdrojOdhlaseni);
        if (!$zruseneAktivityUzivatele && !$nazvyZrusenychNakupu) {
            return;
        }

        $castiPredmetu = [];
        $castiTextu    = [];

        if ($nazvyZrusenychNakupu) {
            $castiPredmetu[]     = 'objednávky';
            $zrusitTveObjednavky = count($nazvyZrusenychNakupu) > 1
                ? 'zrušit tvé objednávky'
                : 'zrušit tvou objednávku';
            $castiTextu[]        = $zrusitTveObjednavky . ' ' . implode(', ', $nazvyZrusenychNakupu);
        }

        if ($zruseneAktivityUzivatele) {
            $castiPredmetu[]       = 'aktivity';
            $y                     = count($zruseneAktivityUzivatele) > 1
                ? 'y'
                : '';
            $te                    = count($castiTextu) > 0
                ? ''
                : 'tě ';
            $nazvyZrusenychAktivit = array_map(
                static fn(Aktivita $aktivita) => $aktivita->nazev(),
                $zruseneAktivityUzivatele,
            );
            $castiTextu[]          = "{$te}odlásit z aktivit$y " . implode(', ', $nazvyZrusenychAktivit);
        }

        $text = implode(' a ', $castiTextu);

        (new EmailoveSablony($this->systemoveNastaveni))
            ->vytvorMail(KodEmailoveSablonyEnum::HROMADNE_ODHLASENI_NEPLATIC_ZRUSENO, [
                'co'      => implode(' a ', $castiPredmetu),
                'zruseno' => $text,
            ])
            ->adresat($uzivatel->mail())
            ->odeslat();
    }
}
