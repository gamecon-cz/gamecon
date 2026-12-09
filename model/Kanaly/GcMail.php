<?php

declare(strict_types=1);

namespace Gamecon\Kanaly;

use Gamecon\Jazyk\Jazyk;
use Gamecon\Kanaly\EmailovaSablona\KodEmailoveSablonyEnum;
use Gamecon\Kanaly\Exceptions\ChybiEmailoveNastaveni;
use Gamecon\SystemoveNastaveni\SystemoveNastaveni;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mime\MimeTypes;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Třída pro sestavování mailu
 */
class GcMail
{
    public const FORMAT_HTML = 'html';
    public const FORMAT_TEXT = 'text';
    public const SKRYTO_V_LOGU = '***';
    private const VYCHOZI_EMAIL_ODESILATELE = 'info@gamecon.cz';

    public static function vytvorZGlobals(string $text = ''): static
    {
        return new static(
            SystemoveNastaveni::zGlobals(),
            $text,
            MailLogger::zGlobals(),
        );
    }

    private array $adresati = [];
    private ?string $format = null;
    private string $predmet = '';
    private ?Address $odesilatel = null;
    /**
     * @var array<int, array{soubor: string, nazev: string}>
     */
    private array $prilohy = [];
    /**
     * @var array<int, array{soubor: string, cid: string}>
     */
    private array $obrazkyInline = [];
    private ?string $sablona = null;
    private ?Jazyk $jazykSablony = null;
    /**
     * @var string[]
     */
    private array $skrytoVLogu = [];

    public function __construct(
        private readonly SystemoveNastaveni $systemoveNastaveni,
        private string $text = '',
        private readonly ?MailLogger $mailLogger = null,
    ) {
    }

    public function adresat(string $adresat): self
    {
        $this->adresati[] = $adresat;

        return $this;
    }

    public function adresati(array $adresati): self
    {
        $this->adresati = $adresati;

        return $this;
    }

    public function odesilatel(Address $odesilatel): self
    {
        $this->odesilatel = $odesilatel;

        return $this;
    }

    /**
     * The format it is sent in when the caller of odeslat() does not choose one - for an e-mail
     * from a template the template decides.
     */
    public function format(string $format): self
    {
        $this->format = $format;

        return $this;
    }

    /**
     * The code of the e-mail template the message comes from and the language of its wording, kept in the log of sent
     * mails so they can be counted per template.
     */
    public function sablona(KodEmailoveSablonyEnum $kod, Jazyk $jazyk = Jazyk::CESTINA): self
    {
        $this->sablona      = $kod->value;
        $this->jazykSablony = $jazyk;

        return $this;
    }

    /**
     * Text, který se v logu odeslaných mailů nahradí SKRYTO_V_LOGU, třeba token v odkazu na obnovu hesla, se kterým
     * by si kdokoli s přístupem k logu nastavil cizí heslo. Adresát dostane mail beze změny.
     */
    public function skrytVLogu(string $text): self
    {
        if ($text !== '') {
            $this->skrytoVLogu[] = $text;
        }

        return $this;
    }

    /**
     * Odešle sestavenou zprávu.
     *
     * @return bool jestli se zprávu podařilo odeslat
     */
    public function odeslat(?string $format = null)
    {
        $format ??= $this->format ?? self::FORMAT_HTML;
        $predmet = $this->pridejPrefixPodleProstredi($this->dejPredmet());
        $mail = (new Email())
            ->from($this->odesilatelSPrefixemProstredi())
            ->subject($predmet);
        $body = $this->pridejPrefixPodleProstredi($this->dejText());
        $mail->text(strip_tags($body));
        if ($format === self::FORMAT_HTML) {
            $mail->html($body);
            foreach ($this->obrazkyInline as $obrazek) {
                if ($obrazek['soubor'] !== '' && is_file($obrazek['soubor'])) {
                    $mail->embedFromPath($obrazek['soubor'], $obrazek['cid']);
                }
            }
        }

        $odeslano = false;

        $adresatiDoSouboru = $this->adresatiDoSouboru();
        if ($adresatiDoSouboru) {
            $mail->addBcc(...$adresatiDoSouboru);
            $odeslano = $this->zalogovatDo(MAILY_DO_SOUBORU, $mail->toString()) || $odeslano;
            $this->zalogujOdeslani($predmet, $format, $adresatiDoSouboru, $mail);
        }
        $adresati = $this->adresatiPovoleniPodleRoli();
        if ($adresati) {
            $mail->addBcc(...$adresati);
            foreach ($this->prilohy as $priloha) {
                if ($priloha['soubor'] === '') {
                    continue;
                }
                // Dočasné soubory příloh nemají příponu, takže by typ vyšel jako
                // octet-stream a klient by obrázek nenabídl k zobrazení. Bereme ho
                // z názvu přílohy, který příponu má.
                $mail->attachFromPath(
                    $priloha['soubor'],
                    $priloha['nazev'],
                    self::typPrilohyPodleNazvu((string)$priloha['nazev']),
                );
            }
            $mailer = new Mailer($this->mailerTransport());
            try {
                $mailer->send($mail);
                $odeslano = true;
                $this->zalogujOdeslani($predmet, $format, $adresati, $mail);
            } catch (\Throwable $chyba) {
                sleep(1); //ratelimiting
                try {
                    $mailer->send($mail);
                    $odeslano = true;
                    $this->zalogujOdeslani($predmet, $format, $adresati, $mail);
                } catch (\Throwable $chyba) {
                    $this->zalogujOdeslani($predmet, $format, $adresati, $mail, $chyba->getMessage());
                    throw $chyba;
                }
            }
        }

        return $odeslano;
    }

    private function zalogujOdeslani(
        string $predmet,
        string $format,
        array $adresati,
        Email $mail,
        ?string $chyba = null,
    ): void {
        $mailLogger = $this->mailLogger ?? MailLogger::zGlobals();
        $pocetPriloh = 0;
        foreach ($this->prilohy as $priloha) {
            if ($priloha['soubor'] !== '') {
                ++$pocetPriloh;
            }
        }
        $mailDoLogu = $this->mailDoLogu($mail);
        $teloHtml = $mailDoLogu->getHtmlBody();
        $mailLogger->zalogujOdeslani(
            predmet: $predmet,
            format: $format,
            adresati: $adresati,
            pocetPriloh: $pocetPriloh,
            telo: $mailDoLogu->toString(),
            teloHtml: is_string($teloHtml)
                ? $teloHtml
                : null,
            chyba: $chyba,
            sablona: $this->sablona,
            rocnik: $this->systemoveNastaveni->rocnik(),
            jazyk: $this->jazykSablony?->value,
        );
    }

    /**
     * Kopie mailu do logu s texty ze skrytVLogu() nahrazenými. Nahrazuje se v tělech ještě před zakódováním kopie, aby
     * skrytý text nerozdělilo zalomení řádku v quoted-printable a neprošel do logu nenahrazený.
     */
    private function mailDoLogu(Email $mail): Email
    {
        if ($this->skrytoVLogu === []) {
            return $mail;
        }
        $kopie = clone $mail;
        $text = $mail->getTextBody();
        if (is_string($text)) {
            $kopie->text(str_replace($this->skrytoVLogu, self::SKRYTO_V_LOGU, $text));
        }
        $html = $mail->getHtmlBody();
        if (is_string($html)) {
            $kopie->html(str_replace($this->skrytoVLogu, self::SKRYTO_V_LOGU, $html));
        }

        return $kopie;
    }

    private function vychoziOdesilatel(): Address
    {
        return new Address(self::VYCHOZI_EMAIL_ODESILATELE, 'GameCon');
    }

    private function odesilatelSPrefixemProstredi(): Address
    {
        $odesilatel = $this->odesilatel ?? $this->vychoziOdesilatel();
        $prefix = $this->systemoveNastaveni->prefixPodleProstredi();
        if ($prefix === '') {
            return $odesilatel;
        }
        $jmeno = $odesilatel->getName();

        return new Address(
            $odesilatel->getAddress(),
            $jmeno === ''
                ? $prefix
                : $prefix . ' ' . $jmeno,
        );
    }

    private function pridejPrefixPodleProstredi(string $text): string
    {
        $prefix = $this->systemoveNastaveni->prefixPodleProstredi();

        if ($prefix === '') {
            return $text;
        }
        if (preg_match('~^\s*<html>\s*<body>~i', $text)) {
            return preg_replace('~^\s*<html>\s*<body>~i', '$0' . $prefix . ' ', $text);
        }

        return $prefix . ' ' . $text;
    }

    private function mailerTransport(): Transport\TransportInterface
    {
        if (! defined('MAILER_DSN')) {
            /*
             * Návod @link https://symfony.com/doc/current/mailer.html#transport-setup
             * SMTP server: smtp.gmail.com:465
             */
            throw new ChybiEmailoveNastaveni("Pro odeslání emailu je třeba nastavit konstantu 'MAILER_DSN'");
        }

        return Transport::fromDsn(MAILER_DSN);
    }

    /**
     * The recipients that on this environment only get the message written to a file, it is not delivered to them.
     *
     * @return array<int|string, string>
     */
    public function adresatiDoSouboru(): array
    {
        if (! defined('MAILY_DO_SOUBORU') || ! MAILY_DO_SOUBORU) {
            return [];
        }

        return array_diff($this->adresati, $this->adresatiPovoleniPodleRoli());
    }

    private function adresatiPovoleniPodleRoli(): array
    {
        if (! defined('MAILY_DO_SOUBORU') || ! MAILY_DO_SOUBORU) {
            return $this->adresati;
        }
        if (! defined('MAILY_ROLIM') || ! MAILY_ROLIM) {
            return [];
        }
        $povoleniPodleRoli = [];
        foreach ($this->adresati as $adresat) {
            if (! preg_match('~(?<email>[^@\s<>]+@[^@\s<>]+)~', $adresat, $matches)) {
                continue;
            }
            $email = $matches['email'];
            $uzivatel = \Uzivatel::zEmailu($email);
            if (! $uzivatel) {
                continue;
            }
            foreach ((array) MAILY_ROLIM as $role) {
                if ($uzivatel->maRoli($role)) {
                    $povoleniPodleRoli[] = $adresat;
                    break;
                }
            }
        }

        return $povoleniPodleRoli;
    }

    public function predmet(string $predmet): self
    {
        $this->predmet = $predmet;

        return $this;
    }

    public function text(string $text): self
    {
        $this->text = $text;

        return $this;
    }

    private function zalogovatDo(string $soubor, string $obsah)
    {
        return file_put_contents($soubor, $obsah, FILE_APPEND);
    }

    public function dejText(): string
    {
        return $this->text;
    }

    public function dejPredmet(): string
    {
        return $this->predmet;
    }

    /**
     * Vloží obrázek přímo do těla mailu (multipart/related) a zpřístupní ho
     * v HTML přes `<img src="cid:$cid">`. Na rozdíl od odkazu na URL ho klient
     * zobrazí i bez „načíst obrázky" (Gmail, Outlook, Apple Mail, …).
     */
    public function obrazekInline(string $cesta, string $cid): self
    {
        $this->obrazkyInline[] = [
            'soubor' => $cesta,
            'cid'    => $cid,
        ];

        return $this;
    }

    private static function typPrilohyPodleNazvu(string $nazev): ?string
    {
        $pripona = strtolower(pathinfo($nazev, PATHINFO_EXTENSION));

        return (new MimeTypes())->getMimeTypes($pripona)[0] ?? null;
    }

    public function prilohaSoubor(string $cesta): self
    {
        $this->prilohy[] = [
            'soubor' => $cesta,
            'nazev'  => basename($cesta),
        ];

        return $this;
    }

    public function prilohaNazev(string $nazev): self
    {
        if ($this->prilohy === []) {
            $this->prilohy[] = [
                'soubor' => '',
                'nazev'  => $nazev,
            ];

            return $this;
        }

        $posledniPriloha = array_key_last($this->prilohy);
        if ($posledniPriloha !== null) {
            $this->prilohy[$posledniPriloha]['nazev'] = $nazev;
        }

        return $this;
    }
}
