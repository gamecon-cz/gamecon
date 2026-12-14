<?php

declare(strict_types=1);

namespace Gamecon\Web;

use Gamecon\Jazyk\Jazyk;
use Gamecon\Jazyk\StavPrekladu;

/**
 * Hlídá, jestli anglický obsah stránky z adminu (`stranky.obsah_en`) ještě patří k českému. U stránky si pamatuje
 * otisk českého textu z chvíle, kdy někdo anglický text změnil nebo potvrdil, že pořád sedí
 * (`stranky_stav_prekladu`). Liší-li se otisk od dnešního českého textu, je anglická verze zastaralá, ať český
 * text změnil editor v adminu, nebo migrace.
 */
final class StavPrekladuStranek
{
    /** @var array<int, array{otisk: string, potvrzenoKdy: string, potvrdil: ?int}>|null */
    private ?array $zaznamy = null;

    /** Otisk textu bez ohledu na konce řádků (formulář adminu ukládá \r\n) a okrajové mezery */
    public static function otisk(string $text): string
    {
        return hash('sha256', self::normalizuj($text));
    }

    private static function normalizuj(string $text): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $text));
    }

    public function getStav(\Stranka $stranka): StavPrekladu
    {
        if (!$stranka->isPrelozena()) {
            return StavPrekladu::CHYBI;
        }
        $zaznam = $this->getZaznamy()[(int)$stranka->id()] ?? null;

        return $zaznam !== null && $zaznam['otisk'] === self::otisk($stranka->getObsah(Jazyk::CESTINA))
            ? StavPrekladu::AKTUALNI
            : StavPrekladu::ZASTARALY;
    }

    /** Kdy byl anglický text naposledy změněn nebo potvrzen, null když to u stránky nevíme */
    public function getPotvrzenoKdy(\Stranka $stranka): ?\DateTimeImmutable
    {
        $zaznam = $this->getZaznamy()[(int)$stranka->id()] ?? null;

        return $zaznam !== null
            ? new \DateTimeImmutable($zaznam['potvrzenoKdy'])
            : null;
    }

    /**
     * Volá se po uložení stránky v adminu. Změněný anglický text se bere jako srovnaný s tím, co je teď česky;
     * když se změnil jen český, otisk zůstane a anglická verze tím zastará.
     *
     * @param string|null $puvodniAnglickyObsah anglický obsah před uložením, null u nové stránky
     */
    public function poUlozeni(?string $puvodniAnglickyObsah, \Stranka $ulozena, int $idUzivatele): void
    {
        if (!$ulozena->isPrelozena()) {
            dbQuery(<<<'SQL'
DELETE FROM stranky_stav_prekladu WHERE id_stranky = $0
SQL,
                [0 => $ulozena->id()],
            );
            $this->zaznamy = null;

            return;
        }
        if (self::normalizuj((string)$puvodniAnglickyObsah) !== self::normalizuj($ulozena->getObsah(Jazyk::ANGLICTINA))) {
            $this->potvrd($ulozena, $idUzivatele);
        }
    }

    /** Anglický obsah odpovídá tomu, co je teď česky */
    public function potvrd(\Stranka $stranka, int $idUzivatele): void
    {
        dbQuery(<<<'SQL'
INSERT INTO stranky_stav_prekladu (id_stranky, otisk_ceskeho_obsahu, potvrzeno_kdy, potvrdil)
VALUES ($0, $1, NOW(), $2)
ON DUPLICATE KEY UPDATE otisk_ceskeho_obsahu = VALUES(otisk_ceskeho_obsahu),
                        potvrzeno_kdy = VALUES(potvrzeno_kdy),
                        potvrdil = VALUES(potvrdil)
SQL,
            [
                0 => $stranka->id(),
                1 => self::otisk($stranka->getObsah(Jazyk::CESTINA)),
                2 => $idUzivatele,
            ],
        );
        $this->zaznamy = null;
    }

    /**
     * Český obsah přepsal stroj, ne editor (převod obrázků na AVIF mění přípony odkazů, stejně i v anglickém obsahu):
     * anglický obsah, který k původnímu textu patřil, patří i k novému. Zastaralý zůstane zastaralý.
     */
    public function poStrojovemPrepisu(int $idStranky, string $puvodniCeskyObsah, string $novyCeskyObsah): void
    {
        dbQuery(<<<'SQL'
UPDATE stranky_stav_prekladu
SET otisk_ceskeho_obsahu = $0, potvrzeno_kdy = potvrzeno_kdy
WHERE id_stranky = $1 AND otisk_ceskeho_obsahu = $2
SQL,
            [0 => self::otisk($novyCeskyObsah), 1 => $idStranky, 2 => self::otisk($puvodniCeskyObsah)],
        );
        $this->zaznamy = null;
    }

    /**
     * Stránka, u které má anglická verze smysl: ne přesměrování (místo textu nese adresu) a ne stará anglická
     * titulka `en`, kterou web už neukazuje.
     */
    public static function isKPrekladu(\Stranka $stranka): bool
    {
        return !$stranka->isRedirect() && $stranka->url() !== \Stranka::URL_ANGLICKE_TITULKY;
    }

    /**
     * @return array<int, array{otisk: string, potvrzenoKdy: string, potvrdil: ?int}>
     */
    private function getZaznamy(): array
    {
        if ($this->zaznamy === null) {
            $this->zaznamy = [];
            $radky         = dbFetchAll(<<<'SQL'
SELECT id_stranky, otisk_ceskeho_obsahu, potvrzeno_kdy, potvrdil FROM stranky_stav_prekladu
SQL,
            );
            foreach ($radky as $radek) {
                $this->zaznamy[(int)$radek['id_stranky']] = [
                    'otisk'        => (string)$radek['otisk_ceskeho_obsahu'],
                    'potvrzenoKdy' => (string)$radek['potvrzeno_kdy'],
                    'potvrdil'     => $radek['potvrdil'] !== null ? (int)$radek['potvrdil'] : null,
                ];
            }
        }

        return $this->zaznamy;
    }
}
