<?php

declare(strict_types=1);

namespace Gamecon\Kanaly\EmailovaSablona;

use Gamecon\Jazyk\Jazyk;
use Gamecon\Kanaly\EmailovaSablona\SqlStruktura\EmailovaSablonaSqlStruktura as Sql;

class EmailovaSablonaRepository
{
    /** @var array<string, array<string, UlozenaEmailovaSablona>>|null by the language code, then by the value of the code */
    private ?array $podleJazykaAKodu = null;

    public function dej(KodEmailoveSablonyEnum $kod, Jazyk $jazyk = Jazyk::CESTINA): ?UlozenaEmailovaSablona
    {
        return $this->vsechny($jazyk)[$kod->value] ?? null;
    }

    /**
     * Cached because of bulk sending: the subject and text and all e-mails of one run
     * must come from the same wording, even if somebody changes it meanwhile.
     * A row with a code or language this version does not know (left by a newer one) is skipped.
     *
     * @return array<string, UlozenaEmailovaSablona> wordings in the language, by the value of the code
     */
    public function vsechny(Jazyk $jazyk = Jazyk::CESTINA): array
    {
        return $this->nactiVsechny()[$jazyk->value] ?? [];
    }

    /**
     * @return array<string, array<string, UlozenaEmailovaSablona>>
     */
    private function nactiVsechny(): array
    {
        if ($this->podleJazykaAKodu !== null) {
            return $this->podleJazykaAKodu;
        }

        $radky = dbFetchAll(<<<'SQL'
SELECT kod, jazyk, predmet, text, zmenil, zmeneno_kdy
FROM emailova_sablona
ORDER BY kod, jazyk
SQL,
        );

        $this->podleJazykaAKodu = [];
        foreach ($radky as $radek) {
            $kod   = KodEmailoveSablonyEnum::tryFrom((string)$radek[Sql::KOD]);
            $jazyk = Jazyk::tryFrom((string)$radek[Sql::JAZYK]);
            if ($kod === null || $jazyk === null) {
                continue;
            }
            $this->podleJazykaAKodu[$jazyk->value][$kod->value] = new UlozenaEmailovaSablona(
                kod: $kod,
                predmet: (string)$radek[Sql::PREDMET],
                text: (string)$radek[Sql::TEXT],
                zmenil: $radek[Sql::ZMENIL] !== null
                    ? (int)$radek[Sql::ZMENIL]
                    : null,
                zmenenoKdy: $radek[Sql::ZMENENO_KDY] !== null
                    ? new \DateTimeImmutable($radek[Sql::ZMENENO_KDY])
                    : null,
                jazyk: $jazyk,
            );
        }

        return $this->podleJazykaAKodu;
    }

    /**
     * The subject and text as they are stored: trimmed, with Unix line ends.
     *
     * @see ZkusebniEmail::odesli() which sends the text as it would be saved
     * @return array{0: string, 1: string} subject, text
     */
    public function normalizuj(string $predmet, string $text): array
    {
        return [trim($predmet), trim(str_replace("\r\n", "\n", $text))];
    }

    /**
     * Rejects a blank template here as well, so no caller other than the form
     * (which catches it earlier) can save one. A wording in a language the e-mail
     * does not have (English of an e-mail to the team) is rejected too.
     */
    public function uloz(
        KodEmailoveSablonyEnum $kod,
        string                 $predmet,
        string                 $text,
        int                    $zmenil,
        Jazyk                  $jazyk = Jazyk::CESTINA,
    ): void {
        [$predmet, $text] = $this->normalizuj($predmet, $text);
        if (RozkladSymbolu::jePrazdny($predmet) || RozkladSymbolu::jePrazdny($text)) {
            throw new \InvalidArgumentException("Šablona e-mailu '{$kod->value}' nesmí mít prázdný předmět ani text.");
        }
        if ($jazyk !== Jazyk::CESTINA && !EmailoveSablonyKatalog::dej($kod)->maVerziV($jazyk)) {
            throw new \InvalidArgumentException("E-mail '{$kod->value}' nemá verzi v jazyce '{$jazyk->value}'.");
        }

        $ulozena = $this->dej($kod, $jazyk);
        if ($jazyk === Jazyk::CESTINA && $ulozena?->predmet === $predmet && $ulozena->text === $text) {
            // Uložení beze změny textu není změna: jinak by se přepsalo, kdo znění změnil, s ním čas změny,
            // a překlady by vypadaly starší než české znění (@see StavPrekladuEmailu).
            return;
        }

        dbQuery(<<<'SQL'
INSERT INTO emailova_sablona(kod, jazyk, predmet, text, zmenil)
VALUES ($0, $1, $2, $3, $4)
ON DUPLICATE KEY UPDATE predmet = VALUES(predmet), text = VALUES(text), zmenil = VALUES(zmenil)
SQL,
            [
                0 => $kod->value,
                1 => $jazyk->value,
                2 => $predmet,
                3 => $text,
                4 => $zmenil,
            ],
        );

        if ($jazyk !== Jazyk::CESTINA) {
            // Uložení překladu beze změny textu řádek nezmění a čas změny by zůstal starý. Kdo ale překlad po změně
            // českého znění zkontroloval a uložil, tím říká, že sedí (@see StavPrekladuEmailu).
            dbQuery(<<<'SQL'
UPDATE emailova_sablona SET zmeneno_kdy = CURRENT_TIMESTAMP WHERE kod = $0 AND jazyk = $1
SQL,
                [0 => $kod->value, 1 => $jazyk->value],
            );
        }

        $this->podleJazykaAKodu = null;
    }

    /**
     * Removes the wording in a language other than Czech, so the e-mail goes out in Czech again.
     * The Czech wording is required and cannot be removed.
     */
    public function smaz(KodEmailoveSablonyEnum $kod, Jazyk $jazyk): void
    {
        if ($jazyk === Jazyk::CESTINA) {
            throw new \InvalidArgumentException("České znění e-mailu '{$kod->value}' je povinné, smazat nejde.");
        }

        dbQuery(<<<'SQL'
DELETE FROM emailova_sablona WHERE kod = $0 AND jazyk = $1
SQL,
            [0 => $kod->value, 1 => $jazyk->value],
        );

        $this->podleJazykaAKodu = null;
    }
}
