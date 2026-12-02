<?php

declare(strict_types=1);

namespace Gamecon\Uzivatel;

use Gamecon\Aktivita\Aktivita;
use Gamecon\Cas\DateTimeGamecon;
use Gamecon\Pravo;
use Gamecon\SystemoveNastaveni\SystemoveNastaveni;
use Gamecon\SystemoveNastaveni\SystemoveNastaveniKlice;

/**
 * Bonus za vedení aktivity tak, jak platil v ročníku aktivity, ne podle dnešního nastavení.
 * Bonus se nikam neukládá, vždy se dopočítává, proto ho report aktivit musí dopočítat z hodnot toho ročníku.
 * Viz docs/generated/bonusy-vypravecu-po-rocnicich.md
 */
class HistorickeBonusyVypravecu
{
    /**
     * Do roku 2013 dostal vypravěč 130 Kč za každou aktivitu (bez přednášek), ale jen když vedl aspoň dvě.
     * Na jednu aktivitu to přepočítat nejde, takže pro starší ročníky bonus neznáme.
     */
    public const PRVNI_ROCNIK_S_BONUSEM_PODLE_DELKY = 2014;

    /**
     * Od ročníku 2022 je bonus za standardní aktivitu v systémovém nastavení a jeho změny v `systemove_nastaveni_log`.
     */
    public const PRVNI_ROCNIK_S_BONUSEM_V_NASTAVENI = 2022;

    /**
     * Hodnota, se kterou nastavení vzniklo (migrace 2022-05-09). Log ji nezapsal, první změna v něm je z roku 2024.
     */
    public const POCATECNI_BONUS_ZA_STANDARDNI_AKTIVITU = 280;

    /**
     * Ročníkové role (Vypravěč 2023, …) jsou až od roku 2023. Pro starší ročníky víme jen trvalé role.
     */
    public const PRVNI_ROCNIK_S_ROCNIKOVYMI_ROLEMI = 2023;

    /**
     * Bonusy z doby, kdy byly v kódu (model/finance.php), ve formátu max. délka v hodinách => bonus.
     * Poměry mezi délkami se měnily, proto celé tabulky.
     */
    private const BONUSY_2014_AZ_2015 = [1 => 60, 2 => 90, 5 => 180, 7 => 270, 9 => 360, 11 => 450, 13 => 540];
    private const BONUSY_2016_AZ_2020 = [1 => 55, 2 => 110, 5 => 220, 7 => 330, 9 => 440, 11 => 550, 13 => 660];
    private const BONUSY_2021         = [1 => 65, 2 => 130, 5 => 260, 7 => 390, 9 => 520, 11 => 650, 13 => 870];

    /** @var array<int, array<int, int>|null> */
    private array $bonusyRocniku = [];

    /** @var list<array{hodnota: int, kdy: \DateTimeImmutable}>|null */
    private ?array $zmenyBonusuZaStandardniAktivitu = null;

    /** @var array<int, array<int, array<int, true>>>|null id uživatele => ročník role => id práva => true */
    private ?array $pravaUzivateluPoRocnicich = null;

    public function __construct(
        private readonly SystemoveNastaveni $systemoveNastaveni,
    ) {
    }

    /**
     * @return array<int, int>|null max. délka v hodinách => bonus; null, když bonus toho ročníku neznáme
     */
    public function bonusyZaVedeniAktivity(int $rocnik): ?array
    {
        if (!array_key_exists($rocnik, $this->bonusyRocniku)) {
            $this->bonusyRocniku[$rocnik] = $this->spocitejBonusyZaVedeniAktivity($rocnik);
        }

        return $this->bonusyRocniku[$rocnik];
    }

    /**
     * Bonus jednomu vypravěči za vedení aktivity v jejím ročníku; null, když bonus toho ročníku neznáme.
     */
    public function bonusZaAktivitu(Aktivita $aktivita): ?int
    {
        $bonusy = $this->bonusyZaVedeniAktivity($aktivita->rok());

        return $bonusy === null
            ? null
            : Finance::bonusZaAktivituPodleBonusu($aktivita, $bonusy);
    }

    /**
     * Vypravěči aktivity, kteří měli v jejím ročníku na bonus za vedení nárok.
     *
     * @return array<\Uzivatel>
     */
    public function organizatoriSBonusem(Aktivita $aktivita): array
    {
        $rocnik = $aktivita->rok();
        if ($rocnik >= $this->systemoveNastaveni->rocnik()) {
            return Finance::nechOrganizatorySBonusemZaVedeniAktivit($aktivita->organizatori());
        }

        return array_filter(
            $aktivita->organizatori(),
            fn(\Uzivatel $organizator) => $this->melNarokNaBonus($organizator->id(), $rocnik),
        );
    }

    /**
     * @return array<int, int>|null
     */
    private function spocitejBonusyZaVedeniAktivity(int $rocnik): ?array
    {
        if ($rocnik >= $this->systemoveNastaveni->rocnik()) {
            return $this->systemoveNastaveni->bonusyZaVedeniAktivity();
        }

        return match (true) {
            $rocnik < self::PRVNI_ROCNIK_S_BONUSEM_PODLE_DELKY  => null,
            $rocnik < 2016                                      => self::BONUSY_2014_AZ_2015,
            $rocnik < 2021                                      => self::BONUSY_2016_AZ_2020,
            $rocnik < self::PRVNI_ROCNIK_S_BONUSEM_V_NASTAVENI => self::BONUSY_2021,
            default                                             => $this->systemoveNastaveni->bonusyZaVedeniAktivityZeStandardniho(
                $this->bonusZaStandardniAktivituNaKonciGameconu($rocnik),
            ),
        };
    }

    /**
     * Poslední hodnota nastavená před koncem Gameconu toho ročníku. Bonus na další ročník se mění až po něm (na jaře).
     */
    private function bonusZaStandardniAktivituNaKonciGameconu(int $rocnik): int
    {
        $konecGameconu = DateTimeGamecon::spocitejKonecGameconu($rocnik);
        $bonus         = self::POCATECNI_BONUS_ZA_STANDARDNI_AKTIVITU;
        foreach ($this->dejZmenyBonusuZaStandardniAktivitu() as $zmena) {
            if ($zmena['kdy'] > $konecGameconu) {
                break;
            }
            $bonus = $zmena['hodnota'];
        }

        return $bonus;
    }

    /**
     * @return list<array{hodnota: int, kdy: \DateTimeImmutable}> chronologicky
     */
    private function dejZmenyBonusuZaStandardniAktivitu(): array
    {
        if ($this->zmenyBonusuZaStandardniAktivitu === null) {
            // řádky se změnou příznaku vlastní / veřejné mají hodnotu NULL
            $radky = dbFetchAll(<<<'SQL'
SELECT systemove_nastaveni_log.hodnota, systemove_nastaveni_log.kdy
FROM systemove_nastaveni_log
JOIN systemove_nastaveni ON systemove_nastaveni.id_nastaveni = systemove_nastaveni_log.id_nastaveni
WHERE systemove_nastaveni.klic = $0
    AND systemove_nastaveni.rocnik_nastaveni = $1
    AND systemove_nastaveni_log.hodnota IS NOT NULL
ORDER BY systemove_nastaveni_log.kdy, systemove_nastaveni_log.id_nastaveni_log
SQL,
                [
                    0 => SystemoveNastaveniKlice::BONUS_ZA_STANDARDNI_3H_AZ_5H_AKTIVITU,
                    1 => SystemoveNastaveni::JAKYKOLI_ROCNIK,
                ],
            );
            $this->zmenyBonusuZaStandardniAktivitu = array_map(
                static fn(array $radek) => [
                    'hodnota' => (int)$radek['hodnota'],
                    'kdy'     => new \DateTimeImmutable($radek['kdy']),
                ],
                $radky,
            );
        }

        return $this->zmenyBonusuZaStandardniAktivitu;
    }

    /**
     * Stejné pravidlo jako {@see Finance::nechOrganizatorySBonusemZaVedeniAktivit}, jen s rolemi toho ročníku a trvalými rolemi.
     * Trvalé role známe jen dnešní, jejich historie se z rolí nevyčte.
     * Před ročníkovými rolemi nevíme, kdo měl právo pořádat aktivity, a bereme, že ho měl každý vypravěč aktivity.
     */
    private function melNarokNaBonus(int $idUzivatele, int $rocnik): bool
    {
        $prava = $this->dejPravaUzivatelePoRocnicich()[$idUzivatele] ?? [];
        $pravaVRocniku = ($prava[$rocnik] ?? []) + ($prava[SystemoveNastaveni::JAKYKOLI_ROCNIK] ?? []);
        if (isset($pravaVRocniku[Pravo::BEZ_BONUSU_ZA_VEDENI_AKTIVIT])) {
            return false;
        }

        return $rocnik < self::PRVNI_ROCNIK_S_ROCNIKOVYMI_ROLEMI
               || isset($pravaVRocniku[Pravo::PORADANI_AKTIVIT]);
    }

    /**
     * @return array<int, array<int, array<int, true>>>
     */
    private function dejPravaUzivatelePoRocnicich(): array
    {
        if ($this->pravaUzivateluPoRocnicich === null) {
            $this->pravaUzivateluPoRocnicich = [];
            $radky = dbFetchAll(<<<'SQL'
SELECT uzivatele_role.id_uzivatele, role_seznam.rocnik_role, prava_role.id_prava
FROM uzivatele_role
JOIN role_seznam ON role_seznam.id_role = uzivatele_role.id_role
JOIN prava_role ON prava_role.id_role = uzivatele_role.id_role
WHERE prava_role.id_prava IN ($0)
SQL,
                [0 => [Pravo::PORADANI_AKTIVIT, Pravo::BEZ_BONUSU_ZA_VEDENI_AKTIVIT]],
            );
            foreach ($radky as $radek) {
                $this->pravaUzivateluPoRocnicich[(int)$radek['id_uzivatele']][(int)$radek['rocnik_role']][(int)$radek['id_prava']] = true;
            }
        }

        return $this->pravaUzivateluPoRocnicich;
    }
}
