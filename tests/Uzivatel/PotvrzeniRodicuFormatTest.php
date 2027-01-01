<?php

declare(strict_types=1);

namespace Gamecon\Tests\Uzivatel;

use Gamecon\Uzivatel\UserController;
use PHPUnit\Framework\TestCase;

class PotvrzeniRodicuFormatTest extends TestCase
{
    private const int ID_UZIVATELE = 987654;

    private string $nahrany = '';
    private string $cil = '';

    protected function setUp(): void
    {
        $this->nahrany = (string) tempnam(sys_get_temp_dir(), 'potvrzeni');
        $this->cil = sys_get_temp_dir() . '/potvrzeni-cil-' . getmypid() . '.png';
    }

    protected function tearDown(): void
    {
        unset($_FILES['potvrzeniRodicu']);
        foreach ([$this->nahrany, $this->cil] as $soubor) {
            if (is_file($soubor)) {
                unlink($soubor);
            }
        }
    }

    public function testSvgOdkazujiciNaCiziSouborSeOdmitne(): void
    {
        file_put_contents(
            $this->nahrany,
            <<<'SVG'
<?xml version="1.0"?>
<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="10" height="10">
    <image xlink:href="/var/www/html/gamecon/web/soubory/cizi.png" width="10" height="10"/>
</svg>
SVG,
        );
        $_FILES['potvrzeniRodicu'] = [
            'tmp_name' => $this->nahrany,
            'name'     => 'obrazek.png',
        ];
        $uzivatel = $this->createMock(\Uzivatel::class);
        $uzivatel->method('cestaKSouboruSPotvrzenimRodicu')->willReturn($this->cil);
        $uzivatel->expects(self::never())->method('ulozPotvrzeniRodicuPridanoKdy');

        try {
            UserController::zpracujPotvrzeniRodicu($uzivatel);
            self::fail('SVG mělo být odmítnuté');
        } catch (\Chyba $chyba) {
            self::assertStringContainsString('PDF', $chyba->getMessage());
        }
        self::assertFileDoesNotExist($this->cil);
    }

    public function testObrazekSeUlozi(): void
    {
        $obrazek = imagecreatetruecolor(4, 4);
        imagejpeg($obrazek, $this->nahrany);
        $_FILES['potvrzeniRodicu'] = [
            'tmp_name' => $this->nahrany,
            'name'     => 'potvrzeni.jpg',
        ];
        $uzivatel = $this->createMock(\Uzivatel::class);
        $uzivatel->method('cestaKSouboruSPotvrzenimRodicu')->willReturn($this->cil);
        $uzivatel->expects(self::once())->method('ulozPotvrzeniRodicuPridanoKdy');

        self::assertTrue(UserController::zpracujPotvrzeniRodicu($uzivatel));
        self::assertSame('image/png', mime_content_type($this->cil));
    }
}
