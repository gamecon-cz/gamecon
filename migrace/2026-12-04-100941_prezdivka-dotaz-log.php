<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// Dotazy na volnou přezdívku z formuláře registrace a úpravy údajů (web/moduly/api/prezdivkaVolna.php):
// kdy a z jaké IP. Počítá se z nich limit, aby nešlo hromadně zjišťovat, jaké přezdívky existují
// (Gamecon\Uzivatel\KontrolaVolnePrezdivky). Na nic jiného nejsou, proto řádky starší než den
// maže každý přijatý dotaz (mimo sezónu, kdy se nikdo neregistruje, tedy zůstanou až do dalšího dotazu).
// - ip: text kvůli IPv6 (nejvýš 45 znaků).
// - ip_rozsah: rozsah, po kterém se limit počítá, stejný výraz jako v obnova_hesla_log
//   (2026-11-06-110407): IPv4 sama za sebe, IPv4 zapsaná jako IPv6 jako ta IPv4, jiná IPv6 celá síť /64.
$this->q(<<<'SQL'
CREATE TABLE IF NOT EXISTS prezdivka_dotaz_log
(
    id        BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    kdy       TIMESTAMP           NOT NULL DEFAULT current_timestamp(),
    ip        VARCHAR(45)         NOT NULL,
    ip_rozsah VARCHAR(45) AS (
        CASE
            WHEN NOT IS_IPV6(ip) THEN ip
            WHEN IS_IPV4_MAPPED(INET6_ATON(ip)) THEN INET6_NTOA(SUBSTRING(INET6_ATON(ip), 13))
            ELSE INET6_NTOA(CONCAT(LEFT(INET6_ATON(ip), 8), UNHEX('0000000000000000')))
        END
    ) STORED,
    PRIMARY KEY (id),
    KEY ip_rozsah_kdy (ip_rozsah, kdy),
    KEY kdy (kdy)
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4
  COLLATE = utf8mb4_czech_ci
SQL,
);
