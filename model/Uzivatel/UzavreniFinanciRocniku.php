<?php

declare(strict_types=1);

namespace Gamecon\Uzivatel;

/**
 * SQL, které při překlápění ročníku uzavře finance uživatele: stav účtu se stane zůstatkem z předchozích ročníků.
 * Generuje ho admin modul dev/update-zustatku.php, provádí se ručně, viz PREKLOPENI_ROCNIKU_NAVOD.md.
 */
class UzavreniFinanciRocniku
{
    public function sestavUpdateUzivatele(\Uzivatel $uzivatel): string
    {
        $finance = $uzivatel->finance();
        // s haléři a s tečkou, sloupec zustatek je DECIMAL(10, 2)
        $zustatek        = Finance::formatujCastkuProSql($finance->stav());
        $puvodniZustatek = Finance::formatujCastkuProSql($finance->zustatekZPredchozichRocniku());
        $idUzivatele     = (int) $uzivatel->id();

        return <<<SQL
UPDATE uzivatele_hodnoty
SET zustatek={$zustatek} /* původní zůstatek z předchozích ročníků {$puvodniZustatek} */,
    poznamka='',
    ubytovan_s='',
    nechce_ubytovani=0,
    infopult_poznamka='',
    pomoc_typ='',
    pomoc_vice='',
    op=''
WHERE id_uzivatele={$idUzivatele};
SQL;
    }
}
