<?php

declare(strict_types=1);

namespace Gamecon\Tests\Aktivity;

use Gamecon\Aktivita\OnlinePrezence\OnlinePrezenceAjax;
use Gamecon\Aktivita\OnlinePrezence\OnlinePrezenceHtml;
use Gamecon\Aktivita\StavAktivity;
use Gamecon\Tests\Db\AbstractUzivatelTestDb;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Kontakty a zůstatky z online prezence dostane jen vypravěč té aktivity (nebo organizátor).
 */
class OnlinePrezenceOpravneniTest extends AbstractUzivatelTestDb
{
    use ProbihaRegistraceAktivitTrait;

    private const string ODMITNUTI = 'Nemáš oprávnění k prezenci této aktivity';

    protected static bool $disableStrictTransTables = true;

    protected static function resetDbAfterClass(): bool
    {
        return true;
    }

    protected function tearDown(): void
    {
        $_GET = [];
        $_POST = [];
        parent::tearDown();
    }

    public function testCiziAktivituPodleIdNeotevre(): void
    {
        $idAktivity = $this->vytvorAktivitu();
        $vypravec = self::prihlasenyUzivatel();

        $pozadavky = [
            'počáteční stav' => [[
                'akce' => OnlinePrezenceAjax::POCATECNI_STAV,
            ], [
                'id_aktivit' => [$idAktivity],
            ]],
            'poslední změny' => [[
                'akce' => OnlinePrezenceAjax::POSLEDNI_ZMENY,
            ], [
                OnlinePrezenceAjax::POSLEDNI_LOGY_UCASTNIKU_AJAX_KLIC => [
                    $idAktivity => [[
                        'idUzivatele'      => 0,
                        'idPoslednihoLogu' => 0,
                    ]],
                ],
            ]],
            'omnibox' => [[
                'omnibox'    => 1,
                'idAktivity' => $idAktivity,
                'term'       => 'a',
            ], []],
            'uzavření' => [[], [
                'akce' => 'uzavrit',
                'id'   => $idAktivity,
            ]],
            'uložení' => [[], [
                'prezenceAktivity' => $idAktivity,
            ]],
        ];
        foreach ($pozadavky as $nazev => [$get, $post]) {
            self::assertSame([self::ODMITNUTI], $this->odbav($vypravec, $get, $post)['errors'] ?? null, $nazev);
        }
    }

    public function testSvojiAktivituVypravecOtevre(): void
    {
        $idAktivity = $this->vytvorAktivitu();
        $vypravec = self::prihlasenyUzivatel();
        dbInsert('akce_organizatori', [
            'id_akce'      => $idAktivity,
            'id_uzivatele' => $vypravec->id(),
        ]);

        // hledání, které nikoho nenajde: prázdný seznam místo odmítnutí
        $odpoved = $this->odbav($vypravec, [
            'omnibox'    => 1,
            'idAktivity' => $idAktivity,
            'term'       => 'nikdo-takovy',
        ], []);

        self::assertSame([], $odpoved);
    }

    private function vytvorAktivitu(): int
    {
        dbInsert('akce_seznam', [
            'stav'     => StavAktivity::PRIPRAVENA,
            'typ'      => 1,
            'teamova'  => 0,
            'kapacita' => 10,
            'zacatek'  => '2099-01-01 08:00:00',
            'konec'    => '2099-01-01 14:00:00',
            'rok'      => ROCNIK,
        ]);

        return dbInsertId();
    }

    private function odbav(\Uzivatel $vypravec, array $get, array $post): array
    {
        $_GET = [
            OnlinePrezenceAjax::AJAX => 1,
        ] + $get;
        $_POST = $post;
        $systemoveNastaveni = self::vytvorSystemoveNastaveni();
        $filesystem = new Filesystem();
        $ajax = new OnlinePrezenceAjax(
            new OnlinePrezenceHtml('', $systemoveNastaveni, $filesystem),
            $filesystem,
            $systemoveNastaveni,
            false,
        );

        ob_start();
        $ajax->odbavAjax($vypravec);

        return json_decode((string) ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
    }
}
