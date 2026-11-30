<?php

declare(strict_types=1);

namespace Gamecon\Tests\web;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Runs against an Apache laid out like the production one ({@see ApacheJakoNaOstre}). `admin/` is the document root of
 * `admin.*` and also answers under `/admin/` of the site, and there Apache serves every existing file as it is.
 */
class AdminNevydavaZalohyTest extends TestCase
{
    private const string OBSAH = 'MADE-UP-FILE-CONTENT';

    private static ApacheJakoNaOstre $apache;

    public static function setUpBeforeClass(): void
    {
        self::$apache = ApacheJakoNaOstre::spust();
    }

    public static function tearDownAfterClass(): void
    {
        self::$apache->zastav();
    }

    /**
     * @test
     *
     * @dataProvider provideSouboryZaloh
     */
    public function souborZalohyNejdeStahnout(string $soubor): void
    {
        $this->vytvorSouborVAdminu($soubor);

        foreach (self::getAdresySouboruVAdminu($soubor) as [$host, $cesta]) {
            foreach (['GET', 'HEAD'] as $metoda) {
                $odpoved = self::$apache->pozadavek($host, $cesta, $metoda);

                self::assertSame(403, $odpoved['status'], "{$metoda} {$host}{$cesta}");
                self::assertStringNotContainsString(self::OBSAH, $odpoved['telo']);
            }
        }
    }

    public static function provideSouboryZaloh(): iterable
    {
        $soubory = [
            'zaloha.sql',
            'zaloha.sql.gz',
            'ZALOHA.SQL.GZ',
            'zaloha.gz',
            'zaloha.tgz',
            'zaloha.tar',
            'zaloha.zip',
            'zaloha.7z',
            'zaloha.rar',
            'zaloha.bz2',
            'zaloha.xz',
            'zaloha.zst',
            'zaloha.dump',
            'zaloha.sql.1',
            'zaloha.sql.gz.tmp',
            'data.sqlite',
            'index.php.bak',
            'index.php.orig',
            'index.php.save',
            '.index.php.swp',
            'nastaveni.php.old',
            'files/zaloha.sql',
            'files/hlouběji/zaloha.sql.gz',
        ];
        foreach ($soubory as $soubor) {
            yield $soubor => [$soubor];
        }
    }

    /**
     * @test
     */
    public function vlastniHtaccessPodslozkyZalohuNezpristupni(): void
    {
        $this->vytvorSouborVAdminu('files/vlastni/.htaccess', "Allow from all\n");
        $this->vytvorSouborVAdminu('files/vlastni/zaloha.sql.gz');

        foreach (self::getAdresySouboruVAdminu('files/vlastni/zaloha.sql.gz') as [$host, $cesta]) {
            self::assertSame(403, self::$apache->pozadavek($host, $cesta)['status'], "{$host}{$cesta}");
        }
    }

    /**
     * @test
     */
    public function zalohuNevydaAniAdresaSNecimZaJmenem(): void
    {
        $this->vytvorSouborVAdminu('zaloha.sql');

        foreach (self::getAdresySouboruVAdminu('zaloha.sql') as [$host, $cesta]) {
            foreach (["{$cesta}/", "{$cesta}/neco", "{$cesta}?x=.js"] as $varianta) {
                $odpoved = self::$apache->pozadavek($host, $varianta);

                self::assertNotSame(200, $odpoved['status'], "{$host}{$varianta}");
                self::assertStringNotContainsString(self::OBSAH, $odpoved['telo']);
            }
        }
    }

    /**
     * @test
     *
     * @dataProvider provideBezneSoubory
     */
    public function beznySouborAdminuJdeDalStahnout(string $soubor): void
    {
        $this->vytvorSouborVAdminu($soubor);

        foreach (self::getAdresySouboruVAdminu($soubor) as [$host, $cesta]) {
            $odpoved = self::$apache->pozadavek($host, $cesta);

            self::assertSame(200, $odpoved['status'], "{$host}{$cesta}");
            self::assertSame(self::OBSAH, $odpoved['telo']);
        }
    }

    public static function provideBezneSoubory(): iterable
    {
        $soubory = [
            'files/skript.js',
            'files/styl.css',
            'files/obrazek.png',
            'files/pismo.woff2',
            'files/data.json',
            'files/zip.js',
            'files/sql.svg',
            'files/archiv.gz.txt',
        ];
        foreach ($soubory as $soubor) {
            yield $soubor => [$soubor];
        }
    }

    private function vytvorSouborVAdminu(string $soubor, string $obsah = self::OBSAH): void
    {
        (new Filesystem())->dumpFile(self::$apache->getAdresarWebu() . '/admin/' . $soubor, $obsah);
    }

    /**
     * @return list<array{string, string}> host and path of both ways to the file
     */
    private static function getAdresySouboruVAdminu(string $soubor): array
    {
        $cesta = implode('/', array_map('rawurlencode', explode('/', $soubor)));

        return [
            [ApacheJakoNaOstre::HOST_ADMINU, "/{$cesta}"],
            [ApacheJakoNaOstre::HOST_WEBU, "/admin/{$cesta}"],
        ];
    }
}
