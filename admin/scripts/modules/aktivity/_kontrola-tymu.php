<?php

declare(strict_types=1);

use Gamecon\Aktivita\AktivitaTym;
use Gamecon\XTemplate\XTemplate;

/** Provede kontrolu stavu týmů a vyrenderuje výsledky do šablony. */
function renderujVysledkyKontrolyTymu(XTemplate $tpl): void
{
    $tymyBezAktivity = array_map(
        static fn(AktivitaTym $tym) => [
            'id'         => $tym->getId(),
            'nazev'      => $tym->getNazev() ?? '',
            'pocetClenu' => $tym->pocetClenu(),
        ],
        AktivitaTym::tymyBezAktivity(),
    );

    $pripraveneBezKapitana = array_map(
        static function (AktivitaTym $tym): array {
            $aktivity = $tym->dalsiAktivity();
            $aktivitaNazev = $aktivity ? reset($aktivity)->nazev() : '';
            $clenove = array_map(
                static fn(\Uzivatel $clen) => [
                    'id'    => $clen->id(),
                    'nick'  => $clen->nick(),
                    'jmeno' => $clen->jmenoNaWebu(),
                ],
                $tym->clenoveTymu(),
            );
            return [
                'id'       => $tym->getId(),
                'nazev'    => $tym->getNazev() ?? '',
                'aktivita' => $aktivitaNazev,
                'clenove'  => $clenove,
            ];
        },
        AktivitaTym::pripraveneTymyBezKapitana(),
    );

    $spatnaKola          = AktivitaTym::tymySPatnymKolemTurnaje();
    $hraciNeprihlaseni   = AktivitaTym::hraciNeprihlaseniNaAktivityTymu();
    $hraciSPatnymTymem   = AktivitaTym::hraciSPatnymTymem();

    $maNejakeChyby = false;

    if ($tymyBezAktivity) {
        $maNejakeChyby = true;
        $tpl->assign('pocetTymyBezAktivity', count($tymyBezAktivity));
        foreach ($tymyBezAktivity as $tym) {
            $tpl->assign([
                'tba_id'         => $tym['id'],
                'tba_nazev'      => htmlspecialchars((string) $tym['nazev'], ENT_QUOTES),
                'tba_pocetClenu' => $tym['pocetClenu'],
            ]);
            $tpl->parse('tymy.kontrolaVysledky.tymyBezAktivity.tymBezAktivity');
        }
        $tpl->parse('tymy.kontrolaVysledky.tymyBezAktivity');
    }

    if ($pripraveneBezKapitana) {
        $maNejakeChyby = true;
        $tpl->assign('pocetPripraveneBezKapitana', count($pripraveneBezKapitana));
        foreach ($pripraveneBezKapitana as $tym) {
            $tpl->assign([
                'pbk_id'       => $tym['id'],
                'pbk_nazev'    => htmlspecialchars((string) $tym['nazev'], ENT_QUOTES),
                'pbk_aktivita' => htmlspecialchars((string) $tym['aktivita'], ENT_QUOTES),
            ]);
            foreach ($tym['clenove'] as $clen) {
                $tpl->assign([
                    'cbk_id'    => $clen['id'],
                    'cbk_nick'  => htmlspecialchars((string) $clen['nick'], ENT_QUOTES),
                    'cbk_jmeno' => htmlspecialchars((string) $clen['jmeno'], ENT_QUOTES),
                ]);
                $tpl->parse('tymy.kontrolaVysledky.pripraveneBezKapitana.tymBezKapitana.clenBezKapitana');
            }
            $tpl->parse('tymy.kontrolaVysledky.pripraveneBezKapitana.tymBezKapitana');
        }
        $tpl->parse('tymy.kontrolaVysledky.pripraveneBezKapitana');
    }

    if ($spatnaKola) {
        $maNejakeChyby = true;
        $tpl->assign('pocetSpatnaKola', count($spatnaKola));
        foreach ($spatnaKola as $tym) {
            $tpl->assign([
                'sk_id'       => $tym['id'],
                'sk_nazev'    => htmlspecialchars((string) $tym['nazev'], ENT_QUOTES),
                'sk_aktivita' => htmlspecialchars((string) $tym['aktivita'], ENT_QUOTES),
            ]);
            foreach ($tym['kola'] as $kolo) {
                $pocetPrihlasenych = count(array_filter($kolo['aktivity'], fn($a) => $a['prihlasena']));
                $tpl->assign([
                    'koloSloupec_cislo' => $kolo['cislo'],
                    'koloSloupec_cas'   => $kolo['cas'],
                    'koloSloupec_trida' => $pocetPrihlasenych !== 1 ? 'tymy-kola-sloupec--chyba' : 'tymy-kola-sloupec--ok',
                ]);
                if ($kolo['aktivity'] === []) {
                    $tpl->parse('tymy.kontrolaVysledky.spatnaKolaTurnaje.tymSpatnaKola.koloSloupec.koloPrazdne');
                } else {
                    foreach ($kolo['aktivity'] as $aktivita) {
                        $tpl->assign([
                            'koloAktivita_id'    => $aktivita['id'],
                            'koloAktivita_nazev' => htmlspecialchars((string) $aktivita['nazev'], ENT_QUOTES),
                        ]);
                        if ($aktivita['prihlasena']) {
                            $tpl->parse('tymy.kontrolaVysledky.spatnaKolaTurnaje.tymSpatnaKola.koloSloupec.koloAktivitaPrihlasena');
                        } else {
                            $tpl->parse('tymy.kontrolaVysledky.spatnaKolaTurnaje.tymSpatnaKola.koloSloupec.koloAktivitaNeprihlasena');
                        }
                    }
                }
                $tpl->parse('tymy.kontrolaVysledky.spatnaKolaTurnaje.tymSpatnaKola.koloSloupec');
            }
            $tpl->parse('tymy.kontrolaVysledky.spatnaKolaTurnaje.tymSpatnaKola');
        }
        $tpl->parse('tymy.kontrolaVysledky.spatnaKolaTurnaje');
    }

    if ($hraciNeprihlaseni) {
        $maNejakeChyby = true;
        $tpl->assign('pocetHraciNeprihlaseni', count($hraciNeprihlaseni));
        foreach ($hraciNeprihlaseni as $hrac) {
            $tpl->assign([
                'hn_nick'           => htmlspecialchars((string) $hrac['nick'], ENT_QUOTES),
                'hn_jmeno'          => htmlspecialchars((string) $hrac['jmeno'], ENT_QUOTES),
                'hn_tymId'          => $hrac['idTymu'],
                'hn_tymNazev'       => htmlspecialchars((string) $hrac['nazevTymu'], ENT_QUOTES),
                'hn_aktivita'       => htmlspecialchars((string) $hrac['aktivita'], ENT_QUOTES),
                'hn_chybiPrihlaska' => htmlspecialchars((string) $hrac['chybiPrihlaska'], ENT_QUOTES),
            ]);
            $tpl->parse('tymy.kontrolaVysledky.hraciNeprihlaseni.hracNeprihlaseni');
        }
        $tpl->parse('tymy.kontrolaVysledky.hraciNeprihlaseni');
    }

    if ($hraciSPatnymTymem) {
        $maNejakeChyby = true;
        $tpl->assign('pocetHraciSPatnymTymem', count($hraciSPatnymTymem));
        foreach ($hraciSPatnymTymem as $hrac) {
            $tpl->assign([
                'hspt_nick'        => htmlspecialchars((string) $hrac['nick'], ENT_QUOTES),
                'hspt_jmeno'       => htmlspecialchars((string) $hrac['jmeno'], ENT_QUOTES),
                'hspt_aktivita'    => htmlspecialchars((string) $hrac['aktivita'], ENT_QUOTES),
                'hspt_chyba'       => htmlspecialchars((string) $hrac['chyba'], ENT_QUOTES),
                'hspt_idUzivatele' => $hrac['idUzivatele'],
                'hspt_idAktivity'  => $hrac['idAktivity'],
            ]);
            $tpl->parse('tymy.kontrolaVysledky.hraciSPatnymTymem.hracSPatnymTymem');
        }
        $tpl->parse('tymy.kontrolaVysledky.hraciSPatnymTymem');
    }

    if (!$maNejakeChyby) {
        $tpl->parse('tymy.kontrolaVysledky.kontrolaOk');
    }

    $tpl->parse('tymy.kontrolaVysledky');
}
