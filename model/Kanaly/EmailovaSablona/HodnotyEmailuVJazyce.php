<?php

declare(strict_types=1);

namespace Gamecon\Kanaly\EmailovaSablona;

use Gamecon\Aktivita\Aktivita;
use Gamecon\Cas\DatumVJazyce;
use Gamecon\Cas\DateTimeCz;
use Gamecon\Jazyk\Jazyk;
use Gamecon\Jazyk\Preklad;

/**
 * Values of template variables that more e-mails share, written in the language of the e-mail.
 * The Czech form is exactly the one the e-mails had before they got an English version.
 */
final class HodnotyEmailuVJazyce
{
    /**
     * When the activity takes place: „čtvrtek 10–14“, „Thursday 10:00–14:00“.
     */
    public static function terminAktivity(Aktivita $aktivita, Jazyk $jazyk): string
    {
        if ($jazyk === Jazyk::CESTINA) {
            return $aktivita->denCasSkutecny();
        }
        $zacatek = $aktivita->denSkutecny();
        $konec   = $aktivita->konec();
        if ($zacatek === null || $konec === null) {
            return '';
        }

        return Preklad::t('aktivity.termin', ['zacatek' => $zacatek, 'konec' => $konec], $jazyk);
    }

    /**
     * Day of the week and time: „čtvrtek 9:00“, „Thursday 09:00“.
     */
    public static function denACas(\DateTimeInterface $kdy, Jazyk $jazyk): string
    {
        if ($jazyk === Jazyk::CESTINA) {
            return DateTimeCz::createFromInterface($kdy)->format('l G:i');
        }

        return DatumVJazyce::denVTydnu($kdy, $jazyk) . ' ' . DateTimeCz::createFromInterface($kdy)->format('H:i');
    }
}
