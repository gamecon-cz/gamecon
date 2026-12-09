<?php

declare(strict_types=1);

namespace Gamecon\Kanaly\EmailovaSablona;

use Gamecon\Jazyk\Jazyk;

readonly class UlozenaEmailovaSablona
{
    public function __construct(
        public KodEmailoveSablonyEnum $kod,
        public string $predmet,
        public string $text,
        public ?int $zmenil = null,
        public ?\DateTimeInterface $zmenenoKdy = null,
        public Jazyk $jazyk = Jazyk::CESTINA,
    ) {
    }

    public function jeVyplnena(): bool
    {
        return !RozkladSymbolu::jePrazdny($this->predmet) && !RozkladSymbolu::jePrazdny($this->text);
    }
}
