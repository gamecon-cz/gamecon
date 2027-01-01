<?php

declare(strict_types=1);

namespace Gamecon\Tests\web;

use Gamecon\Login\Login;
use Gamecon\Pravo;
use Gamecon\Role\Role;

/**
 * Požadavek, který do adminu poslala stránka odjinud (i ze subdomény), nic nezmění.
 */
class AdminOchranaPredCizimiStrankamiTest extends AbstractTestWeb
{
    use ZadostiDoAdmina;

    private const string CIZI_STRANKA = 'http://neco.preview.localhost/';

    /**
     * @var list<string>
     */
    private array $kUklidu = [];

    // změny dělá Apache jiným spojením, v transakci testu bychom po prvním čtení další neviděli
    protected static function keepTestClassDbChangesInTransaction(): bool
    {
        return false;
    }

    protected static function keepSingleTestMethodDbChangesInTransaction(): bool
    {
        return false;
    }

    protected static function resetDbAfterClass(): bool
    {
        return true;
    }

    public function testPostZCiziStrankyNeprojde(): void
    {
        $relace = $this->prihlas(\Uzivatel::SYSTEM_LOGIN);
        $curl = $this->curl($relace, 'aktivity/mistnosti');
        curl_setopt($curl, CURLOPT_REFERER, self::CIZI_STRANKA);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, [
            'novaMistnost' => '1',
        ]);

        $odpoved = $this->proved($curl);

        self::assertSame(404, $odpoved['kod']);
        self::assertSame('0', (string) dbOneCol("SELECT COUNT(*) FROM lokace WHERE nazev LIKE 'Nová místnost%'"));
    }

    public function testRoliNepridaOdkazZCiziStranky(): void
    {
        $relace = $this->prihlas(\Uzivatel::SYSTEM_LOGIN);
        $this->vyberPracovnihoUzivatele($relace, \Uzivatel::SYSTEM);
        $curl = $this->curl($relace, 'prava?sesad=1');
        curl_setopt($curl, CURLOPT_REFERER, self::CIZI_STRANKA);

        $this->proved($curl);

        self::assertSame('1', (string) dbOneCol('SELECT COUNT(*) FROM uzivatele_role WHERE id_role = 1'));
    }

    public static function provideOdkazyMeniciRole(): iterable
    {
        yield 'seznam práv' => [
            'prava?pracovni_uzivatel=' . \Uzivatel::SYSTEM . '&posad=' . Role::LETOSNI_VYPRAVEC,
            <<<'SQL'
            SELECT COUNT(*) FROM uzivatele_role WHERE id_role = $0 AND id_uzivatele = $1
            SQL,
            [
                0 => Role::LETOSNI_VYPRAVEC,
                1 => \Uzivatel::SYSTEM,
            ],
        ];
        yield 'detail role' => [
            'prava/' . Role::LETOSNI_VYPRAVEC . '?dejPravo=' . Pravo::ZMENA_PRAV,
            <<<'SQL'
            SELECT COUNT(*) FROM prava_role WHERE id_role = $0 AND id_prava = $1
            SQL,
            [
                0 => Role::LETOSNI_VYPRAVEC,
                1 => Pravo::ZMENA_PRAV,
            ],
        ];
    }

    /**
     * Po přihlášení je odkazující stránkou sám admin, odkaz odjinud proto nesmí přihlášením projít.
     *
     * @dataProvider provideOdkazyMeniciRole
     */
    public function testRoliNezmeniOdkazZCiziStrankyAniPoPrihlaseni(string $odkaz, string $dotaz, array $parametry): void
    {
        self::assertSame(0, (int) dbOneCol($dotaz, $parametry));
        $relace = $this->getNovaRelace();
        $curl = $this->curl($relace, $odkaz);
        curl_setopt($curl, CURLOPT_REFERER, self::CIZI_STRANKA);
        curl_setopt($curl, CURLOPT_FOLLOWLOCATION, true);
        $this->proved($curl);
        $adresaPrihlaseni = (string) curl_getinfo($curl, CURLINFO_EFFECTIVE_URL);
        unset($curl);

        // jako prohlížeč: formulář se odešle na adresu, na které stojí, a ta zůstane v Referer i po přesměrování
        $curl = $this->curlNaAdresu($relace, $adresaPrihlaseni);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, [
            Login::LOGIN_INPUT_NAME    => \Uzivatel::SYSTEM_LOGIN,
            Login::PASSWORD_INPUT_NAME => UNIVERZALNI_HESLO,
        ]);
        curl_setopt($curl, CURLOPT_FOLLOWLOCATION, true);
        $odpoved = $this->proved($curl);

        self::assertSame(200, $odpoved['kod']);
        self::assertStringNotContainsString('name="' . Login::PASSWORD_INPUT_NAME . '"', $odpoved['telo'], 'Přihlášení se nepovedlo');
        // stránka rolí, tedy kód, který by změnu provedl, opravdu běžel
        self::assertMatchesRegularExpression('/name="(posad|dejPravo)"/', $odpoved['telo']);
        self::assertSame(0, (int) dbOneCol($dotaz, $parametry));
    }

    public function testRoleAPravaJdeMenitFormularemZAdminu(): void
    {
        $role = Role::LETOSNI_VYPRAVEC;
        $relace = $this->prihlas(\Uzivatel::SYSTEM_LOGIN);
        $this->vyberPracovnihoUzivatele($relace, \Uzivatel::SYSTEM);
        $maRoli = static fn (): int => (int) dbOneCol(<<<'SQL'
            SELECT COUNT(*) FROM uzivatele_role WHERE id_role = $0 AND id_uzivatele = $1
            SQL, [
            0 => $role,
            1 => \Uzivatel::SYSTEM,
        ]);
        $roleMaPravo = static fn (): int => (int) dbOneCol(<<<'SQL'
            SELECT COUNT(*) FROM prava_role WHERE id_role = $0 AND id_prava = $1
            SQL, [
            0 => $role,
            1 => Pravo::ZMENA_PRAV,
        ]);

        $stranka = $this->stahni($relace, "prava/{$role}");
        self::assertStringContainsString('name="posad" value="' . $role . '"', $stranka);

        $this->odesli($relace, 'prava', 'posad=' . $role);
        self::assertSame(1, $maRoli(), 'posazení ze seznamu rolí');
        $this->odesli($relace, 'prava', 'sesad=' . $role);
        self::assertSame(0, $maRoli(), 'sesazení ze seznamu rolí');

        $this->odesli($relace, "prava/{$role}", 'posad=' . $role);
        $stranka = $this->stahni($relace, "prava/{$role}");
        self::assertStringContainsString('name="sesadUzivatele" value="' . \Uzivatel::SYSTEM . '"', $stranka);
        $this->odesli($relace, "prava/{$role}", 'sesadUzivatele=' . \Uzivatel::SYSTEM);
        self::assertSame(0, $maRoli(), 'sesazení z detailu role');

        $this->odesli($relace, "prava/{$role}", 'dejPravo=' . Pravo::ZMENA_PRAV);
        self::assertSame(1, $roleMaPravo(), 'přidání práva');
        self::assertStringContainsString('name="odeberPravo" value="' . Pravo::ZMENA_PRAV . '"', $this->stahni($relace, "prava/{$role}"));
        $this->odesli($relace, "prava/{$role}", 'odeberPravo=' . Pravo::ZMENA_PRAV);
        self::assertSame(0, $roleMaPravo(), 'odebrání práva');
    }

    public function testHlaskaBezPodpisuSeNevypise(): void
    {
        $relace = $this->prihlas(\Uzivatel::SYSTEM_LOGIN);
        $curl = $this->curl($relace, 'aktivity/mistnosti');
        curl_setopt($curl, CURLOPT_COOKIE, 'CHYBY_CLASS_OZNAMENI=' . rawurlencode('["podvrzena-hlaska"]') . '; gamecon_test_db=' . DB_NAME . '; unit_tests=1');

        self::assertStringNotContainsString('podvrzena-hlaska', $this->proved($curl)['telo']);
    }
}
