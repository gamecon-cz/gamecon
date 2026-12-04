<?php

declare(strict_types=1);

use Gamecon\Pravo;

/** @var Godric\DbMigrations\Migration $this */

// Push notifications from the admin may be sent by every organiser, not only developers: the right goes to the roles
// with the organiser title, as with Bingo. All of them are permanent roles, yearly roles are not involved.
$idPrava = Pravo::ADMINISTRACE_PUSH_NOTIFIKACE;
$titulOrganizator = Pravo::TITUL_ORGANIZATOR;
$this->q(<<<SQL
INSERT IGNORE INTO prava_role (id_role, id_prava)
SELECT prava_role.id_role, {$idPrava}
FROM prava_role
WHERE prava_role.id_prava = {$titulOrganizator}
SQL,
);
