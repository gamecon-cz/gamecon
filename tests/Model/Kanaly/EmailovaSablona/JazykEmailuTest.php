<?php

declare(strict_types=1);

namespace Gamecon\Tests\Model\Kanaly\EmailovaSablona;

use App\Structure\Sql\UserSqlStructure as UserSql;
use Gamecon\Jazyk\AktualniJazyk;
use Gamecon\Jazyk\Jazyk;
use Gamecon\Kanaly\EmailovaSablona\EmailovaSablonaRepository;
use Gamecon\Kanaly\EmailovaSablona\EmailoveSablony;
use Gamecon\Kanaly\EmailovaSablona\KodEmailoveSablonyEnum;
use Gamecon\SystemoveNastaveni\SystemoveNastaveni;
use Gamecon\Tests\Db\AbstractTestDb;

/**
 * Which language an e-mail goes out in, see {@see EmailoveSablony}.
 */
class JazykEmailuTest extends AbstractTestDb
{
    private const string ANGLICKY_PREDMET = 'Free spot on %aktivita%';
    private const string ANGLICKY_TEXT = 'Sign up for %aktivita% on %cas%.';

    protected function tearDown(): void
    {
        AktualniJazyk::reset();
        parent::tearDown();
    }

    /**
     * @test
     */
    public function prijemceSUctemDostaneJazykSvehoUctuNeJazykPozadavku(): void
    {
        $this->ulozAnglickeZneni();
        AktualniJazyk::nastav(Jazyk::CESTINA); // the admin, cron or infopult sending it runs in Czech

        $sablony = $this->sablony();

        self::assertSame(Jazyk::ANGLICTINA, $sablony->jazykProUcet(KodEmailoveSablonyEnum::UVOLNENE_MISTO, $this->uzivatel(Jazyk::ANGLICTINA)));
        AktualniJazyk::nastav(Jazyk::ANGLICTINA);
        self::assertSame(Jazyk::CESTINA, $sablony->jazykProUcet(KodEmailoveSablonyEnum::UVOLNENE_MISTO, $this->uzivatel(Jazyk::CESTINA)));
    }

    /**
     * @test
     */
    public function bezAnglickehoZneniJdeEmailCesky(): void
    {
        $repository = new EmailovaSablonaRepository();
        $repository->smaz(KodEmailoveSablonyEnum::UVOLNENE_MISTO, Jazyk::ANGLICTINA);
        $sablony = $this->sablony($repository);

        $jazyk = $sablony->jazykProUcet(KodEmailoveSablonyEnum::UVOLNENE_MISTO, $this->uzivatel(Jazyk::ANGLICTINA));
        self::assertSame(Jazyk::CESTINA, $jazyk);

        // even when the caller asks for English directly
        $mail = $sablony->vytvorMail(KodEmailoveSablonyEnum::UVOLNENE_MISTO, [
            'aktivita' => 'Hrob',
            'cas'      => 'pátek 10–14',
        ], Jazyk::ANGLICTINA);
        $ceske = $repository->dej(KodEmailoveSablonyEnum::UVOLNENE_MISTO);
        self::assertNotNull($ceske);
        self::assertSame(str_replace('%aktivita%', 'Hrob', $ceske->predmet), $mail->dejPredmet());
    }

    /**
     * @test
     */
    public function emailTymuJdeVzdyCesky(): void
    {
        AktualniJazyk::nastav(Jazyk::ANGLICTINA);
        $sablony = $this->sablony();

        self::assertSame(Jazyk::CESTINA, $sablony->jazykProUcet(KodEmailoveSablonyEnum::CFO_PODEZRELE_VYSOKA_PLATBA, $this->uzivatel(Jazyk::ANGLICTINA)));
        self::assertSame(Jazyk::CESTINA, $sablony->jazykBezUctu(KodEmailoveSablonyEnum::INFO_ODHLASIL_ALE_PLATIL));
    }

    /**
     * @test
     */
    public function prijemceBezUctuDostaneJazykPozadavku(): void
    {
        $this->ulozAnglickeZneni();
        $sablony = $this->sablony();

        AktualniJazyk::nastav(Jazyk::ANGLICTINA);
        self::assertSame(Jazyk::ANGLICTINA, $sablony->jazykBezUctu(KodEmailoveSablonyEnum::UVOLNENE_MISTO));

        AktualniJazyk::nastav(Jazyk::CESTINA);
        self::assertSame(Jazyk::CESTINA, $sablony->jazykBezUctu(KodEmailoveSablonyEnum::UVOLNENE_MISTO));

        AktualniJazyk::reset(); // outside the website
        self::assertSame(Jazyk::CESTINA, $sablony->jazykBezUctu(KodEmailoveSablonyEnum::UVOLNENE_MISTO));
    }

    /**
     * @test
     */
    public function anglickyEmailMaAnglickePredmetATextZDatabaze(): void
    {
        $this->ulozAnglickeZneni();

        $mail = $this->sablony()->vytvorMail(
            KodEmailoveSablonyEnum::UVOLNENE_MISTO,
            [
                'aktivita' => 'Tomb',
                'cas'      => 'Friday 10:00–14:00',
            ],
            Jazyk::ANGLICTINA,
        );

        self::assertSame('Free spot on Tomb', $mail->dejPredmet());
        self::assertSame('<html><body>Sign up for Tomb on Friday 10:00–14:00.</body></html>', $mail->dejText());
    }

    /**
     * @test
     */
    public function vychoziJazykVytvoreniMailuJeCestina(): void
    {
        $this->ulozAnglickeZneni();
        AktualniJazyk::nastav(Jazyk::ANGLICTINA); // the request language alone does not switch the e-mail

        $mail = $this->sablony()->vytvorMail(KodEmailoveSablonyEnum::UVOLNENE_MISTO, [
            'aktivita' => 'Hrob',
            'cas'      => 'x',
        ]);

        self::assertStringNotContainsString('Free spot', $mail->dejPredmet());
    }

    private function ulozAnglickeZneni(): void
    {
        (new EmailovaSablonaRepository())->uloz(
            KodEmailoveSablonyEnum::UVOLNENE_MISTO,
            self::ANGLICKY_PREDMET,
            self::ANGLICKY_TEXT,
            \Uzivatel::SYSTEM,
            Jazyk::ANGLICTINA,
        );
    }

    private function uzivatel(Jazyk $jazyk): \Uzivatel
    {
        static $poradi = 0;
        ++$poradi;
        $cislo = getmypid() . '_' . $poradi . '_' . $jazyk->value;
        dbInsert(UserSql::_table, [
            UserSql::login_uzivatele  => 'jazyk_emailu_' . $cislo,
            UserSql::email1_uzivatele => 'jazyk_emailu_' . $cislo . '@example.com',
            UserSql::jazyk            => $jazyk->value,
        ]);
        $uzivatel = \Uzivatel::zId(dbInsertId());
        self::assertNotNull($uzivatel);

        return $uzivatel;
    }

    private function sablony(?EmailovaSablonaRepository $repository = null): EmailoveSablony
    {
        return new EmailoveSablony(SystemoveNastaveni::zGlobals(), $repository ?? new EmailovaSablonaRepository());
    }
}
