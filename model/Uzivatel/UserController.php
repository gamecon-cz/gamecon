<?php

declare(strict_types=1);

namespace Gamecon\Uzivatel;

use Chyba;
use Gamecon\Cas\DateTimeCz;
use Gamecon\XTemplate\XTemplate;
use Imagick;

class UserController
{
    /** MIME typ => dekodér ImageMagicku */
    private const DEKODERY_POTVRZENI = [
        'image/jpeg'     => 'jpeg',
        'image/png'      => 'png',
        'image/gif'      => 'gif',
        'image/webp'     => 'webp',
        'image/heic'     => 'heic',
        'image/heif'     => 'heic',
        'image/avif'     => 'avif',
        'image/bmp'      => 'bmp',
        'image/x-ms-bmp' => 'bmp',
        'image/tiff'     => 'tiff',
    ];

    public static function zpracujPotvrzeniRodicu(\Uzivatel $uzivatel): bool
    {
        if (!isset($_FILES['potvrzeniRodicu']) || empty($_FILES['potvrzeniRodicu']['tmp_name'])) {
            return false;
        }
        $f = @fopen($_FILES['potvrzeniRodicu']['tmp_name'], 'rb');
        if (!$f) {
            throw new Chyba('Soubor se nepodařilo načíst');
        }
        $mime = mime_content_type($f);
        if ($mime === 'application/pdf') {
            $targetResource = fopen($uzivatel->cestaKSouboruSPotvrzenimRodicu('pdf'), 'wb');
            if ($targetResource === false) {
                throw new Chyba('Soubor se nepodařilo uložit');
            }
            fwrite($targetResource, fread($f, filesize($_FILES['potvrzeniRodicu']['tmp_name'])));
            fclose($targetResource);
        } else {
            // bez vynuceného dekodéru si ImageMagick formát odhadne sám a třeba SVG umí načíst cizí soubory ze serveru
            $dekoder = self::DEKODERY_POTVRZENI[$mime]
                ?? throw new Chyba('Potvrzení nahraj jako fotku (JPEG, PNG, HEIC, …) nebo PDF.');
            $imagick = new Imagick();

            $imageRead = false;
            try {
                $imageRead = $imagick->readImage($dekoder . ':' . $_FILES['potvrzeniRodicu']['tmp_name']);
            } catch (\Throwable $throwable) {
                trigger_error($throwable->getMessage(), E_USER_WARNING);
            }
            if (!$imageRead) {
                throw new Chyba('Soubor se nepodařilo přečíst. Je to obrázek nebo PDF?');
            }

            try {
                $imagick->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
                $imagick->setImageCompressionQuality(100);
            } catch (\Throwable $throwable) {
                trigger_error($throwable->getMessage(), E_USER_WARNING);
            }
            $imagick->writeImage($uzivatel->cestaKSouboruSPotvrzenimRodicu());
        }
        @fclose($f);

        $ted = new \DateTimeImmutable();
        $uzivatel->ulozPotvrzeniRodicuPridanoKdy($ted);

        return true;
    }
}
