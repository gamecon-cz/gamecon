<?php

declare(strict_types=1);

namespace Gamecon\Uzivatel;

use Gamecon\Aktivita\TypAktivity;
use Gamecon\Jazyk\Jazyk;
use Gamecon\Role\Role;
use Gamecon\Web\BezpecneHtml;
use Gamecon\Web\FotkaUzivatele;
use Gamecon\Web\NahravaniObrazku;
use Gamecon\XTemplate\XTemplate;

/**
 * Medailonek v Nastavení na webu: vypravěč, organizátor nebo vedoucí netechnické aktivity si v něm sám upraví text
 * o sobě (česky i anglicky, @see TextOSobe) a fotku, které web ukazuje na jeho stránce /<id>. Organizátor totéž dělá
 * za kohokoli v adminu (Aktivity → Medailonky). Uživatel je vždy ten přihlášený, formuláře žádné ID neposílají.
 * Texty sekce jsou z katalogu překladů, pod /en/ je celá anglicky.
 */
final class MedailonekVNastaveni
{
    public const string POST_ULOZIT = 'ulozitMedailonek';
    public const string POST_O_SOBE = 'medailonekOSobe';
    public const string POST_O_SOBE_EN = 'medailonekOSobeEn';
    /**
     * Medailonek je krátké představení; delší text by na stránce vypravěče a v přehledu nikdo nečetl a limit brání
     * i zneužití jako úložiště (sloupce jsou LONGTEXT, samy nic neomezí)
     */
    public const int MAX_DELKA_TEXTU = 10000;
    private const string KOTVA = 'medailonek';

    private ?bool $dostupny = null;
    private ?bool $maStrankuVypravece = null;
    private Medailonek|false|null $medailonek = null;
    private MedailonekKeSchvaleni|false|null $keSchvaleni = null;
    private ?FotkaUzivatele $fotka = null;

    public function __construct(
        private readonly \Uzivatel $uzivatel,
        private readonly int $rocnik,
    ) {
    }

    /**
     * Smí si uživatel medailonek upravit? Organizátor, vypravěč (letos role, nebo letos či dřív vedl netechnickou
     * aktivitu, ať si stránku může opravit) a kdo už medailonek má. Ostatním by sekce jen překážela a uložením by si
     * navíc založili veřejnou stránku /<id>. Ne podle @see Medailonek::maStrankuVypravece(): stránku má i ten, kdo vede
     * jen technickou aktivitu, která ještě neproběhla, vypravěč ale není.
     */
    public function isDostupny(): bool
    {
        return $this->dostupny ??= $this->uzivatel->jeOrganizator()
            || $this->uzivatel->maRoli(Role::LETOSNI_VYPRAVEC($this->rocnik))
            || $this->getMedailonek() !== null
            || $this->vedlNetechnickouAktivitu();
    }

    /**
     * Obslouží formuláře z @see getHtml(). Po akci přesměruje zpět na sekci a skončí, jinak nedělá nic.
     */
    public function zpracujPost(): void
    {
        // PHP příliš velký požadavek zahodí celý, formulář fotky by se pak nepoznal; jiný soubor stránka nenahrává
        NahravaniObrazku::hlidejPrilisVelkyPozadavek($this->getNavrat());
        $ulozitText = post(self::POST_ULOZIT) !== null;
        $fotka = FotkaUzivatele::isOdeslanyFormular();
        if (! $ulozitText && ! $fotka) {
            return;
        }
        if (! $this->isDostupny()) {
            // sekci neviděl, formulář mohl zůstat otevřený z doby, kdy byl vypravěčem
            \Chyba::nastav(htmlspecialchars(\t('medailonek.chyba.jen_vypravec')), \Chyba::CHYBA);
            back(urlWebu('registrace'));
        }
        if ($fotka) {
            // stránka /<id> se ukáže jen s medailonkem nebo aktivitou, fotka bez ní by nebyla vidět
            $this->getFotka()->zpracujPost($this->getNavrat(), fn () => $this->zalozMedailonek());
        }
        $this->ulozText();
    }

    public function getHtml(): string
    {
        if (! $this->isDostupny()) {
            return '';
        }
        $medailonek = $this->getMedailonek();
        $keSchvaleni = $this->getKeSchvaleni();
        $cekajici = $keSchvaleni?->isCekajici()
            ? $keSchvaleni
            : null;
        $fotka = $this->getFotka();
        // co čeká na schválení, jinak co je na webu
        $text = $cekajici->text ?? $medailonek?->getTextOSobe() ?? new TextOSobe('', '');
        $urlStranky = htmlspecialchars(urlWebu((string) $this->uzivatel->id()));
        $template = new XTemplate(__DIR__ . '/medailonek-v-nastaveni.xtpl');
        $template->assign([
            'kotva'             => self::KOTVA,
            'stranka'           => htmlSVlozkami(
                \t('medailonek.stranka', ['adresa' => znackaVlozky('adresa')]),
                ['adresa' => '<a class="medailonekVNastaveni_adresa" href="' . $urlStranky . '" target="_blank" rel="noopener">' . $urlStranky . '</a>'],
            ),
            'budouciStranka'    => htmlSVlozkami(
                \t('medailonek.budouci_stranka', ['adresa' => znackaVlozky('adresa')]),
                ['adresa' => '<span class="medailonekVNastaveni_adresa">' . $urlStranky . '</span>'],
            ),
            'nahled'            => htmlspecialchars($fotka->getNahled()),
            'postAkce'          => FotkaUzivatele::POST_AKCE,
            'akceNahrat'        => FotkaUzivatele::AKCE_NAHRAT,
            'akceSmazat'        => FotkaUzivatele::AKCE_SMAZAT,
            'postSoubor'        => FotkaUzivatele::POST_SOUBOR,
            'accept'            => htmlspecialchars($fotka->getAccept()),
            'napovedaFotky'     => htmlspecialchars(\t('medailonek.fotka.napoveda', ['limit' => $fotka->getPopisFormatuAVelikostiVJazyce()])),
            'nemaFotku'         => htmlSVlozkami(
                \t('medailonek.fotka.nema', ['nemas' => znackaVlozky('nemas')]),
                ['nemas' => '<b>' . htmlspecialchars(\t('medailonek.fotka.nemas')) . '</b>'],
            ),
            // do JavaScriptu v atributu: JSON řetězec, escapovaný pro atribut
            'potvrzeniSmazani'  => htmlspecialchars(json_encode(\t('medailonek.fotka.smazat_potvrzeni'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
            'altFotky'          => htmlspecialchars($fotka->maFotku()
                ? \t('medailonek.fotka.alt_tvoje')
                : \t('medailonek.fotka.alt_vychozi')),
            'postUlozit'        => self::POST_ULOZIT,
            'postOSobe'         => self::POST_O_SOBE,
            'postOSobeEn'       => self::POST_O_SOBE_EN,
            'maxDelka'          => self::MAX_DELKA_TEXTU,
            'oSobe'             => htmlspecialchars($text->cesky),
            'oSobeEn'           => htmlspecialchars($text->anglicky),
            'napovedaMarkdownu' => htmlSVlozkami(
                \t('medailonek.markdown.napoveda', [
                    'tucne'   => znackaVlozky('tucne'),
                    'kurziva' => znackaVlozky('kurziva'),
                    'odkaz'   => znackaVlozky('odkaz'),
                ]),
                [
                    'tucne'   => '<code>' . htmlspecialchars(\t('medailonek.markdown.tucne')) . '</code>',
                    'kurziva' => '<code>' . htmlspecialchars(\t('medailonek.markdown.kurziva')) . '</code>',
                    'odkaz'   => '<code>' . htmlspecialchars(\t('medailonek.markdown.odkaz')) . '</code>',
                ],
            ),
        ]);
        $this->parsujStav($template, $keSchvaleni, $medailonek);
        $this->parsujNahledTextu($template, $cekajici, $medailonek);
        $template->parse($this->maStrankuVypravece()
            ? 'medailonek.stranka'
            : 'medailonek.budouciStranka');
        if ($fotka->maFotku()) {
            $template->parse('medailonek.maFotku');
            $template->parse('medailonek.smazatFotku');
        } else {
            $template->parse('medailonek.nemaFotku');
        }
        $template->parse('medailonek');

        return $template->text('medailonek');
    }

    /**
     * Stav textu: čeká na schválení, nebo schválený (i text, který napsal organizátor v adminu). Bez textu žádný.
     */
    private function parsujStav(XTemplate $template, ?MedailonekKeSchvaleni $keSchvaleni, ?Medailonek $medailonek): void
    {
        if ($keSchvaleni?->isCekajici()) {
            $template->assign('cekaPopis', htmlspecialchars(\t('medailonek.ceka.popis', [
                'pohlavi'  => $this->uzivatel->pohlavi(),
                'odeslano' => $keSchvaleni->odeslano,
            ])));
            $template->parse('medailonek.ceka');

            return;
        }
        if ($keSchvaleni !== null || ! ($medailonek?->getTextOSobe()->isPrazdny() ?? true)) {
            $template->assign('schvaleno', htmlspecialchars($keSchvaleni?->schvaleno !== null
                ? \t('medailonek.schvaleno.kdy', ['schvaleno' => $keSchvaleni->schvaleno])
                : \t('medailonek.schvaleno.nadpis')));
            $template->parse('medailonek.schvaleno');
        }
    }

    /**
     * Texty, jak je ukáže stránka vypravěče, každý jazyk zvlášť: odeslané, dokud čekají na schválení, jinak zveřejněné.
     * Markdown vypravěč píše naslepo (jedno odřádkování odstavec nerozdělí), takhle po odeslání vidí výsledek a může ho
     * opravit dřív, než ho organizátor schválí. Bez textu žádný.
     */
    private function parsujNahledTextu(XTemplate $template, ?MedailonekKeSchvaleni $cekajici, ?Medailonek $medailonek): void
    {
        $text = $cekajici->text ?? $medailonek?->getTextOSobe();
        $maNahled = false;
        foreach (Jazyk::cases() as $jazyk) {
            $html = $text?->getHtml($jazyk) ?? '';
            if (trim($html) === '') {
                continue;
            }
            $template->assign([
                'jazykNahledu'       => $jazyk->value,
                'nazevJazykaNahledu' => htmlspecialchars(match ($jazyk) {
                    Jazyk::CESTINA    => \t('medailonek.nahled.cesky'),
                    Jazyk::ANGLICTINA => \t('medailonek.nahled.anglicky'),
                }),
                'nahledTextu'        => $html,
            ]);
            $template->parse('medailonek.nahledTextu.jazyk');
            $maNahled = true;
        }
        if (! $maNahled) {
            return;
        }
        $template->parse($cekajici !== null
            ? 'medailonek.nahledTextu.ceka'
            : 'medailonek.nahledTextu.zverejneny');
        $template->parse('medailonek.nahledTextu');
    }

    private function getKeSchvaleni(): ?MedailonekKeSchvaleni
    {
        if ($this->keSchvaleni === null) {
            $this->keSchvaleni = MedailonekKeSchvaleni::zUzivatele((int) $this->uzivatel->id()) ?? false;
        }

        return $this->keSchvaleni ?: null;
    }

    private function ulozText(): void
    {
        $oSobe = $this->textZFormulare(self::POST_O_SOBE);
        $oSobeEn = $this->textZFormulare(self::POST_O_SOBE_EN);
        if ($oSobe === null && $oSobeEn === null) {
            back($this->getNavrat());
        }
        $cekajici = $this->getKeSchvaleni()?->isCekajici()
            ? $this->getKeSchvaleni()
            : null;
        $puvodni = $cekajici->text ?? $this->getMedailonek()?->getTextOSobe() ?? new TextOSobe('', '');
        // pole, které formulář neposlal (stránka otevřená ze starší verze), zůstane, jak je
        $text = new TextOSobe($oSobe ?? $puvodni->cesky, $oSobeEn ?? $puvodni->anglicky);
        foreach (Jazyk::cases() as $jazyk) {
            // kontroly jen pro text, který vypravěč změnil: organizátor v adminu limity nemá a text, který formulář jen
            // poslal zpátky, prohlížeč nehlídá (maxlength platí jen pro psaní)
            $zmeneny = $this->zmenenyText($text->getMarkdown($jazyk), $puvodni->getMarkdown($jazyk));
            if (mb_strlen($zmeneny ?? '') > self::MAX_DELKA_TEXTU) {
                \Chyba::nastav(htmlspecialchars(\t('medailonek.chyba.dlouhy', ['max' => self::MAX_DELKA_TEXTU])), \Chyba::CHYBA);
                back($this->getNavrat());
            }
            if (BezpecneHtml::isPrilisVnoreny($zmeneny ?? '')) {
                \Chyba::nastav(
                    htmlspecialchars(\t('medailonek.chyba.prilis_vnoreny', ['max' => BezpecneHtml::MAX_VNORENI])),
                    \Chyba::CHYBA,
                );
                back($this->getNavrat());
            }
        }
        // na web text pustí až organizátor, @see MedailonekKeSchvaleni
        if (MedailonekKeSchvaleni::odesli((int) $this->uzivatel->id(), $text)) {
            \Chyba::nastav(htmlspecialchars(\t('medailonek.odeslano')), \Chyba::OZNAMENI);
        } elseif ($this->getMedailonek() === null) {
            // kdo medailonek ještě nemá, poslal prázdné texty, a stránku mu založí až text nebo fotka
            \Chyba::nastav(htmlspecialchars(\t('medailonek.prazdny')), \Chyba::OZNAMENI);
        } else {
            \Chyba::nastav(htmlspecialchars(\t('medailonek.stejny')), \Chyba::OZNAMENI);
        }
        back($this->getNavrat());
    }

    /**
     * @return string|null text, když se od původního liší; původní z adminu může mít jiné konce řádků
     */
    private function zmenenyText(?string $text, ?string $puvodni): ?string
    {
        return $text === null || $text === MedailonekKeSchvaleni::normalizujText((string) $puvodni)
            ? null
            : $text;
    }

    /**
     * @return string|null null, když formulář pole neposlal
     */
    private function textZFormulare(string $pole): ?string
    {
        $text = post($pole);

        return is_string($text)
            ? MedailonekKeSchvaleni::normalizujText($text)
            : null;
    }

    private function zalozMedailonek(): void
    {
        dbQuery(<<<'SQL'
INSERT IGNORE INTO medailonky (id_uzivatele, o_sobe, drd) VALUES ($0, '', '')
SQL,
            [
                0 => $this->uzivatel->id(),
            ],
        );
    }

    /**
     * Jen netechnickou, stejně jako přehled vypravěčů (@see PrehledVypravecu): kdo vede jen technickou nebo brigádnickou
     * aktivitu, vypravěč není. V jakémkoli stavu, i v přípravě, ať si vypravěč medailonek napíše dřív, než se aktivita
     * zveřejní, a v kterémkoli ročníku, ať si loňský vypravěč opraví svou stránku.
     */
    private function vedlNetechnickouAktivitu(): bool
    {
        return dbOneCol(<<<'SQL'
SELECT 1
FROM akce_organizatori
JOIN akce_seznam ON akce_seznam.id_akce = akce_organizatori.id_akce
WHERE akce_organizatori.id_uzivatele = $0
  AND akce_seznam.rok <= $1
  AND akce_seznam.typ NOT IN ($2)
LIMIT 1
SQL,
            [
                0 => $this->uzivatel->id(),
                1 => $this->rocnik,
                2 => TypAktivity::interniTypy(),
            ],
        ) !== null;
    }

    /**
     * Jednou za požadavek, ptá se databáze a sekce ji potřebuje dvakrát
     */
    private function maStrankuVypravece(): bool
    {
        return $this->maStrankuVypravece ??= Medailonek::maStrankuVypravece($this->uzivatel, $this->rocnik);
    }

    private function getMedailonek(): ?Medailonek
    {
        if ($this->medailonek === null) {
            $this->medailonek = Medailonek::zId((int) $this->uzivatel->id()) ?? false;
        }

        return $this->medailonek ?: null;
    }

    private function getFotka(): FotkaUzivatele
    {
        return $this->fotka ??= new FotkaUzivatele($this->uzivatel, zWebu: true);
    }

    private function getNavrat(): string
    {
        return urlWebu('registrace') . '#' . self::KOTVA;
    }
}
