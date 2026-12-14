<?php

declare(strict_types=1);

namespace Gamecon\Tests\Model\Kanaly\EmailovaSablona;

use Gamecon\Jazyk\Jazyk;
use Gamecon\Jazyk\StavPrekladu;
use Gamecon\Kanaly\EmailovaSablona\EmailovaSablonaRepository;
use Gamecon\Kanaly\EmailovaSablona\KodEmailoveSablonyEnum;
use Gamecon\Kanaly\EmailovaSablona\StavPrekladuEmailu;
use Gamecon\Kanaly\EmailovaSablona\UlozenaEmailovaSablona;
use Gamecon\Tests\Db\AbstractTestDb;

class StavPrekladuEmailuTest extends AbstractTestDb
{
    /**
     * @test
     */
    public function anglickeZneniZastaraKdyzSeCeskeZmeniPozdeji(): void
    {
        $ceske = $this->sablona(Jazyk::CESTINA, '2026-12-10 10:00:00');
        $starsi = $this->sablona(Jazyk::ANGLICTINA, '2026-12-09 10:00:00');
        $novejsi = $this->sablona(Jazyk::ANGLICTINA, '2026-12-11 10:00:00');
        $zaroven = $this->sablona(Jazyk::ANGLICTINA, '2026-12-10 10:00:00');

        self::assertSame(StavPrekladu::CHYBI, StavPrekladuEmailu::getStav($ceske, null));
        self::assertSame(StavPrekladu::ZASTARALY, StavPrekladuEmailu::getStav($ceske, $starsi));
        self::assertSame(StavPrekladu::AKTUALNI, StavPrekladuEmailu::getStav($ceske, $novejsi));
        // migrace zapisuje obě znění naráz
        self::assertSame(StavPrekladu::AKTUALNI, StavPrekladuEmailu::getStav($ceske, $zaroven));
    }

    /**
     * @test
     */
    public function ulozeniAnglickehoZneniBezeZmenyHoPotvrdi(): void
    {
        $kod = KodEmailoveSablonyEnum::OBNOVA_HESLA;
        $repository = new EmailovaSablonaRepository();
        $repository->uloz($kod, 'Subject', 'Text %odkaz%', \Uzivatel::SYSTEM, Jazyk::ANGLICTINA);
        dbQuery(<<<'SQL'
UPDATE emailova_sablona SET zmeneno_kdy = '2020-01-01 00:00:00' WHERE kod = $0 AND jazyk = 'en'
SQL,
            [
                0 => $kod->value,
            ],
        );
        $repository = new EmailovaSablonaRepository();
        self::assertSame(
            StavPrekladu::ZASTARALY,
            StavPrekladuEmailu::getStav($repository->dej($kod), $repository->dej($kod, Jazyk::ANGLICTINA)),
        );

        $repository->uloz($kod, 'Subject', 'Text %odkaz%', \Uzivatel::SYSTEM, Jazyk::ANGLICTINA);

        $repository = new EmailovaSablonaRepository();
        self::assertSame(
            StavPrekladu::AKTUALNI,
            StavPrekladuEmailu::getStav($repository->dej($kod), $repository->dej($kod, Jazyk::ANGLICTINA)),
        );
    }

    /**
     * @test
     */
    public function ulozeniCeskehoZneniBezeZmenyAnglickeNezastara(): void
    {
        $kod = KodEmailoveSablonyEnum::OBNOVA_HESLA;
        $repository = new EmailovaSablonaRepository();
        $repository->uloz($kod, 'Subject', 'Text %odkaz%', \Uzivatel::SYSTEM, Jazyk::ANGLICTINA);
        $ceske = $repository->dej($kod);
        dbQuery(<<<'SQL'
UPDATE emailova_sablona SET zmeneno_kdy = '2020-01-01 00:00:00', zmenil = NULL WHERE kod = $0 AND jazyk = 'cs'
SQL,
            [
                0 => $kod->value,
            ],
        );

        // jiný správce uloží české znění, aniž v něm cokoli změnil
        (new EmailovaSablonaRepository())->uloz($kod, $ceske->predmet, $ceske->text, \Uzivatel::SYSTEM);

        $repository = new EmailovaSablonaRepository();
        self::assertNull($repository->dej($kod)->zmenil);
        self::assertSame(
            StavPrekladu::AKTUALNI,
            StavPrekladuEmailu::getStav($repository->dej($kod), $repository->dej($kod, Jazyk::ANGLICTINA)),
        );
    }

    private function sablona(Jazyk $jazyk, string $zmenenoKdy): UlozenaEmailovaSablona
    {
        return new UlozenaEmailovaSablona(
            KodEmailoveSablonyEnum::OBNOVA_HESLA,
            'Předmět',
            'Text',
            zmenenoKdy: new \DateTimeImmutable($zmenenoKdy),
            jazyk: $jazyk,
        );
    }
}
