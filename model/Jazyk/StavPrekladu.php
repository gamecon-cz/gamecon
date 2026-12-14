<?php

declare(strict_types=1);

namespace Gamecon\Jazyk;

/**
 * Jak je na tom anglická verze textu vůči české, pro přehledy v adminu.
 */
enum StavPrekladu: string
{
    /** Anglická verze není, web ukazuje češtinu */
    case CHYBI = 'chybi';
    /** Český text se změnil od chvíle, kdy někdo anglický napsal nebo potvrdil */
    case ZASTARALY = 'zastaraly';
    case AKTUALNI = 'aktualni';

    public function getPopisek(): string
    {
        return match ($this) {
            self::CHYBI     => 'chybí',
            self::ZASTARALY => 'zkontrolovat',
            self::AKTUALNI  => 'ano',
        };
    }

    public function getNapoveda(): string
    {
        return match ($this) {
            self::CHYBI     => 'Anglická verze není, na anglickém webu je česky.',
            self::ZASTARALY => 'Český text se změnil později než anglický, anglická verze nejspíš neodpovídá.',
            self::AKTUALNI  => 'Anglická verze odpovídá české.',
        };
    }
}
