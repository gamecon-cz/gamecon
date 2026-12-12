<?php

declare(strict_types=1);

namespace Gamecon\Web;

use Gamecon\Cas\DateTimeImmutableStrict;

/**
 * Jeden řádek harmonogramu na stránce Praktické informace, viz {@see TerminyGameconu}.
 */
readonly class TerminGameconu
{
    /**
     * @param bool $doKonceDne uzávěrka „do dne“: platí celý den, ukazuje se bez času
     *                         a proběhlá je až po půlnoci
     */
    public function __construct(
        public string                  $nazev,
        public DateTimeImmutableStrict $kdy,
        public bool                    $doKonceDne = false,
        public ?string                 $poznamka = null,
    ) {
    }

    /** Okamžik, od kterého je termín proběhlý */
    public function getKonec(): DateTimeImmutableStrict
    {
        return $this->doKonceDne
            ? $this->kdy->setTime(23, 59, 59)
            : $this->kdy;
    }

    public function isProbehl(\DateTimeInterface $ted): bool
    {
        return $this->getKonec() < $ted;
    }
}
