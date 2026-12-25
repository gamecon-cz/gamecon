<?php

declare(strict_types=1);

namespace Gamecon\Tests\Uzivatel;

use Gamecon\Tests\Db\AbstractTestDb;
use Gamecon\Uzivatel\KontrolaVolnePrezdivky;
use Gamecon\Uzivatel\SqlStruktura\UzivateleHodnotySqlStruktura as UzivatelSql;

class KontrolaVolnePrezdivkyTest extends AbstractTestDb
{
    private const string IP = '192.0.2.1';

    public function testNeexistujiciPrezdivkaJeVolna(): void
    {
        self::assertSame(
            [
                'stav'    => KontrolaVolnePrezdivky::STAV_VOLNA,
                'hlaska'  => null,
                'httpKod' => 200,
            ],
            $this->zkontroluj('nikdo-takovy-' . uniqid()),
        );
    }

    public function testCiziPrezdivkaJeZabranaIPoUpraveMezer(): void
    {
        $prezdivka = 'Zabraná Přezdívka ' . uniqid();
        $this->vytvorUzivatele($prezdivka);

        self::assertSame(
            [
                'stav'    => KontrolaVolnePrezdivky::STAV_ZABRANA,
                'hlaska'  => null,
                'httpKod' => 200,
            ],
            $this->zkontroluj($prezdivka),
        );
        self::assertSame(
            KontrolaVolnePrezdivky::STAV_ZABRANA,
            $this->zkontroluj('  ' . str_replace(' ', "  \t", $prezdivka) . ' ')['stav'],
            'Mezery se upraví stejně jako při uložení přezdívky',
        );
        self::assertSame(
            KontrolaVolnePrezdivky::STAV_ZABRANA,
            $this->zkontroluj("\u{00A0}" . $prezdivka . "\u{3164}")['stav'],
            'Nezlomitelná mezera a neviditelné znaky se odstraní stejně jako při uložení přezdívky',
        );
    }

    public function testVlastniPrezdivkaJePrihlasenemuVolnaCiziNe(): void
    {
        $mojePrezdivka = 'moje-prezdivka-' . uniqid();
        $ja = \Uzivatel::zId($this->vytvorUzivatele($mojePrezdivka));
        $ciziPrezdivka = 'cizi-prezdivka-' . uniqid();
        $this->vytvorUzivatele($ciziPrezdivka);

        self::assertSame(KontrolaVolnePrezdivky::STAV_VOLNA, $this->zkontroluj($mojePrezdivka, $ja)['stav']);
        self::assertSame(KontrolaVolnePrezdivky::STAV_ZABRANA, $this->zkontroluj($ciziPrezdivka, $ja)['stav']);
    }

    public function testVlastniStaraPrezdivkaSNeviditelnymZnakemJeVolna(): void
    {
        $zaklad = 'drak-' . uniqid();
        $ja = \Uzivatel::zId($this->vytvorUzivatele($zaklad . "\u{3164}"));
        $this->vytvorUzivatele($zaklad);

        self::assertSame(
            KontrolaVolnePrezdivky::STAV_VOLNA,
            $this->zkontroluj($zaklad, $ja)['stav'],
            'Odeslání ji vezme jako nezměněnou a nechá mu ji, nápověda nesmí říkat „zabraná“',
        );
        self::assertSame(KontrolaVolnePrezdivky::STAV_ZABRANA, $this->zkontroluj($zaklad)['stav'], 'Ostatním je zabraná');
    }

    public function testStaraPrezdivkaEmailSeNeprozradiPlnosirkovymZavinacem(): void
    {
        $jmeno = 'stara.prezdivka.' . uniqid();
        $this->vytvorUzivatele($jmeno . '@example.test');

        foreach (["\u{FF20}", "\u{FE6B}"] as $zavinac) {
            self::assertSame(
                KontrolaVolnePrezdivky::STAV_NEPLATNA,
                $this->zkontroluj($jmeno . $zavinac . 'example.test')['stav'],
                'Kolace bere tento tvar jako @, hledání by našlo starou přezdívku-e-mail',
            );
        }
    }

    /**
     * Podle e-mailu se nehledá, jinak by šlo zjistit, kdo má účet. Registrace sama e-mail
     * jako přezdívku odmítne (Uzivatel::registrujUprav()), napovídání ale nic neprozradí.
     */
    public function testEmailSeNekontroluje(): void
    {
        $email = 'kontrola.prezdivky.' . uniqid() . '@example.test';
        $this->vytvorUzivatele('nekdo-' . uniqid(), $email);
        // starý účet může mít v e-mailu cokoli, i text bez zavináče, který jako přezdívka projde
        $emailBezZavinace = 'stary-email-' . uniqid();
        $this->vytvorUzivatele('nekdo-jiny-' . uniqid(), $emailBezZavinace);

        self::assertSame(KontrolaVolnePrezdivky::STAV_NEPLATNA, $this->zkontroluj($email)['stav']);
        self::assertSame(KontrolaVolnePrezdivky::STAV_VOLNA, $this->zkontroluj($emailBezZavinace)['stav']);
    }

    public function testNeplatnaPrezdivkaSeNezapiseDoLimitu(): void
    {
        $pocetPred = $this->pocetDotazu();

        self::assertSame(
            [
                'stav'    => KontrolaVolnePrezdivky::STAV_NEPLATNA,
                'hlaska'  => 'vyber si prosím přezdívku',
                'httpKod' => 200,
            ],
            $this->zkontroluj(" \t "),
        );
        $sZavinacem = $this->zkontroluj('nekdo@example.test');
        self::assertSame(KontrolaVolnePrezdivky::STAV_NEPLATNA, $sZavinacem['stav']);
        self::assertNotNull($sZavinacem['hlaska']);
        self::assertSame(KontrolaVolnePrezdivky::STAV_NEPLATNA, $this->zkontroluj('...')['stav']);
        // registrace „0“ bere jako prázdnou přezdívku
        self::assertSame('vyber si prosím přezdívku', $this->zkontroluj('0')['hlaska']);

        self::assertSame($pocetPred, $this->pocetDotazu());
    }

    public function testPrekrocenyLimitOdmitneBezHledaniPrezdivky(): void
    {
        $this->zapisDotazy(self::IP, KontrolaVolnePrezdivky::MAX_DOTAZU_Z_IP, KontrolaVolnePrezdivky::OKNO_MINUT + 1);
        $this->zapisDotazy(self::IP, KontrolaVolnePrezdivky::MAX_DOTAZU_Z_IP - 1, 0);
        $prezdivka = 'zabrana-' . uniqid();
        $this->vytvorUzivatele($prezdivka);

        self::assertSame(
            KontrolaVolnePrezdivky::STAV_ZABRANA,
            $this->zkontroluj($prezdivka)['stav'],
            'Starší dotazy se do limitu nepočítají a limit dovolí právě MAX_DOTAZU_Z_IP dotazů',
        );
        $pocetPred = $this->pocetDotazu();
        self::assertSame(
            [
                'stav'    => KontrolaVolnePrezdivky::STAV_OMEZENO,
                'hlaska'  => null,
                'httpKod' => 429,
            ],
            $this->zkontroluj($prezdivka),
        );
        self::assertSame($pocetPred, $this->pocetDotazu(), 'Odmítnutý dotaz se v tabulce nehromadí');
        self::assertSame(
            $this->zkontroluj($prezdivka),
            $this->zkontroluj('nikdo-' . uniqid()),
            'Nad limitem je odpověď pro zabranou i volnou přezdívku stejná, nic neprozradí',
        );
    }

    public function testRuzneIpv4AdresyLimitNesdili(): void
    {
        $this->zapisDotazy(self::IP, KontrolaVolnePrezdivky::MAX_DOTAZU_Z_IP, 0);

        self::assertSame(KontrolaVolnePrezdivky::STAV_OMEZENO, $this->zkontroluj('nekdo', ip: self::IP)['stav']);
        self::assertSame(KontrolaVolnePrezdivky::STAV_VOLNA, $this->zkontroluj('nikdo-' . uniqid(), ip: '192.0.2.2')['stav']);
    }

    public function testIpv6AdresyJedneSite64LimitSdili(): void
    {
        // každý dotaz z jiné adresy téže sítě /64, jak by je posílal klient, který si adresu mění
        for ($i = 1; $i <= KontrolaVolnePrezdivky::MAX_DOTAZU_Z_IP; ++$i) {
            self::assertSame(
                KontrolaVolnePrezdivky::STAV_VOLNA,
                $this->zkontroluj('nikdo-' . uniqid(), ip: sprintf('2001:db8:1:2::%x', $i))['stav'],
            );
        }

        self::assertSame(
            KontrolaVolnePrezdivky::STAV_OMEZENO,
            $this->zkontroluj('nikdo', ip: '2001:db8:1:2:aaaa:bbbb:cccc:dddd')['stav'],
            'Změnou adresy uvnitř své sítě /64 limit obejít nejde',
        );
        self::assertSame(
            KontrolaVolnePrezdivky::STAV_VOLNA,
            $this->zkontroluj('nikdo-' . uniqid(), ip: '2001:db8:1:3::1')['stav'],
            'Sousední síť /64 má vlastní limit',
        );
    }

    public function testDotazSmazeZaznamyStarsiNezDobaUchovani(): void
    {
        $this->zapisDotazy(self::IP, 1, (KontrolaVolnePrezdivky::UCHOVAVAT_DNI * 24 + 1) * 60);
        $this->zapisDotazy(self::IP, 1, (KontrolaVolnePrezdivky::UCHOVAVAT_DNI * 24 - 1) * 60);

        $this->zkontroluj('nikdo-' . uniqid());

        self::assertSame(2, $this->pocetDotazu());
    }

    /**
     * @return array{stav: string, hlaska: string|null, httpKod: int}
     */
    private function zkontroluj(
        string $prezdivka,
        ?\Uzivatel $prihlaseny = null,
        string $ip = self::IP,
    ): array {
        return (new KontrolaVolnePrezdivky())->zkontroluj($prezdivka, $prihlaseny, $ip);
    }

    private function vytvorUzivatele(
        string $prezdivka,
        ?string $email = null,
    ): int {
        dbInsert(UzivatelSql::UZIVATELE_HODNOTY_TABULKA, [
            UzivatelSql::LOGIN_UZIVATELE    => $prezdivka,
            UzivatelSql::JMENO_UZIVATELE    => 'Test',
            UzivatelSql::PRIJMENI_UZIVATELE => 'Přezdívky',
            UzivatelSql::EMAIL1_UZIVATELE   => $email ?? 'kontrola.prezdivky.' . uniqid('', true) . '@example.test',
        ]);

        return (int) dbInsertId();
    }

    private function zapisDotazy(
        string $ip,
        int $pocet,
        int $predMinutami,
    ): void {
        for ($i = 0; $i < $pocet; ++$i) {
            dbQuery(<<<'SQL'
INSERT INTO prezdivka_dotaz_log(ip, kdy)
VALUES ($0, NOW() - INTERVAL $1 MINUTE)
SQL,
                [
                    0 => $ip,
                    1 => $predMinutami,
                ],
            );
        }
    }

    private function pocetDotazu(): int
    {
        return (int) dbOneCol(<<<'SQL'
SELECT COUNT(*) FROM prezdivka_dotaz_log
SQL);
    }
}
