<?php

declare(strict_types=1);

use Gamecon\Uzivatel\KontrolaVolnePrezdivky;

header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');

    return;
}

/**
 * Jestli je přezdívka volná, na co se ptá formulář registrace a úpravy údajů při psaní.
 * GET ?prezdivka=…, odpověď {"stav": "volna"|"zabrana"|"neplatna"|"omezeno", "hlaska": string|null};
 * hláška jen u neplatné přezdívky, texty k ostatním stavům má formulář. Při překročení limitu
 * dotazů z jedné sítě 429. Pravidla a limit v {@see KontrolaVolnePrezdivky}.
 *
 * @var Uzivatel|null $u
 */
$vysledek = (new KontrolaVolnePrezdivky())->zkontroluj(
    is_string($_GET['prezdivka'] ?? null)
        ? $_GET['prezdivka']
        : '',
    $u,
    (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
);

http_response_code($vysledek['httpKod']);
header('Content-Type: application/json');
echo json_encode(
    [
        'stav'   => $vysledek['stav'],
        'hlaska' => $vysledek['hlaska'],
    ],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
);
