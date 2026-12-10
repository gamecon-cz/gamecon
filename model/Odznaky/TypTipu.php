<?php

declare(strict_types=1);

namespace Gamecon\Odznaky;

enum TypTipu: string
{
    /** Linie z menu webu, na jejíž aktivitě uživatel ještě nebyl */
    case NOVA_LINIE = 'nova_linie';
    /** Nejbližší stupeň odznaku, na kterém už uživatel pracuje */
    case DALSI_STUPEN = 'dalsi_stupen';
}
