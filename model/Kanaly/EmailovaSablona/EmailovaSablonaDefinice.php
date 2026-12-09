<?php

declare(strict_types=1);

namespace Gamecon\Kanaly\EmailovaSablona;

use Gamecon\Jazyk\Jazyk;
use Gamecon\Kanaly\GcMail;

/**
 * What the code knows about an e-mail: to whom and when it goes out and which variables it can fill in.
 * The subject and text themselves are in the database and are edited from the admin.
 */
readonly class EmailovaSablonaDefinice
{
    /** @var array<string, EmailovaPromenna> */
    public array $promenne;

    /**
     * @param string $format {@see GcMail::FORMAT_TEXT} or {@see GcMail::FORMAT_HTML}
     * @param list<EmailovaPromenna> $promenne
     * @param bool $maAnglickouVerzi the e-mail goes to somebody with a public account (a participant, a storyteller)
     *     who may be a foreigner, so it can also have an English wording; e-mails to the team stay Czech only
     */
    public function __construct(
        public KodEmailoveSablonyEnum $kod,
        public string $skupina,
        public string $nazev,
        public string $kdyOdchazi,
        public string $prijemce,
        public string $format,
        array $promenne = [],
        public bool $maAnglickouVerzi = false,
    ) {
        $promennePodleNazvu = [];
        foreach ($promenne as $promenna) {
            if (isset($promennePodleNazvu[$promenna->nazev])) {
                throw new \LogicException("Šablona '{$this->kod->value}' má proměnnou '{$promenna->nazev}' dvakrát.");
            }
            $promennePodleNazvu[$promenna->nazev] = $promenna;
        }
        $this->promenne = $promennePodleNazvu;
    }

    public function promenna(string $nazev): ?EmailovaPromenna
    {
        return $this->promenne[$nazev] ?? null;
    }

    /**
     * @return array<string, EmailovaPromenna>
     */
    public function promenneVPredmetu(): array
    {
        return array_filter(
            $this->promenne,
            static fn(EmailovaPromenna $promenna) => $promenna->vPredmetu,
        );
    }

    /**
     * What each variable is replaced with to show what a text turns into (the preview, a test e-mail).
     *
     * @return array<string, string>
     */
    public function ukazky(): array
    {
        return array_map(
            static fn(EmailovaPromenna $promenna) => $promenna->ukazka,
            $this->promenne,
        );
    }

    /**
     * Languages the e-mail can have a wording in. Czech always, it is the required one and the fallback.
     *
     * @return list<Jazyk>
     */
    public function jazyky(): array
    {
        return $this->maAnglickouVerzi
            ? [Jazyk::CESTINA, Jazyk::ANGLICTINA]
            : [Jazyk::CESTINA];
    }

    public function maVerziV(Jazyk $jazyk): bool
    {
        return in_array($jazyk, $this->jazyky(), true);
    }

    public function jeHtml(): bool
    {
        return $this->format === GcMail::FORMAT_HTML;
    }
}
