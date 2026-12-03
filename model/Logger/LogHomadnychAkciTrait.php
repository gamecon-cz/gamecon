<?php

namespace Gamecon\Logger;

use Gamecon\Cas\DateTimeCz;
use Gamecon\Cas\DateTimeImmutableStrict;

trait LogHomadnychAkciTrait
{

    private function zalogujHromadnouAkci(
        string                $skupina,
        string                $akce,
        string|int|float|bool $vysledek,
        \Uzivatel             $provedl,
        \DateTimeInterface    $stalaSeKdy = null,
    )
    {
        dbQuery(<<<SQL
INSERT INTO hromadne_akce_log(skupina, akce, vysledek, provedl, kdy)
VALUES ($0, $1, $2, $3, $4)
SQL,
            [
                0 => $skupina,
                1 => $akce,
                2 => $vysledek,
                3 => $provedl->id(),
                4 => ($stalaSeKdy ?? new \DateTimeImmutable())->format(DateTimeCz::FORMAT_DB),
            ],
        );
    }

    private function posledniHromadnaAkceKdy(string $skupina, string $akce): ?DateTimeImmutableStrict
    {
        $dokoncenoKdy = dbFetchSingle(<<<SQL
SELECT kdy
FROM hromadne_akce_log
WHERE skupina = $0
    AND akce = $1
LIMIT 1
SQL,
            [0 => $skupina, 1 => $akce],
        );
        return $dokoncenoKdy
            ? new DateTimeImmutableStrict($dokoncenoKdy)
            : null;
    }

    /**
     * Na rozdíl od posledniHromadnaAkceKdy() pro akci, která se opakuje pod stejným názvem (třeba ruční aktivace),
     * a jen pro akci, která něco udělala (výsledek je kladné číslo): akce s výsledkem 0 se loguje taky.
     */
    private function posledniUcinnaHromadnaAkceOdKdy(string $skupina, string $akce, \DateTimeInterface $od): ?DateTimeImmutableStrict
    {
        $kdy = dbFetchSingle(<<<'SQL'
SELECT MAX(kdy)
FROM hromadne_akce_log
WHERE skupina = $0
    AND akce = $1
    AND kdy >= $2
    AND CAST(vysledek AS SIGNED) > 0
SQL,
            [0 => $skupina, 1 => $akce, 2 => $od->format(DateTimeCz::FORMAT_DB)],
        );
        return $kdy
            ? new DateTimeImmutableStrict($kdy)
            : null;
    }

}
