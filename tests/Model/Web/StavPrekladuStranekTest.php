<?php

declare(strict_types=1);

namespace Gamecon\Tests\Model\Web;

use Gamecon\Jazyk\Jazyk;
use Gamecon\Jazyk\StavPrekladu;
use Gamecon\Kanaly\EmailovaSablona\EmailovaSablonaRepository;
use Gamecon\Tests\Db\AbstractTestDb;
use Gamecon\Web\PrehledPrekladu;
use Gamecon\Web\StavPrekladuStranek;

/**
 * Anglický obsah stránky zastará, když se český změní a anglický ne.
 */
class StavPrekladuStranekTest extends AbstractTestDb
{
    private const string URL = 'stranka-pro-stav-prekladu';

    protected function setUp(): void
    {
        parent::setUp();
        dbQuery(<<<'SQL'
INSERT INTO stranky(url_stranky, obsah, obsah_en, poradi) VALUES ($0, $1, $2, 0)
SQL,
            [
                0 => self::URL,
                1 => "# Česky\n\nPrvní věta.",
                2 => "# In English\n\nFirst sentence.",
            ],
        );
    }

    /**
     * @test
     */
    public function strankaBezAnglickehoObsahuChybi(): void
    {
        $this->uloz(obsah: '# Česky', obsahEn: " \r\n ");
        $stavPrekladu = new StavPrekladuStranek();
        $stavPrekladu->poUlozeni('# In English', $this->stranka(), \Uzivatel::SYSTEM);

        self::assertSame(StavPrekladu::CHYBI, $stavPrekladu->getStav($this->stranka()));
        self::assertNull($stavPrekladu->getPotvrzenoKdy($this->stranka()));
    }

    /**
     * @test
     */
    public function anglickyObsahBezZaznamuJeKeKontrole(): void
    {
        // stav nezná třeba překlad, který zapsala pozdější migrace
        self::assertSame(StavPrekladu::ZASTARALY, (new StavPrekladuStranek())->getStav($this->stranka()));
    }

    /**
     * @test
     */
    public function zmenaJenCeskehoObsahuAnglickyZastara(): void
    {
        $stavPrekladu = new StavPrekladuStranek();
        $stavPrekladu->potvrd($this->stranka(), \Uzivatel::SYSTEM);
        self::assertSame(StavPrekladu::AKTUALNI, $stavPrekladu->getStav($this->stranka()));

        $puvodniAnglicky = $this->stranka()->getObsah(Jazyk::ANGLICTINA);
        $this->uloz(obsah: "# Česky\n\nPrvní věta. A druhá.", obsahEn: $puvodniAnglicky);
        $stavPrekladu->poUlozeni($puvodniAnglicky, $this->stranka(), \Uzivatel::SYSTEM);

        self::assertSame(StavPrekladu::ZASTARALY, $stavPrekladu->getStav($this->stranka()));
        self::assertNotNull($stavPrekladu->getPotvrzenoKdy($this->stranka()));
    }

    /**
     * @test
     */
    public function ulozeniBezeZmenySJinymiKonciRadkuNicNezastara(): void
    {
        $stavPrekladu = new StavPrekladuStranek();
        $stavPrekladu->potvrd($this->stranka(), \Uzivatel::SYSTEM);

        // textarea formuláře adminu posílá \r\n
        $puvodniAnglicky = $this->stranka()->getObsah(Jazyk::ANGLICTINA);
        $this->uloz(obsah: "# Česky\r\n\r\nPrvní věta.\r\n", obsahEn: "# In English\r\n\r\nFirst sentence.");
        $stavPrekladu->poUlozeni($puvodniAnglicky, $this->stranka(), \Uzivatel::SYSTEM);

        self::assertSame(StavPrekladu::AKTUALNI, $stavPrekladu->getStav($this->stranka()));
    }

    /**
     * @test
     */
    public function zmenaAnglickehoObsahuHoSrovnaSCeskym(): void
    {
        $stavPrekladu = new StavPrekladuStranek();
        $puvodniAnglicky = $this->stranka()->getObsah(Jazyk::ANGLICTINA);
        $this->uloz(obsah: "# Česky\n\nJiná věta.", obsahEn: "# In English\n\nAnother sentence.");
        $stavPrekladu->poUlozeni($puvodniAnglicky, $this->stranka(), \Uzivatel::SYSTEM);

        self::assertSame(StavPrekladu::AKTUALNI, $stavPrekladu->getStav($this->stranka()));
    }

    /**
     * @test
     */
    public function potvrzeniZrusiZastarani(): void
    {
        $stavPrekladu = new StavPrekladuStranek();
        self::assertSame(StavPrekladu::ZASTARALY, $stavPrekladu->getStav($this->stranka()));

        $stavPrekladu->potvrd($this->stranka(), \Uzivatel::SYSTEM);

        self::assertSame(StavPrekladu::AKTUALNI, $stavPrekladu->getStav($this->stranka()));
        // i pro novou instanci, stav je v databázi
        self::assertSame(StavPrekladu::AKTUALNI, (new StavPrekladuStranek())->getStav($this->stranka()));
    }

    /**
     * @test
     */
    public function prehledVypisujeZastaraleAChybejiciBezPresmerovani(): void
    {
        dbQuery(<<<'SQL'
INSERT INTO stranky(url_stranky, obsah, obsah_en, poradi, redirect)
VALUES ('stav-prekladu-jen-cesky', '# Jen česky', NULL, 0, 0),
       ('stav-prekladu-presmerovani', 'https://example.com', NULL, 0, 1)
SQL,
        );
        $prehled = new PrehledPrekladu(new StavPrekladuStranek(), new EmailovaSablonaRepository());

        $zastarale = array_map(static fn (\Stranka $stranka) => $stranka->url(), $prehled->getStranky(StavPrekladu::ZASTARALY));
        $chybi = array_map(static fn (\Stranka $stranka) => $stranka->url(), $prehled->getStranky(StavPrekladu::CHYBI));

        self::assertContains(self::URL, $zastarale);
        self::assertContains('stav-prekladu-jen-cesky', $chybi);
        self::assertNotContains('stav-prekladu-presmerovani', $chybi);
        self::assertNotContains('stav-prekladu-presmerovani', $zastarale);
        self::assertSame(['stitky', 'kategorieStitku', 'linie', 'hlavickyLinii'], array_keys($prehled->getChybejiciKratkeTexty()));
    }

    private function stranka(): \Stranka
    {
        return \Stranka::zUrl(self::URL);
    }

    private function uloz(string $obsah, string $obsahEn): void
    {
        dbQuery(<<<'SQL'
UPDATE stranky SET obsah = $0, obsah_en = $1 WHERE url_stranky = $2
SQL,
            [
                0 => $obsah,
                1 => $obsahEn,
                2 => self::URL,
            ],
        );
    }
}
