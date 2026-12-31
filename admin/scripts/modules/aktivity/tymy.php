<?php

declare(strict_types=1);

/**
 * nazev: Týmy
 * ikona: people-group
 * pravo: 102
 * submenu_group: 3
 * submenu_order: 2
 *
 * @var Uzivatel $u
 * @var \Gamecon\SystemoveNastaveni\SystemoveNastaveni $systemoveNastaveni
 */

use Gamecon\Aktivita\AktivitaTym;
use Gamecon\Cas\DateTimeCz;
use Gamecon\XTemplate\XTemplate;

require_once __DIR__ . '/_tymy-akce.php';
require_once __DIR__ . '/_kontrola-tymu.php';

zpracujAkciTymu($u, $systemoveNastaveni);

$tpl = new XTemplate(__DIR__ . '/tymy.xtpl');

$kontrolaAktivni = (bool)get('kontrolaStavuTymu');

$tpl->assign([
    'kontrola_btn_trida' => $kontrolaAktivni ? 'tlacitko tymy-kontrola-btn tymy-kontrola-btn--aktivni' : 'tlacitko tymy-kontrola-btn',
    'kontrola_btn_href'  => $kontrolaAktivni ? 'aktivity/tymy' : 'aktivity/tymy?kontrolaStavuTymu=1',
]);

if ($kontrolaAktivni) {
    renderujVysledkyKontrolyTymu($tpl);
}

// Všechny teamové aktivity ročníku
$aktivity = dbQuery(<<<SQL
    SELECT id_akce, nazev_akce, team_min, team_max, team_kapacita
    FROM akce_seznam
    WHERE rok = $0
      AND teamova = 1
    ORDER BY zacatek, nazev_akce
    SQL,
    [0 => ROCNIK],
);

while ($aktivitaRow = mysqli_fetch_assoc($aktivity)) {
    $idAkce = (int)$aktivitaRow['id_akce'];

    $vsechnyTymyAktivity = AktivitaTym::vsechnyTymyAktivity($idAkce);
    $pocetTymu           = count($vsechnyTymyAktivity);
    $pocetClenuvCelkem   = array_sum(array_map(fn($tym) => $tym->pocetClenu(), $vsechnyTymyAktivity));

    $kapacitaTymu = $aktivitaRow['team_kapacita'] !== null
        ? $pocetTymu . '/' . $aktivitaRow['team_kapacita']
        : (string)$pocetTymu;

    $minMax = '';
    if ($aktivitaRow['team_min'] !== null || $aktivitaRow['team_max'] !== null) {
        $minMax = ' &nbsp;|&nbsp; členů na tým: ' . ($aktivitaRow['team_min'] ?? '?') . '–' . ($aktivitaRow['team_max'] ?? '∞');
    }

    $tpl->assign([
        'nazevAktivity'     => htmlspecialchars((string) $aktivitaRow['nazev_akce'], ENT_QUOTES),
        'nazevAktivityProMail' => rawurlencode((string) $aktivitaRow['nazev_akce']),
        'kapacitaTymu'      => $kapacitaTymu,
        'pocetClenuvCelkem' => $pocetClenuvCelkem,
        'minMaxClenu'       => $minMax,
    ]);

    if ($vsechnyTymyAktivity === []) {
        $tpl->parse('tymy.aktivita.zadneTymy');
    } else {
        foreach ($vsechnyTymyAktivity as $aktivitaTym) {
            $idKapitana = $aktivitaTym->idKapitana();
            $kapitan    = Uzivatel::zId($idKapitana);
            $clenove    = $aktivitaTym->clenoveTymu();
            $obsazenost = count($clenove) . '/' . ($aktivitaTym->limitTymu() ?? '∞');
            $zalozen    = $aktivitaTym->casZalozeniMs()
                ? DateTimeCz::zTimestampu(intdiv($aktivitaTym->casZalozeniMs(), 1000))->format('j.n. H:i')
                : '–';

            $tpl->assign([
                'id'         => $aktivitaTym->getId(),
                'nazev'      => htmlspecialchars((string) ($aktivitaTym->getNazev() ?: '(bez názvu)'), ENT_QUOTES),
                'nazevProMail' => rawurlencode($aktivitaTym->getNazev() ?: '(bez názvu)'),
                'kapitan'    => htmlspecialchars((string) ($kapitan->login() . ' (' . $kapitan->krestniJmeno() . ' ' . $kapitan->prijmeni() . ')'), ENT_QUOTES),
                'obsazenost' => $obsazenost,
                'verejny'    => $aktivitaTym->jeVerejny() ? 'veřejný' : 'soukromý',
                'zalozen'    => $zalozen,
            ]);

            $maily = [];
            foreach ($clenove as $clen) {
                $jeKapitan = $clen->id() === $idKapitana;
                $tpl->assign([
                    'nick'       => htmlspecialchars((string) $clen->login(), ENT_QUOTES),
                    'jmeno'      => htmlspecialchars((string) ($clen->krestniJmeno() . ' ' . $clen->prijmeni()), ENT_QUOTES),
                    'mail'       => htmlspecialchars((string) $clen->mail(), ENT_QUOTES),
                    'je_kapitan' => $jeKapitan ? ' (kapitán)' : '',
                    'trida'      => $jeKapitan ? ' class="kapitan"' : '',
                ]);
                $tpl->parse('tymy.aktivita.tym.clenove.clen');
                $maily[] = $clen->mail();
            }
            if ($maily) {
                $tpl->assign('maily', htmlspecialchars((string) implode('; ', $maily), ENT_QUOTES));
                $tpl->parse('tymy.aktivita.tym.clenove');
            }

            $smíZamykat = $u->jeSefInfopultu();
            $tpl->assign([
                'zamceni_name'     => $aktivitaTym->jeZamceny() ? 'odemknoutTym' : 'zamknoutTym',
                'zamceni_label'    => $aktivitaTym->jeZamceny() ? 'Odemknout tým' : 'Zamknout tým',
                'zamceni_disabled' => $smíZamykat ? '' : 'disabled',
                'zamceni_title'    => $smíZamykat ? '' : 'Zamykání/odemykání týmu může provádět pouze Šéf infopultu',
            ]);
            $tpl->parse('tymy.aktivita.tym.zamceniTlacitko');

            $tpl->parse('tymy.aktivita.tym');
        }
    }

    $tpl->parse('tymy.aktivita');
}

$tpl->parse('tymy');
$tpl->out('tymy');
