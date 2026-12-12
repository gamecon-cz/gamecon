<?php

declare(strict_types=1);

namespace Gamecon\Web;

use Gamecon\Cas\DateTimeImmutableStrict;
use Gamecon\Cas\DatumVJazyce;
use Gamecon\Cas\Exceptions\InvalidDateTimeFormat;
use Gamecon\SystemoveNastaveni\Exceptions\NeznamyKlicSystemovehoNastaveni;
use Gamecon\SystemoveNastaveni\SystemoveNastaveni;
use Gamecon\SystemoveNastaveni\SystemoveNastaveniKlice as Klic;
use Gamecon\XTemplate\XTemplate;

/**
 * Harmonogram ročníku na stránce Praktické informace (widget `terminy`): kdy GameCon běží, přihlášky,
 * vlny programu, odhlašování neplatičů a uzávěrky objednávek. Termíny řadí podle data, proběhlé
 * přeškrtne a nejbližší zvýrazní. Hodnoty čte stejně jako zástupné symboly v textu stránky
 * (`%PRVNI_VLNA_KDY|datum:…%`), tedy přes {@see SystemoveNastaveni::dejVerejnouHodnotu()}.
 *
 * Texty i data jsou v aktuálním jazyce ({@see \Gamecon\Jazyk\AktualniJazyk}); {@see \Stranka::html()} widgety
 * vykresluje v jazyce obsahu stránky.
 */
final class TerminyGameconu
{
    /**
     * Uzávěrka „do dne“ končí v 23:59:59 a termín v 0:00 dalšího dne (výchozí druhá vlna odhlašování je o den
     * později než uzávěrka merche) je pro čtenáře týž okamžik, půlnoc.
     */
    private const TOLERANCE_STEJNEHO_OKAMZIKU_V_SEKUNDACH = 1;

    /** @var list<TerminGameconu> */
    private readonly array $terminy;

    /**
     * @param array<TerminGameconu> $terminy v libovolném pořadí
     */
    public function __construct(
        array                                    $terminy,
        private readonly int                     $rocnik,
        private readonly DateTimeImmutableStrict $ted,
        private readonly ?DateTimeImmutableStrict $gcOd = null,
        private readonly ?DateTimeImmutableStrict $gcDo = null,
    ) {
        // stabilní řazení, termíny ve stejný okamžik zůstanou v pořadí, v jakém přišly
        usort($terminy, static fn(TerminGameconu $a, TerminGameconu $b) => $a->getKonec() <=> $b->getKonec());
        $this->terminy = $terminy;
    }

    public static function zNastaveni(SystemoveNastaveni $systemoveNastaveni): self
    {
        $terminy = [];
        foreach (self::getDefiniceTerminu() as $klic => $definice) {
            $kdy = self::nactiDatum($systemoveNastaveni, $klic);
            if ($kdy === null) {
                continue;
            }
            $terminy[] = new TerminGameconu(
                nazev: $definice['nazev'],
                kdy: $kdy,
                doKonceDne: $definice['doKonceDne'] ?? false,
                poznamka: $definice['poznamka'] ?? null,
            );
        }

        return new self(
            terminy: $terminy,
            rocnik: $systemoveNastaveni->rocnik(),
            ted: $systemoveNastaveni->ted(),
            gcOd: self::nactiDatum($systemoveNastaveni, Klic::GC_BEZI_OD),
            gcDo: self::nactiDatum($systemoveNastaveni, Klic::GC_BEZI_DO),
        );
    }

    /**
     * Názvy a poznámky v aktuálním jazyce. Klíče překladů jsou vypsané doslova, ať je najde PrekladyKatalogTest.
     *
     * @return array<string, array{nazev: string, doKonceDne?: bool, poznamka?: string}>
     */
    private static function getDefiniceTerminu(): array
    {
        return [
            Klic::REG_GC_OD                                       => ['nazev' => t('terminy.nazev.spusteni_prihlasek')],
            Klic::PRVNI_VLNA_KDY                                  => ['nazev' => t('terminy.nazev.prvni_vlna')],
            Klic::DRUHA_VLNA_KDY                                  => ['nazev' => t('terminy.nazev.druha_vlna')],
            Klic::TRETI_VLNA_KDY                                  => ['nazev' => t('terminy.nazev.treti_vlna')],
            Klic::HROMADNE_ODHLASOVANI_1                          => [
                'nazev'    => t('terminy.nazev.prvni_odhlasovani'),
                'poznamka' => t('terminy.poznamka.penize_na_uctu'),
            ],
            Klic::HROMADNE_ODHLASOVANI_2                          => [
                'nazev'    => t('terminy.nazev.druhe_odhlasovani'),
                'poznamka' => t('terminy.poznamka.penize_na_uctu'),
            ],
            Klic::PREDMETY_BEZ_TRICEK_LZE_OBJEDNAT_A_MENIT_DO_DNE => [
                'nazev'      => t('terminy.nazev.uzaverka_merche'),
                'doKonceDne' => true,
            ],
            Klic::UBYTOVANI_LZE_OBJEDNAT_A_MENIT_DO_DNE           => [
                'nazev'      => t('terminy.nazev.uzaverka_ubytovani'),
                'doKonceDne' => true,
                'poznamka'   => t('terminy.poznamka.pak_na_miste'),
            ],
            Klic::JIDLO_LZE_OBJEDNAT_A_MENIT_DO_DNE               => [
                'nazev'      => t('terminy.nazev.uzaverka_jidla'),
                'doKonceDne' => true,
                'poznamka'   => t('terminy.poznamka.pak_na_miste'),
            ],
        ];
    }

    private static function nactiDatum(
        SystemoveNastaveni $systemoveNastaveni,
        string             $klic,
    ): ?DateTimeImmutableStrict {
        try {
            $hodnota = $systemoveNastaveni->dejVerejnouHodnotu($klic);
        } catch (NeznamyKlicSystemovehoNastaveni) {
            return null;
        }
        if ($hodnota instanceof \DateTimeInterface) {
            return DateTimeImmutableStrict::createFromInterface($hodnota);
        }
        if (!is_string($hodnota) || trim($hodnota) === '') {
            return null;
        }
        try {
            return DateTimeImmutableStrict::createFromMysql(trim($hodnota)) ?: null;
        } catch (InvalidDateTimeFormat) {
            return null;
        }
    }

    /**
     * @return list<TerminGameconu> seřazené podle data
     */
    public function getTerminy(): array
    {
        return $this->terminy;
    }

    /** Nejbližší termín, který ještě neproběhl */
    public function getNejblizsi(): ?TerminGameconu
    {
        foreach ($this->terminy as $termin) {
            if (!$termin->isProbehl($this->ted)) {
                return $termin;
            }
        }

        return null;
    }

    /**
     * Nejbližší je i každý další termín, který končí ve stejný okamžik (uzávěrka „do půlnoci“ a termín
     * v 0:00 dalšího dne, uzávěrky ubytování a jídla), aby žádný z nich nevypadal jako pozdější.
     */
    public function isNejblizsi(TerminGameconu $termin): bool
    {
        $nejblizsi = $this->getNejblizsi();

        return $nejblizsi !== null
            && abs($termin->getKonec()->getTimestamp() - $nejblizsi->getKonec()->getTimestamp()) <= self::TOLERANCE_STEJNEHO_OKAMZIKU_V_SEKUNDACH;
    }

    public function getHtml(): string
    {
        $t = new XTemplate(__DIR__ . '/terminy-gameconu.xtpl');

        if ($this->gcOd !== null && $this->gcDo !== null) {
            $t->assign([
                'gcStav'      => $this->getStavGameconu(),
                'gcPopisek'   => htmlspecialchars($this->getPopisekGameconu()),
                'gcDatum'     => htmlspecialchars($this->getDatumGameconu()),
                'gcDatetime'  => $this->gcOd->format('Y-m-d'),
            ]);
            if ($this->isTerminyZMinulehoRocniku()) {
                $t->assign('terminyDoplnime', htmlspecialchars(t('terminy.doplnime', ['rocnik' => (string)$this->rocnik])));
                $t->parse('terminyGameconu.gameconu.terminyZMinulehoRocniku');
            }
            $t->parse('terminyGameconu.gameconu');
        }

        foreach ($this->terminy as $termin) {
            $probehl   = $termin->isProbehl($this->ted);
            $nejblizsi = !$probehl && $this->isNejblizsi($termin);
            $t->assign([
                'trida'     => $probehl
                    ? 'termin-probehl'
                    : ($nejblizsi ? 'termin-nejblizsi' : 'termin-budouci'),
                'datetime'  => $termin->doKonceDne
                    ? $termin->kdy->format('Y-m-d')
                    : $termin->kdy->format('Y-m-d\TH:i'),
                'datum'     => htmlspecialchars($this->getDatumTerminu($termin)),
                'den'       => htmlspecialchars(DatumVJazyce::denVTydnu($termin->kdy)),
                'cas'       => htmlspecialchars($termin->doKonceDne
                    ? t('terminy.do_pulnoci')
                    : $termin->kdy->format('G:i')),
                'nazev'     => htmlspecialchars($termin->nazev),
            ]);
            if ($termin->poznamka !== null) {
                $t->assign('poznamka', htmlspecialchars($termin->poznamka));
                $t->parse('terminyGameconu.termin.poznamka');
            }
            if ($probehl) {
                $t->parse('terminyGameconu.termin.probehl');
            } elseif ($nejblizsi) {
                $t->assign('zaJakDlouho', htmlspecialchars($this->getZaJakDlouho($termin)));
                $t->parse('terminyGameconu.termin.nejblizsi');
            }
            $t->parse('terminyGameconu.termin');
        }

        $t->parse('terminyGameconu');

        return $t->text('terminyGameconu');
    }

    /** Vždy i s rokem („12. 5. 2027“), i když je to letošní termín: čtenář nemusí vědět, který ročník stránka popisuje */
    private function getDatumTerminu(TerminGameconu $termin): string
    {
        return t('terminy.datum', ['datum' => $termin->kdy]);
    }

    /**
     * „za 8 dní“, „zítra“, „dnes v 10:00“. U uzávěrky do konce dne jen podle dnů, „dnes“ platí do půlnoci.
     */
    private function getZaJakDlouho(TerminGameconu $termin): string
    {
        $zaDni = (int)$this->ted->setTime(0, 0)->diff($termin->kdy->setTime(0, 0))->format('%r%a');
        if ($zaDni === 1) {
            return t('terminy.za.zitra');
        }
        if ($zaDni > 1) {
            return t('terminy.za.dni', ['pocet' => $zaDni]);
        }
        if ($termin->doKonceDne) {
            return t('terminy.za.dnes');
        }
        $zaMinut = (int)round(($termin->kdy->getTimestamp() - $this->ted->getTimestamp()) / 60);
        if ($zaMinut < 1) {
            return t('terminy.za.okamzik');
        }
        if ($zaMinut < 60) {
            return t('terminy.za.minut', ['pocet' => $zaMinut]);
        }

        return t('terminy.za.dnes_v', [
            // „ve 2:00“, „ve 20:00“, jinak „v 10:00“, stejně jako DateTimeCzTrait::relativniVBudoucnu()
            'predlozka' => in_array($termin->kdy->format('G')[0], ['2', '3', '4', '5'], true)
                ? 've'
                : 'v',
            'cas'       => $termin->kdy->format('G:i'),
        ]);
    }

    /** Hodnota pro CSS třídu `terminy_gc-…` */
    private function getStavGameconu(): string
    {
        if ($this->ted < $this->gcOd) {
            return 'pred';
        }

        return $this->ted <= $this->gcDo
            ? 'bezi'
            : 'probehl';
    }

    /**
     * Po překlopení ročníku (ROCNIK už je nový) mohou v Nastavení zůstat vlastní hodnoty loňských termínů,
     * dokud je pořadatelé nepřepíšou. Rok GameConu v popisku se proto bere z jeho data, ne z ročníku, jinak by
     * stránka hlásila „GameCon 2027 proběhl“ nad daty z roku 2026.
     */
    public function isTerminyZMinulehoRocniku(): bool
    {
        return $this->gcOd !== null && (int)$this->gcOd->format('Y') < $this->rocnik;
    }

    private function getPopisekGameconu(): string
    {
        // rok jako text, číslo by ICU česky vypsalo „2 027“
        $rok = $this->gcOd->format('Y');

        return match ($this->getStavGameconu()) {
            'pred'  => t('terminy.gamecon.pred', ['rok' => $rok]),
            'bezi'  => t('terminy.gamecon.bezi', ['rok' => $rok]),
            default => t('terminy.gamecon.probehl', ['rok' => $rok]),
        };
    }

    /** „23.–26. července 2026“ / „23–26 July 2026“, přes konec měsíce nebo roku „30. 7. 2026 – 2. 8. 2026“ */
    private function getDatumGameconu(): string
    {
        $od = $this->gcOd;
        $do = $this->gcDo;

        return $od->format('Y-m') === $do->format('Y-m')
            ? t('terminy.gamecon.datum_v_mesici', ['od' => $od, 'do' => $do])
            : t('terminy.gamecon.datum_pres_mesic', ['od' => $od, 'do' => $do]);
    }
}
