<?php

declare(strict_types=1);

namespace Gamecon\Tests\web;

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

    public function testHlaskaBezPodpisuSeNevypise(): void
    {
        $relace = $this->prihlas(\Uzivatel::SYSTEM_LOGIN);
        $curl = $this->curl($relace, 'aktivity/mistnosti');
        curl_setopt($curl, CURLOPT_COOKIE, 'CHYBY_CLASS_OZNAMENI=' . rawurlencode('["podvrzena-hlaska"]') . '; gamecon_test_db=' . DB_NAME . '; unit_tests=1');

        self::assertStringNotContainsString('podvrzena-hlaska', $this->proved($curl)['telo']);
    }
}
