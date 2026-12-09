<?php

declare(strict_types=1);

namespace Gamecon\Aktivita;

use Gamecon\Jazyk\AktualniJazyk;
use Gamecon\Jazyk\Jazyk;

/**
 * Šéf sekce (linie) z hlavičky linie: tabulka akce_typy_hlavicky, admin Web → Hlavičky linií. Jediné místo, odkud ho
 * bere hlavička stránky linie (web/moduly/aktivity.php) i upozornění na věk, e-mail a report o mladším účastníkovi.
 * Linie bez vyplněného e-mailu v hlavičce má šéfa programu na info@gamecon.cz. Sekci má hlavička i anglicky (`sekce_en`)
 * pro stránku linie pod `/en/`.
 */
class KontaktSefaLinie
{
    /**
     * Hlavičky všech linií, načtené jedním dotazem při prvním dotazu v požadavku: upozornění na věk se v programu
     * počítá u každé aktivity. Hlavička se mění v jiném požadavku (admin Web → Hlavičky linií).
     *
     * @var array<int, array{sekce: string|null, sekce_en: string|null, jmeno: string|null, email: string|null}>|null
     */
    private static ?array $hlavickyPodleTypu = null;

    public static function zTypu(int $idTypu): self
    {
        if (self::$hlavickyPodleTypu === null) {
            self::$hlavickyPodleTypu = [];
            foreach (dbFetchAll(<<<'SQL'
                SELECT id_typu, sekce, sekce_en, jmeno, email FROM akce_typy_hlavicky
                SQL) as $hlavicka) {
                self::$hlavickyPodleTypu[(int) $hlavicka['id_typu']] = $hlavicka;
            }
        }
        $hlavicka = self::$hlavickyPodleTypu[$idTypu] ?? [];

        return new self(
            sekce: $hlavicka['sekce'] ?? null,
            sekceEn: $hlavicka['sekce_en'] ?? null,
            jmeno: $hlavicka['jmeno'] ?? null,
            email: $hlavicka['email'] ?? null,
        );
    }

    /**
     * Zapomene hlavičky načtené v tomto požadavku, pro proces, který obslouží víc požadavků (testy, AbstractTestDb).
     * Kdo hlavičku v témže požadavku změní a pak čte, volá ji také.
     */
    public static function smazCache(): void
    {
        self::$hlavickyPodleTypu = null;
    }

    private readonly ?string $sekce;
    private readonly ?string $sekceEn;
    private readonly ?string $jmeno;
    private readonly ?string $email;

    /**
     * Hodnoty z hlavičky linie, prázdné jako null.
     */
    private function __construct(?string $sekce, ?string $sekceEn, ?string $jmeno, ?string $email)
    {
        $this->sekce   = self::neprazdne($sekce);
        $this->sekceEn = self::neprazdne($sekceEn);
        $this->jmeno   = self::neprazdne($jmeno);
        $this->email   = self::neprazdne($email);
    }

    private static function neprazdne(?string $hodnota): ?string
    {
        $hodnota = trim((string) $hodnota);

        return $hodnota !== ''
            ? $hodnota
            : null;
    }

    /**
     * Sekce, jak je v hlavičce linie („šéfka Larpů“), null když ji hlavička nemá.
     */
    public function getSekce(): ?string
    {
        return $this->sekce;
    }

    /**
     * Sekce pro čtenáře stránky linie, v jazyce stránky (nebo v předaném); bez anglického textu česky, bez sekce null.
     */
    public function getSekceVJazyce(?Jazyk $jazyk = null): ?string
    {
        if (($jazyk ?? AktualniJazyk::jazyk()) === Jazyk::ANGLICTINA && $this->sekceEn !== null) {
            return $this->sekceEn;
        }

        return $this->sekce;
    }

    /**
     * Jméno šéfa sekce, jak je v hlavičce linie, null když ho hlavička nemá.
     */
    public function getJmeno(): ?string
    {
        return $this->jmeno;
    }

    /**
     * E-mail šéfa sekce, bez e-mailu v hlavičce šéf programu.
     */
    public function getEmail(): string
    {
        return $this->email ?? Aktivita::KONTAKT_NA_SEFA_PROGRAMU;
    }

    /**
     * Kdo to je, malým písmenem jako podmět věty („šéfka Larpů se to ale dozví“).
     * Sekce je v hlavičce volný text, do věty proto jde, jen když je to role („šéf …“, „šéfka …“). Jinak („Larpy“,
     * „LKD tým“) obecně „šéf sekce“. Bez e-mailu v hlavičce píše šéf programu, i když hlavička sekci má.
     * V jazyce stránky (nebo v předaném), mimo web (admin, cron) tedy česky. Anglicky se členem („the head of RPG
     * will be notified“) a jen z anglického textu hlavičky (`sekce_en`, „head of …“): česká sekce by do anglické
     * věty nepatřila, bez anglického textu je to obecně „the head of the section“.
     */
    public function getKdo(?Jazyk $jazyk = null): string
    {
        $jazyk ??= AktualniJazyk::jazyk();
        if ($this->email === null) {
            return \t('aktivity.upozorneni_na_vek.sef_programu', [], $jazyk);
        }
        if ($jazyk === Jazyk::ANGLICTINA) {
            return $this->sekceEn !== null && preg_match('~^head of\b~i', $this->sekceEn)
                ? 'the ' . lcfirst($this->sekceEn)
                : \t('aktivity.upozorneni_na_vek.sef_sekce', [], $jazyk);
        }
        if ($this->sekce !== null && preg_match('~^šéf~iu', $this->sekce)) {
            // v hlavičce „šéfka Larpů“ i „Šéf D&D/JaD turnaje“, ve větě je uprostřed
            return mb_lcfirst($this->sekce);
        }

        return \t('aktivity.upozorneni_na_vek.sef_sekce', [], $jazyk);
    }
}
