<?php

declare(strict_types=1);

namespace Gamecon\Uzivatel;

use Gamecon\Aktivita\TypAktivity;
use Gamecon\Jazyk\Jazyk;
use Gamecon\Uzivatel\SqlStruktura\MedailonekSqlStruktura as MedailonekSql;

/**
 * Text medailonku, který vypravěč napsal v Nastavení na webu a který na web pustí až organizátor (záměr: texty mají
 * držet jednotnou formu). Fotka schválení nepotřebuje. Organizátor, který medailonek upraví v adminu (Aktivity →
 * Medailonky), ho zveřejní rovnou.
 *
 * Řádek je jeden na uživatele a po schválení zůstane, ať vypravěč v Nastavení vidí, že je text schválený. Nový text
 * ho přepíše a čeká znovu. Jen text „o sobě“ (@see TextOSobe), oba jazyky v jednom řádku. Profil Pána jeskyně
 * (`medailonky.drd`) je z Mistrovství v DrD, které skončilo v roce 2025, a upravuje ho jen organizátor v adminu.
 *
 * Řádek drží jen jazyk, který vypravěč změnil; sloupec jazyka, který nechal, jak je na webu, je NULL (prázdný řetězec
 * je smazaný text, tedy změna). Schválení zapíše jen změněné jazyky: kdyby zapsalo i kopii druhého textu z doby
 * odeslání, vrátilo by úpravu, kterou v něm mezitím udělal organizátor v adminu.
 */
final class MedailonekKeSchvaleni
{
    public const string TABULKA = 'medailonky_ke_schvaleni';

    private function __construct(
        public readonly int $idUzivatele,
        /** texty, jaké budou na webu po schválení: jazyk, který vypravěč neměnil, je ten zveřejněný */
        public readonly TextOSobe $text,
        /** @var list<Jazyk> jazyky, které vypravěč změnil */
        private readonly array $zmeneneJazyky,
        public readonly \DateTimeImmutable $odeslano,
        public readonly ?\DateTimeImmutable $schvaleno,
    ) {
    }

    public static function zUzivatele(int $idUzivatele): ?self
    {
        $radek = dbOneLine(<<<'SQL'
SELECT medailonky_ke_schvaleni.id_uzivatele,
       medailonky_ke_schvaleni.o_sobe,
       medailonky_ke_schvaleni.o_sobe_en,
       medailonky_ke_schvaleni.odeslano,
       medailonky_ke_schvaleni.schvaleno,
       medailonky.o_sobe AS zverejneny_o_sobe,
       medailonky.o_sobe_en AS zverejneny_o_sobe_en
FROM medailonky_ke_schvaleni
JOIN medailonky ON medailonky.id_uzivatele = medailonky_ke_schvaleni.id_uzivatele
WHERE medailonky_ke_schvaleni.id_uzivatele = $0
SQL,
            [
                0 => $idUzivatele,
            ],
        );

        return $radek
            ? self::zRadku($radek)
            : null;
    }

    /**
     * @return list<self> texty, které čekají na schválení, od nejdéle čekajícího
     */
    public static function cekajici(): array
    {
        $radky = dbFetchAll(<<<'SQL'
SELECT medailonky_ke_schvaleni.id_uzivatele,
       medailonky_ke_schvaleni.o_sobe,
       medailonky_ke_schvaleni.o_sobe_en,
       medailonky_ke_schvaleni.odeslano,
       medailonky_ke_schvaleni.schvaleno,
       medailonky.o_sobe AS zverejneny_o_sobe,
       medailonky.o_sobe_en AS zverejneny_o_sobe_en
FROM medailonky_ke_schvaleni
JOIN medailonky ON medailonky.id_uzivatele = medailonky_ke_schvaleni.id_uzivatele
WHERE medailonky_ke_schvaleni.schvaleno IS NULL
ORDER BY medailonky_ke_schvaleni.odeslano, medailonky_ke_schvaleni.id_uzivatele
SQL,
        );

        return array_map(self::zRadku(...), $radky);
    }

    /**
     * Linie (typy aktivit), ve kterých vypravěči letos vedou netechnickou aktivitu, v jakémkoli stavu, i v přípravě:
     * podle nich se ve schvalování filtruje. Kdo vede ve dvou liniích, je v obou.
     *
     * @param list<int> $idUzivatelu
     *
     * @return array<int, list<int>> id uživatele => id typů aktivit, jen ti, kdo nějakou vedou
     */
    public static function linieVypravecu(array $idUzivatelu, int $rocnik): array
    {
        $linie = [];
        foreach (dbFetchAll(<<<'SQL'
SELECT DISTINCT akce_organizatori.id_uzivatele, akce_seznam.typ
FROM akce_organizatori
JOIN akce_seznam ON akce_seznam.id_akce = akce_organizatori.id_akce
WHERE akce_organizatori.id_uzivatele IN ($0)
  AND akce_seznam.rok = $1
  AND akce_seznam.typ NOT IN ($2)
ORDER BY akce_organizatori.id_uzivatele, akce_seznam.typ
SQL,
            [
                0 => $idUzivatelu,
                1 => $rocnik,
                2 => TypAktivity::interniTypy(),
            ],
        ) as $radek) {
            $linie[(int) $radek['id_uzivatele']][] = (int) $radek['typ'];
        }

        return $linie;
    }

    /**
     * Pošle texty z Nastavení ke schválení. Čeká jen jazyk, který se od zveřejněného liší (@see isZmeneny()); texty
     * stejné jako zveřejněné se neschvalují a čekání se zruší (vypravěč se vrátil ke zveřejněným textům). Stejné texty,
     * jaké už čekají, čekají dál od původního času.
     *
     * @return bool jestli teď něco čeká na schválení
     */
    public static function odesli(int $idUzivatele, TextOSobe $text): bool
    {
        // kdo medailonek nemá, má zveřejněné prázdné texty
        $radekZverejneneho = dbOneLine(<<<'SQL'
SELECT o_sobe, o_sobe_en FROM medailonky WHERE id_uzivatele = $0
SQL,
            [
                0 => $idUzivatele,
            ],
        );
        $zverejneny = new TextOSobe($radekZverejneneho['o_sobe'] ?? null, $radekZverejneneho['o_sobe_en'] ?? null);
        // zveřejněný text z adminu má konce řádků \r\n, z Nastavení přijde sjednocený
        if ($zverejneny->isStejnyJako($text)) {
            dbQuery(<<<'SQL'
DELETE FROM medailonky_ke_schvaleni WHERE id_uzivatele = $0 AND schvaleno IS NULL
SQL,
                [
                    0 => $idUzivatele,
                ],
            );

            return false;
        }
        $cekajici = self::zUzivatele($idUzivatele);
        // poslaný znovu (dvojklik, odeslání beze změny): nový čas odeslání by organizátorovi, který text má otevřený,
        // schválení odmítl, jako by vypravěč poslal jiný text, a vypravěč by spadl na konec fronty
        if ($cekajici?->isCekajici() && $cekajici->text->isStejnyJako($text)) {
            return true;
        }
        // řádek medailonku (a s ním stránku /<id>) zakládá až text, který opravdu jde ke schválení, ne odeslání
        // prázdného pole
        dbInsertIgnore(MedailonekSql::MEDAILONKY_TABULKA, [
            MedailonekSql::ID_UZIVATELE => $idUzivatele,
            MedailonekSql::O_SOBE       => '',
            MedailonekSql::DRD          => '',
        ]);
        // jazyk, který vypravěč nechal, jak je na webu, se neukládá (NULL): schválení ho pak nepřepíše
        $zmeneny = static function (Jazyk $jazyk) use ($text, $zverejneny): ?string {
            $novy = self::normalizujText($text->getMarkdown($jazyk));

            return $novy === self::normalizujText($zverejneny->getMarkdown($jazyk))
                ? null
                : $novy;
        };
        dbQuery(<<<'SQL'
INSERT INTO medailonky_ke_schvaleni (id_uzivatele, o_sobe, o_sobe_en, odeslano, schvaleno, id_schvalil)
VALUES ($0, $1, $2, NOW(6), NULL, NULL)
ON DUPLICATE KEY UPDATE
    o_sobe = VALUES(o_sobe),
    o_sobe_en = VALUES(o_sobe_en),
    odeslano = VALUES(odeslano),
    schvaleno = NULL,
    id_schvalil = NULL
SQL,
            [
                0 => $idUzivatele,
                1 => $zmeneny(Jazyk::CESTINA),
                2 => $zmeneny(Jazyk::ANGLICTINA),
            ],
        );

        return true;
    }

    /**
     * Zveřejní texty, které čekají na schválení, případně v podobě upravené organizátorem. Jen jazyky, které vypravěč
     * změnil (@see isZmeneny()); text druhého jazyka z $text se nepoužije a na webu zůstane, jak je, i když ho mezitím
     * upravil organizátor v adminu.
     *
     * @param string $odeslano kdy vypravěč poslal text, který organizátor viděl (@see getOdeslanoProFormular()):
     *                         kdyby mezitím poslal nový, schválil by se text, který nikdo nečetl
     *
     * @throws MedailonekKeSchvaleniException když text už není ke schválení nebo vypravěč mezitím poslal nový
     */
    public static function schval(int $idUzivatele, TextOSobe $text, string $odeslano, int $idSchvalil): void
    {
        dbBegin();
        try {
            $schvaleno = dbAffectedOrNumRows(dbQuery(<<<'SQL'
UPDATE medailonky_ke_schvaleni
SET schvaleno = NOW(), id_schvalil = $1
WHERE id_uzivatele = $0
  AND schvaleno IS NULL
  AND odeslano = $2
SQL,
                [
                    0 => $idUzivatele,
                    1 => $idSchvalil,
                    2 => $odeslano,
                ],
            ));
            if ($schvaleno !== 1) {
                throw new MedailonekKeSchvaleniException(
                    self::zUzivatele($idUzivatele)?->isCekajici()
                        ? 'Vypravěč mezitím poslal nový text, zkontroluj ho prosím znovu.'
                        : 'Text už je schválený, nebo ho vypravěč stáhl.',
                );
            }
            // řádek ke schválení je od UPDATE výše zamčený, změněné jazyky se pod rukama nezmění
            dbQuery(<<<'SQL'
UPDATE medailonky
JOIN medailonky_ke_schvaleni ON medailonky_ke_schvaleni.id_uzivatele = medailonky.id_uzivatele
SET medailonky.o_sobe = IF(medailonky_ke_schvaleni.o_sobe IS NULL, medailonky.o_sobe, $1),
    medailonky.o_sobe_en = IF(medailonky_ke_schvaleni.o_sobe_en IS NULL, medailonky.o_sobe_en, $2)
WHERE medailonky.id_uzivatele = $0
SQL,
                [
                    0 => $idUzivatele,
                    1 => self::normalizujText($text->cesky),
                    2 => self::normalizujText($text->anglicky),
                ],
            );
            dbCommit();
        } catch (\Throwable $chyba) {
            dbRollback();
            throw $chyba;
        }
    }

    /**
     * Text tak, jak se porovnává a ukládá: konce řádků \n (textarea posílá \r\n, admin ho tak i ukládá), bez mezer
     * na okrajích a bez neplatného UTF-8
     */
    public static function normalizujText(string $text): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", mb_scrub($text, 'UTF-8')));
    }

    public function isCekajici(): bool
    {
        return $this->schvaleno === null;
    }

    /**
     * Jestli vypravěč text v tomhle jazyce změnil (i smazal). Jen takový schválení zapíše na web.
     */
    public function isZmeneny(Jazyk $jazyk): bool
    {
        return in_array($jazyk, $this->zmeneneJazyky, true);
    }

    /**
     * Čas odeslání tak, jak ho formulář schválení pošle zpět, @see schval()
     */
    public function getOdeslanoProFormular(): string
    {
        return $this->odeslano->format('Y-m-d H:i:s.u');
    }

    /**
     * @param array<string, string|null> $radek
     */
    private static function zRadku(array $radek): self
    {
        $zmeneneJazyky = [];
        if ($radek['o_sobe'] !== null) {
            $zmeneneJazyky[] = Jazyk::CESTINA;
        }
        if ($radek['o_sobe_en'] !== null) {
            $zmeneneJazyky[] = Jazyk::ANGLICTINA;
        }

        return new self(
            (int) $radek['id_uzivatele'],
            new TextOSobe(
                $radek['o_sobe'] ?? $radek['zverejneny_o_sobe'],
                $radek['o_sobe_en'] ?? $radek['zverejneny_o_sobe_en'],
            ),
            $zmeneneJazyky,
            new \DateTimeImmutable((string) $radek['odeslano']),
            $radek['schvaleno'] !== null
                ? new \DateTimeImmutable($radek['schvaleno'])
                : null,
        );
    }
}
