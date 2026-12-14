<?php

declare(strict_types=1);

namespace Gamecon\Web;

use Gamecon\Jazyk\Jazyk;
use Gamecon\Jazyk\StavPrekladu;
use Gamecon\Kanaly\EmailovaSablona\EmailovaSablonaDefinice;
use Gamecon\Kanaly\EmailovaSablona\EmailovaSablonaRepository;
use Gamecon\Kanaly\EmailovaSablona\EmailoveSablonyKatalog;
use Gamecon\Kanaly\EmailovaSablona\StavPrekladuEmailu;

/**
 * Co na anglickém webu chybí nebo zastaralo, pro stránku Web → Překlady v adminu: stránky, e-maily a krátké texty
 * (štítky, linie, hlavičky linií). Aktuální překlady nevypisuje.
 */
final class PrehledPrekladu
{
    public function __construct(
        private readonly StavPrekladuStranek       $stavPrekladuStranek,
        private readonly EmailovaSablonaRepository $emailovaSablonaRepository,
    ) {
    }

    /**
     * Stránky s anglickou verzí k řešení, bez těch, které se nepřekládají (@see StavPrekladuStranek::isKPrekladu()).
     *
     * @return list<\Stranka> seřazené podle adresy
     */
    public function getStranky(StavPrekladu $stav): array
    {
        return array_values(array_filter(
            \Stranka::zVsech(),
            fn(\Stranka $stranka) => StavPrekladuStranek::isKPrekladu($stranka)
                && $this->stavPrekladuStranek->getStav($stranka) === $stav,
        ));
    }

    /**
     * E-maily, které mají mít anglické znění (jdou účastníkům).
     *
     * @return list<EmailovaSablonaDefinice>
     */
    public function getEmaily(StavPrekladu $stav): array
    {
        $ceske    = $this->emailovaSablonaRepository->vsechny();
        $anglicke = $this->emailovaSablonaRepository->vsechny(Jazyk::ANGLICTINA);

        return array_values(array_filter(
            EmailoveSablonyKatalog::vsechny(),
            static fn(EmailovaSablonaDefinice $definice) => $definice->maAnglickouVerzi
                && StavPrekladuEmailu::getStav(
                    $ceske[$definice->kod->value] ?? null,
                    $anglicke[$definice->kod->value] ?? null,
                ) === $stav,
        ));
    }

    /**
     * Krátké texty bez anglické verze. U nich se zastarání nehlídá, jsou to názvy o pár slovech. Linie jen ty z menu
     * webu, interní (brigádnické, organizační) návštěvník nevidí.
     *
     * @return array{stitky: list<string>, kategorieStitku: list<string>, linie: list<string>, hlavickyLinii: list<string>}
     */
    public function getChybejiciKratkeTexty(): array
    {
        return [
            'stitky'          => dbOneArray(<<<'SQL'
SELECT nazev FROM sjednocene_tagy WHERE TRIM(COALESCE(nazev_en, '')) = '' ORDER BY nazev
SQL,
            ),
            'kategorieStitku' => dbOneArray(<<<'SQL'
SELECT nazev FROM kategorie_sjednocenych_tagu WHERE TRIM(COALESCE(nazev_en, '')) = '' ORDER BY nazev
SQL,
            ),
            'linie'           => dbOneArray(<<<'SQL'
SELECT typ_1pmn
FROM akce_typy
WHERE zobrazit_v_menu = 1
  AND (TRIM(COALESCE(typ_1pmn_en, '')) = ''
    OR TRIM(COALESCE(typ_1p_en, '')) = ''
    OR (TRIM(popis_kratky) != '' AND TRIM(COALESCE(popis_kratky_en, '')) = ''))
ORDER BY typ_1pmn
SQL,
            ),
            'hlavickyLinii'   => dbOneArray(<<<'SQL'
SELECT akce_typy.typ_1pmn
FROM akce_typy_hlavicky
JOIN akce_typy ON akce_typy.id_typu = akce_typy_hlavicky.id_typu
WHERE TRIM(COALESCE(akce_typy_hlavicky.sekce, '')) != ''
  AND TRIM(COALESCE(akce_typy_hlavicky.sekce_en, '')) = ''
ORDER BY akce_typy.typ_1pmn
SQL,
            ),
        ];
    }
}
