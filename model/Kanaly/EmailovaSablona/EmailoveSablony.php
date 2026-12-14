<?php

declare(strict_types=1);

namespace Gamecon\Kanaly\EmailovaSablona;

use Gamecon\Jazyk\AktualniJazyk;
use Gamecon\Jazyk\Jazyk;
use Gamecon\Kanaly\EmailovaSablona\Exceptions\EmailovaSablonaNeniVyplnena;
use Gamecon\Kanaly\GcMail;
use Gamecon\SystemoveNastaveni\SystemoveNastaveni;

/**
 * Entry point for code that sends an e-mail: name the template and get a ready
 * {@see GcMail} with the subject and text as the admin has set them right now.
 *
 * Language of the e-mail (the only place that decides it):
 * - recipient with an account: the language of the account ({@see jazykProUcet()}), not of the current request,
 *   because crons, the admin and the infopult send to other people;
 * - recipient without an account (only an address, the account does not exist yet): the language of the request
 *   ({@see jazykBezUctu()});
 * - e-mails to the team (CFO, info@, head of a section): always Czech, their templates have no English version;
 * - English chosen but the template has no filled English wording: Czech, silently.
 * The caller asks for the language first, formats the values of the variables in it (dates, amounts, links)
 * and passes the same language to {@see vytvorMail()}.
 */
class EmailoveSablony
{
    public static function zGlobals(): self
    {
        return new self(SystemoveNastaveni::zGlobals());
    }

    private readonly EmailovaSablonaVykreslovac $vykreslovac;

    public function __construct(
        private readonly SystemoveNastaveni         $systemoveNastaveni,
        private readonly EmailovaSablonaRepository $repository = new EmailovaSablonaRepository(),
    ) {
        $this->vykreslovac = new EmailovaSablonaVykreslovac(new SystemoveHodnotyProSablony($systemoveNastaveni));
    }

    /**
     * Language of the e-mail to somebody with an account: the one their account has (`uzivatele_hodnoty.jazyk`).
     */
    public function jazykProUcet(KodEmailoveSablonyEnum $kod, \Uzivatel $prijemce): Jazyk
    {
        return $this->dostupnyJazyk($kod, $prijemce->jazyk());
    }

    /**
     * Language of the e-mail to an address without an account: the language of the current request
     * (Czech outside the website).
     */
    public function jazykBezUctu(KodEmailoveSablonyEnum $kod): Jazyk
    {
        return $this->dostupnyJazyk($kod, AktualniJazyk::jazyk());
    }

    /**
     * The language the e-mail really goes out in: the wanted one if the template has a filled wording in it, else Czech.
     */
    private function dostupnyJazyk(KodEmailoveSablonyEnum $kod, Jazyk $chtenyJazyk): Jazyk
    {
        if ($chtenyJazyk === Jazyk::CESTINA || !EmailoveSablonyKatalog::dej($kod)->maVerziV($chtenyJazyk)) {
            return Jazyk::CESTINA;
        }

        return $this->repository->dej($kod, $chtenyJazyk)?->jeVyplnena()
            ? $chtenyJazyk
            : Jazyk::CESTINA;
    }

    /**
     * @param array<string, string|int|float|\Stringable> $promenne exactly those the template declares
     * @param Jazyk $jazyk from {@see jazykProUcet()} or {@see jazykBezUctu()}; without an English wording Czech is used
     * @throws EmailovaSablonaNeniVyplnena
     */
    public function vykresli(KodEmailoveSablonyEnum $kod, array $promenne, Jazyk $jazyk = Jazyk::CESTINA): VykreslenaSablona
    {
        $definice = EmailoveSablonyKatalog::dej($kod);
        $sablona  = $this->vyplnenaSablona($kod, $jazyk);

        return $this->vykreslovac->vykresli($definice, $sablona->predmet, $sablona->text, $promenne);
    }

    private function vyplnenaSablona(KodEmailoveSablonyEnum $kod, Jazyk $jazyk): UlozenaEmailovaSablona
    {
        $sablona = $this->repository->dej($kod, $this->dostupnyJazyk($kod, $jazyk));
        if ($sablona === null || !$sablona->jeVyplnena()) {
            throw new EmailovaSablonaNeniVyplnena(
                "Šablona e-mailu '{$kod->value}' chybí nebo má prázdný předmět či text, e-mail se neodešle.",
            );
        }

        return $sablona;
    }

    /**
     * Subject only, without values for the text. May receive only variables the template allows in the subject.
     *
     * @param array<string, string|int|float|\Stringable> $promenne
     * @throws EmailovaSablonaNeniVyplnena
     */
    public function vykresliPredmet(KodEmailoveSablonyEnum $kod, array $promenne = [], Jazyk $jazyk = Jazyk::CESTINA): string
    {
        $definice = EmailoveSablonyKatalog::dej($kod);

        return $this->vykreslovac->vykresliPredmet($definice, $this->vyplnenaSablona($kod, $jazyk)->predmet, $promenne);
    }

    /**
     * The caller adds recipients and any attachments itself.
     *
     * @param array<string, string|int|float|\Stringable> $promenne
     * @param Jazyk $jazyk from {@see jazykProUcet()} or {@see jazykBezUctu()}; without an English wording Czech is used
     * @throws EmailovaSablonaNeniVyplnena
     */
    public function vytvorMail(KodEmailoveSablonyEnum $kod, array $promenne, Jazyk $jazyk = Jazyk::CESTINA): GcMail
    {
        $jazyk      = $this->dostupnyJazyk($kod, $jazyk);
        $vykresleno = $this->vykresli($kod, $promenne, $jazyk);

        return (new GcMail($this->systemoveNastaveni))
            ->sablona($kod, $jazyk)
            ->predmet($vykresleno->predmet)
            ->text($vykresleno->textProEmail())
            ->format($vykresleno->format);
    }
}
