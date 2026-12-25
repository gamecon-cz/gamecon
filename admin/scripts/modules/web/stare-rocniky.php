<?php

use Gamecon\Dev\CrossSiteLogin;
use Gamecon\Dev\DeploymentsReader;
use Gamecon\Dev\GateLink;
use Gamecon\Dev\SsoParovaciCookie;

/**
 * Seznam dockerizovaných archivních ročníků (YYYY.gamecon.cz).
 * Starší ročníky, které ještě nebyly přesunuty do Dockeru, se zde
 * nezobrazí — žijí na jiné infrastruktuře (Wedos, bare-metal Apache).
 *
 * nazev: Staré ročníky
 * ikona: clock-rotate-left
 * pravo: 105
 * submenu_group: 4
 * submenu_order: 2
 */
$reader = new DeploymentsReader();
$unavailableReason = $reader->unavailableReason();
$archives = $unavailableReason === null ? $reader->readArchives() : [];

// Setřídit od nejnovějšího ročníku.
usort($archives, static fn ($a, $b) => $b->year <=> $a->year);

// Caddy před archivními ročníky vyžaduje basic auth. Odkaz vede na čistou URL
// (vložené foo:bar@host Chrome při kliknutí zahazuje), navíc k němu připojíme
// podepsaný ?gate= token: gate-validator za bránou ho vymění za session cookie,
// takže proklik projde bez dialogu. Když token vyprší / secret není nastavený,
// brána spadne na basic auth — proto vedle ukazujeme údaje jako kopírovatelný
// text (prohlížeč se zeptá při prvním otevření). Viz GateLink + ansible
// role gate_validator.
$gateUrl = static fn (string $url): string => GateLink::podepis($url, ARCHIVE_GATE_SECRET);

// Magické přihlášení do archivního adminu: k odkazu na /admin připojíme podepsaný
// ?gcsso= token vázaný na e-mail přihlášeného admina + náhodný nonce, který zároveň
// uložíme do spárovací cookie (.gamecon.cz). Archiv pak admina přihlásí podle e-mailu
// — ale jen když nonce z tokenu sedí s nonce z cookie, takže pouhé sdílení odkazu
// nikoho nepřihlásí (cizí prohlížeč cookie nemá). Bez secretu / e-mailu se token
// nepřipojí a chování zůstává jako dřív (jen basic-auth brána). Viz CrossSiteLogin
// + SsoParovaciCookie + admin/scripts/prihlaseni.php (ověřovací strana).
// Magické přihlášení podepisujeme klíčem ODVOZENÝM PRO DANÝ ROČNÍK z master tajemství
// GAMECON_SSO_SECRET (master žije jen na ostré). Archiv dostane jen svůj odvozený klíč
// (HMAC(rok, master)) — když ho někdo z archivu vytáhne, umí podvrhnout přihlášení jen
// do toho jednoho ročníku, ne do ostatních a hlavně NE k SECRET_CRYPTO_KEY (ten šifruje
// osobní data na ostré a do archivů nepatří). Odvození je shodné s bash stranou v
// deploy-year-archive.sh (openssl dgst -sha256 -hmac).
// Token nese ČÍSELNÉ id_uzivatele, ne e-mail: ID je napříč ostrou i zmrazenými
// archivními snapshoty stabilní, kdežto e-mail je proměnný a mohl by se časem
// přiřadit jinému člověku (→ přihlášení do cizího účtu).
$ssoMaster = defined('GAMECON_SSO_SECRET') ? GAMECON_SSO_SECRET : '';
$ssoIdUzivatele = $u->id() ?? 0;
$adminUrlSeSso = static function (string $adminUrl, int $rocnik, ?string $ssoNonce) use ($ssoIdUzivatele, $ssoMaster, $gateUrl): string {
    if ($ssoNonce !== null) {
        $klicRocniku = hash_hmac('sha256', (string) $rocnik, $ssoMaster);
        $gcsso = CrossSiteLogin::podepis($ssoIdUzivatele, $ssoNonce, $klicRocniku);
        if ($gcsso !== '') {
            $oddelovac = str_contains($adminUrl, '?') ? '&' : '?';
            $adminUrl .= $oddelovac . 'gcsso=' . $gcsso;
        }
    }

    return $gateUrl($adminUrl);
};

// Ročníky spadají do tří epoch podle toho, co archiv reálně obsahuje (hranice
// jsou shodné s base_image / reconstruction érami v deploy-year-archive.yml):
//   - 2012+      živá PHP aplikace nad vlastní DB (plně funkční admin) — bez nadpisu
//   - 2009–2011  statická kopie z Internet Archive (gamecon.cz éra, žádná DB)
//   - ≤2008      éra Altaru (altar.cz/gamecon/ path 2003–2005, gamecon.altar.cz
//                subdoména 2006–2008) — taky statická, ale jiný web/CMS
$epochaRocniku = static function (int $year): string {
    if ($year >= 2012) {
        return 'ziva';
    }
    if ($year >= 2009) {
        return 'staticka';
    }

    return 'altar';
};
$nadpisEpochy = [
    'staticka' => 'Pouze statické kopie',
    'altar'    => 'Věk Altaru',
];

// Token se podepíše až po kliknutí (odkaz vede sem s ?admin=<ročník>). Podepsaný při vykreslení by do kliknutí
// vypršel (platí 5 minut), nebo by jeho spárovací cookie mezitím přepsala jiná takhle podepsaná stránka.
$rocnikDoAdminu = (int) ($_GET['admin'] ?? 0);
foreach ($archives as $archive) {
    if ($archive->year === $rocnikDoAdminu && $epochaRocniku($archive->year) === 'ziva') {
        $ssoNonce = null;
        if ($ssoIdUzivatele > 0 && $ssoMaster !== '') {
            // Ne randHex() — ta stropuje na 32 znaků, a tady chceme celých 128 bitů.
            $ssoNonce = bin2hex(random_bytes(16));
            SsoParovaciCookie::nastav($ssoNonce);
        }
        header('Location: ' . $adminUrlSeSso(rtrim($archive->url, '/') . '/admin', $archive->year, $ssoNonce));
        exit;
    }
}
?>
<h2>Staré ročníky</h2>

<?php if ($unavailableReason !== null) { ?>
    <div class="varovani">
        <strong>Data nelze načíst:</strong>
        <?php echo nl2br(htmlspecialchars($unavailableReason)); ?>
    </div>
<?php } elseif (count($archives) === 0) { ?>
    <p><em>Žádný dockerizovaný archivní ročník zatím není nasazený.</em></p>
<?php } else { ?>
    <p style="margin: 8px 0; color: #555;">
        Přihlášení k bráně (basic auth):
        <code style="user-select: all;"><?php echo htmlspecialchars(ARCHIVE_BASIC_AUTH_USER); ?></code>
        /
        <code style="user-select: all;"><?php echo htmlspecialchars(ARCHIVE_BASIC_AUTH_PASSWORD); ?></code>
    </p>
    <table class="zvyraznovana" style="width: 100%">
        <thead>
            <tr>
                <th>Ročník</th>
                <th>Web</th>
                <th>Admin</th>
                <th>Deployed</th>
            </tr>
        </thead>
        <tbody>
        <?php $epochaPredchozi = null; ?>
        <?php foreach ($archives as $archive) { ?>
            <?php
            $epocha = $epochaRocniku($archive->year);
            if ($epocha !== $epochaPredchozi && isset($nadpisEpochy[$epocha])) { ?>
                <tr>
                    <th colspan="4" style="text-align: left; padding-top: 18px; border-bottom: 2px solid #888;">
                        <?php echo htmlspecialchars($nadpisEpochy[$epocha]); ?>
                    </th>
                </tr>
            <?php }
            $epochaPredchozi = $epocha;
            ?>
            <tr>
                <td><?php echo htmlspecialchars((string) $archive->year); ?></td>
                <td>
                    <a href="<?php echo htmlspecialchars($gateUrl($archive->url)); ?>" target="_blank" rel="noopener">
                        <?php echo htmlspecialchars(preg_replace('/^https?:\/\/|\/$/', '', $archive->url)); ?>
                    </a>
                </td>
                <td>
                    <?php
                    if ($epocha === 'ziva') { ?>
                        <a href="web/stare-rocniky?admin=<?php echo $archive->year; ?>" target="_blank" rel="noopener"><?php echo $archive->year; ?> /admin</a>
                    <?php } else { ?>
                        —
                    <?php } ?>
                </td>
                <td>
                    <?php echo $archive->deployedAt !== null
                        ? htmlspecialchars($archive->deployedAt->format('Y-m-d H:i'))
                        : '—'; ?>
                </td>
            </tr>
        <?php } ?>
        </tbody>
    </table>
<?php } ?>
