<?php

declare(strict_types=1);

namespace Gamecon\Kostymy;

use Gamecon\Aktivita\Aktivita;
use Gamecon\Cas\DateTimeCz;
use Gamecon\Kanaly\EmailovaSablona\EmailoveSablony;
use Gamecon\Kanaly\EmailovaSablona\HodnotyEmailuVJazyce;
use Gamecon\Kanaly\EmailovaSablona\KodEmailoveSablonyEnum;
use Gamecon\SystemoveNastaveni\SystemoveNastaveni;

/**
 * E-maily půjčovny kostýmů. Znění je v šablonách (admin, Web → Texty e-mailů).
 */
final class EmailyPujcovny
{
    public function __construct(
        private readonly SystemoveNastaveni $systemoveNastaveni,
        private readonly NastaveniPujcovny $nastaveni,
    ) {
    }

    public function posliPotvrzeni(RezervaceKostymu $rezervace, Aktivita $aktivita, \Uzivatel $ucastnik): void
    {
        $zacatek = DateTimeCz::createFromInterface($aktivita->zacatek());
        $konec = DateTimeCz::createFromInterface($aktivita->konec());
        $sablony = new EmailoveSablony($this->systemoveNastaveni);
        $jazyk = $sablony->jazykProUcet(KodEmailoveSablonyEnum::KOSTYM_REZERVACE_POTVRZENA, $ucastnik);

        $sablony
            ->vytvorMail(KodEmailoveSablonyEnum::KOSTYM_REZERVACE_POTVRZENA, [
                'kostym'        => $rezervace->getNazevKostymu(),
                'aktivita'      => $aktivita->nazev(),
                'cas'           => HodnotyEmailuVJazyce::terminAktivity($aktivita, $jazyk),
                'vyzvednuti_od' => HodnotyEmailuVJazyce::denACas((clone $zacatek)->modify(sprintf('-%d minutes', $this->nastaveni->getVydejMinutPredZacatkem())), $jazyk),
                'vratit_do'     => HodnotyEmailuVJazyce::denACas((clone $konec)->modify(sprintf('+%d minutes', $this->nastaveni->getVraceniMinutPoKonci())), $jazyk),
                'uzaverka'      => HodnotyEmailuVJazyce::denACas((clone $zacatek)->modify(sprintf('-%d hours', $this->nastaveni->getUzaverkaHodinPredZacatkem())), $jazyk),
                'odkaz'         => urlWebu('kostymy/moje', $jazyk),
            ], $jazyk)
            ->adresat($ucastnik->mail())
            ->odeslat();
    }

    public function posliUvolneni(RezervaceKostymu $rezervace, Aktivita $aktivita, \Uzivatel $ucastnik): void
    {
        $sablony = new EmailoveSablony($this->systemoveNastaveni);
        $jazyk = $sablony->jazykProUcet(KodEmailoveSablonyEnum::KOSTYM_REZERVACE_UVOLNENA, $ucastnik);

        $sablony
            ->vytvorMail(KodEmailoveSablonyEnum::KOSTYM_REZERVACE_UVOLNENA, [
                'kostym'   => $rezervace->getNazevKostymu(),
                'aktivita' => $aktivita->nazev(),
                'cas'      => HodnotyEmailuVJazyce::terminAktivity($aktivita, $jazyk),
            ], $jazyk)
            ->adresat($ucastnik->mail())
            ->odeslat();
    }
}
