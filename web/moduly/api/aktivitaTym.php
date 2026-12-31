<?php

/** @var Uzivatel|null $u */

use App\Service\AktivitaTymService;
use Gamecon\Aktivita\Aktivita;
use Gamecon\Aktivita\AktivitaTym;
use Gamecon\Role\Role;

$response = [];

$jsonConfig = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
header('Content-type: application/json');

// Na webu, kde se odhlásil nebo mu vypršelo přihlášení; v adminu nepřihlášeného odmítne už brána API.
// UI program bere 401 jako neúspěch s hláškou, prázdné tělo by nepřečetlo.
if (!$u) {
    http_response_code(401);
    echo json_encode(['error' => '401 Unauthorized'], $jsonConfig);
    return;
}

if(!isset($uPracovni)) {
    $uPracovni = $u;
}

$aktivitaId = array_key_exists('aktivitaId', $_GET)
    ? (int)$_GET['aktivitaId']
    : (int)($_POST['aktivitaId'] ?? -1);

// jinak by si kapitán připojil cizí turnaj (a odhlašoval z něj členy) nebo obsadil víc termínů jednoho kola
$zkontrolujAktivityTymu = static function (AktivitaTym $tym, array $idAktivit): void {
    $aktivityTymu = [];
    foreach ($tym->dalsiAktivity() as $aktivitaTymu) {
        $aktivityTymu[$aktivitaTymu->id()] = $aktivitaTymu;
    }
    foreach ($idAktivit as $idAktivity) {
        if (isset($aktivityTymu[$idAktivity])) {
            continue;
        }
        $nova = Aktivita::zId($idAktivity);
        $idTurnajuTymu = array_filter(array_map(static fn (Aktivita $aktivita) => $aktivita->idTurnaje(), $aktivityTymu));
        if (!$nova?->idTurnaje() || !in_array($nova->idTurnaje(), $idTurnajuTymu)) {
            throw new Chyba('Tato aktivita k turnaji týmu nepatří');
        }
        foreach ($aktivityTymu as $pripojena) {
            if ($pripojena->idTurnaje() === $nova->idTurnaje() && $pripojena->turnajKolo() === $nova->turnajKolo()) {
                throw new Chyba('Z jednoho kola turnaje lze vybrat jen jeden termín');
            }
        }
        $aktivityTymu[$idAktivity] = $nova;
    }
};

// POST akce
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $akce   = $_POST['akce'] ?? '';
        $idTymu = (int)($_POST['idTymu'] ?? 0);
        $tym = null;
        if ($idTymu) {
            $tym = AktivitaTym::najdi($idTymu);
            $tym->zkontrolujZeJeKapitan($uPracovni->id());
            $tym->zkontrolujZeNeniZamceny();
        }
        $response['úspěch'] = true;

        if ($akce === 'nastavVerejnost') {
            $verejny = (bool)(int)($_POST['verejny'] ?? 0);
            $tym->nastavVerejnost($verejny);
        } elseif ($akce === 'pregenerujKod') {
            $response['novyKod'] = $tym->pregenerujKod();
        } elseif ($akce === 'odhlasClena') {
            $idClena = (int)($_POST['idClena'] ?? 0);
            if ($idClena === $uPracovni->id()) {
                throw new Chyba('Kapitán nemůže odebrat sám sebe — použij tlačítko Odhlásit');
            }
            $aktivita = Aktivita::zId($aktivitaId);
            $clen     = Uzivatel::zId($idClena);
            if (!$aktivita || !$clen) {
                throw new Chyba('Aktivita nebo uživatel neexistuje');
            }
            // bez toho by šlo odhlásit kohokoli z čehokoli
            if (!$tym || AktivitaTym::najdiPodleUzivateleAktivity($idClena, $aktivitaId)?->getId() !== $tym->getId()) {
                throw new Chyba('Tento hráč není na této aktivitě ve tvém týmu');
            }
            $aktivita->odhlas($clen, $uPracovni, 'kapitán týmu');
        } elseif ($akce === 'zalozPrazdnyTym') {
            $aktivita = Aktivita::zId($aktivitaId);
            if (!$aktivita) {
                throw new Chyba('Aktivita nenalezena');
            }
            $aktivita->prihlas($uPracovni, $u);
        } elseif ($akce === 'prihlasKapitana') {
            $aktivita = Aktivita::zId($aktivitaId);
            if (!$aktivita) {
                throw new Chyba('Aktivita nenalezena');
            }
            if ($tym) {
                $zkontrolujAktivityTymu($tym, [$aktivitaId]);
            }
            $aktivita->prihlas($uPracovni, $u, tym: $tym);
        } elseif ($akce === 'potvrdVyberAktivit') {
            $idVybranychAktivit = array_map('intval', (array)($_POST['idVybranychAktivit'] ?? []));
            if (!$tym) {
                throw new Chyba('Chybí tým');
            }
            $zkontrolujAktivityTymu($tym, [...$idVybranychAktivit, $aktivitaId]);
            foreach ($idVybranychAktivit as $idVybraneAktivity) {
                $tym->pridejNaAktivitu($idVybraneAktivity);
            }
            $aktivita = Aktivita::zId($aktivitaId);
            if (!$aktivita) {
                throw new Chyba('Aktivita nenalezena');
            }
            $aktivita->prihlas($uPracovni, $u, tym: $tym);
        } elseif ($akce === 'nastavLimit') {
            $limit = (int)($_POST['limit'] ?? 0);
            if ($limit < 1) {
                throw new Chyba('Neplatný limit');
            }
            $tym->nastavLimit($limit);
        } elseif ($akce === 'nastavNazev') {
            $nazev = isset($_POST['nazev']) ? (string)$_POST['nazev'] : '';
            $tym->nastavNazev($nazev);
        } elseif ($akce === 'predejKapitana') {
            $idNovehoKapitana = (int)($_POST['idNovehoKapitana'] ?? 0);
            if (!$idNovehoKapitana) {
                throw new Chyba('Chybí ID nového kapitána');
            }
            if ($idNovehoKapitana === $uPracovni->id()) {
                throw new Chyba('Nemůžeš předat kapitána sám sobě');
            }
            $tym->nastavKapitana($idNovehoKapitana);
        } elseif ($akce === 'zamkni') {
            $tym->zkontrolujZeJdeZamknout();
            $tym->zamkni();
        } elseif ($akce === 'odemkni') {
            if (!$u->maRoli(Role::SEF_INFOPULTU)) {
                throw new Chyba('Nemáš oprávnění odemknout tým');
            }
            $tym->odemkni();
        } else if ($akce === "smazTym") {
            if ($tym->jeRozpracovany()) {
                $tym->smazat();
            }
        } else {
            throw new Chyba('Neznámá akce');
        }
    } catch (Chyba $chyba) {
        $response['úspěch'] = false;
        $response['chyba']  = ['hláška' => $chyba->getMessage()];
    }
    echo json_encode($response, $jsonConfig);
    return;
}

// GET: info o týmu uživatele + všechny týmy
$uzivatelId = $uPracovni->id();

// čas aktivity + příznak předpřípravy
$aktivita = Aktivita::zId($aktivitaId);
if (!$aktivita) {
    http_response_code(404);
    echo json_encode(['chyba' => ['hláška' => 'Aktivita nenalezena']], $jsonConfig);
    return;
}
/*
if ($aktivita) {
    $response['jeTrebaPredpripravit'] = $aktivita->turnaj()?->jeTrebaVybratAktivityTurnaje() ?? false;
}
*/

$tym = AktivitaTym::najdiPodleUzivateleAktivityNeboKapitana($uzivatelId, $aktivitaId);
$idTurnajeNeboAktivity = $aktivita->idTurnaje() ? $aktivita->idTurnaje() * 10 : $aktivita->id() * 10 + 1;

// info o týmu uživatele
if ($tym) {
    $tymResponse = [];
    $tymResponse['id']  = $tym->getId();
    $tymResponse['idTurnajeNeboAktivity'] = $idTurnajeNeboAktivity;
    $tymResponse['nazev'] = $tym->getNazev();
    $tymResponse['kod'] = $tym->getKod();
    $tymResponse['verejny']    = $tym->jeVerejny();
    $tymResponse['idKapitana']  = $tym->idKapitana();
    $tymResponse['casExpiraceMs'] = $tym->casExpiraceMs();
    $tymResponse['limitTymu']  = $tym->limitTymu();
    $tymResponse['zamceny'] = $tym->jeZamceny();
    $tymResponse['smazatPoExpiraci'] = $tym->jeSmazatPoExpiraci();
    $tymResponse['minKapacita'] = $aktivita?->tymMinKapacita();
    $tymResponse['maxKapacita'] = $aktivita?->tymMaxKapacita();
    $tymResponse['clenove'] = array_map(
        fn(\Uzivatel $clen) => [
            'id'        => $clen->id(),
            'jmeno'     => $clen->jmenoNick() ?? '?',
            'jeKapitan' => $clen->id() === $tym->idKapitana(),
        ],
        $tym->clenoveTymu(),
    );
    $tymResponse['aktivityTymuId'] = array_map(fn(Aktivita $a) => $a->id(),$tym->dalsiAktivity());

    if ($tym->jeRozpracovany()) {
        $zalozenMs = $tym->casZalozeniMs();
        $casSmazaniRozpracovanyMs = $zalozenMs + AktivitaTym::CAS_NA_PRIPRAVENI_TYMU_MINUT * 60_000;
        $tymResponse['casSmazaniRozpracovanyMs'] = $casSmazaniRozpracovanyMs;
        if (!$tym->maPrirazeneVsechnaKolaTurnaje()) {
            $tymResponse['rozpracovanyFaze'] = "vyberKola";
        } else {
            $tymResponse['rozpracovanyFaze'] = "prihlaseniKapitana";
        }
    }
    $response["tym"] = $tymResponse;
}

// seznam všech týmů
$vsechnyTymy       = AktivitaTym::vsechnyTymyAktivity($aktivitaId);
$response['vsechnyTymy'] = array_map(fn(AktivitaTym $t) => [
    'id'         => $t->getId(),
    'nazev'      => $t->getNazev(),
    'pocetClenu' => $t->pocetClenu(),
    'limit'      => $t->limitTymu(),
    'verejny'    => $t->jeVerejny(),
], $vsechnyTymy);
$response['idTurnajeNeboAktivity'] = $idTurnajeNeboAktivity;

echo json_encode($response, $jsonConfig);
