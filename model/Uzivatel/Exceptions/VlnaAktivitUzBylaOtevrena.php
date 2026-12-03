<?php

declare(strict_types=1);

namespace Gamecon\Uzivatel\Exceptions;

/**
 * Hromadné odhlášení naplánované před vlnou aktivit se nesmí pustit, když už je vlna otevřená:
 * odhlásilo by i přihlášky, které si účastníci právě ve vlně udělali (Trello 1464).
 */
class VlnaAktivitUzBylaOtevrena extends NevhodnyCasProHromadneOdhlasovani
{

}
