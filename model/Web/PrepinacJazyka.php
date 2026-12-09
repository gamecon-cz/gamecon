<?php

declare(strict_types=1);

namespace Gamecon\Web;

use Gamecon\Jazyk\AktualniJazyk;
use Gamecon\Jazyk\Jazyk;
use Gamecon\Jazyk\JazykPozadavku;
use Gamecon\XTemplate\XTemplate;

/**
 * Přepínač jazyka v patičce veřejného webu (blok `index.paticka.jazyk` v index.xtpl).
 *
 * Výchozí jazyk volí web sám podle prohlížeče (JazykPozadavku::getJazykPodleProhlizece()), přepínač je proto
 * jen oprava špatného odhadu a stačí mu místo v patičce.
 */
final class PrepinacJazyka
{
    /**
     * Odkaz na tutéž stránku v ostatních jazycích. Popisek je v cílovém jazyce,
     * aby ho našel i ten, kdo jazyk aktuální stránky neumí.
     */
    public static function parse(XTemplate $sablona, string $blok = 'index.paticka.jazyk'): void
    {
        $jazykPozadavku = JazykPozadavku::aktualni();
        $aktualniJazyk  = AktualniJazyk::jazyk();
        foreach (Jazyk::cases() as $jazyk) {
            if ($jazyk === $aktualniJazyk) {
                continue;
            }
            $sablona->assign([
                'jazykUrl'     => htmlspecialchars(
                    $jazykPozadavku?->urlPrepnuti($jazyk)
                    ?? \urlWebu('', $jazyk),
                ),
                'jazykTitulek' => htmlspecialchars(\t('jazyk.prepnout', [], $jazyk)),
                'jazykKod'     => $jazyk->value,
                'jazykNazev'   => $jazyk->vlastniNazev(),
            ]);
            $sablona->parse($blok);
        }
    }
}
