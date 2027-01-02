<?php

use Gamecon\Prostredi\Prostredi;

if (jeTestovaciNastaveniPovoleno()) {
    include __DIR__ . '/verejne-nastaveni-tests.php';
}

// web testů v prohlížeči (`make test-e2e`) nesmí převzít vlastní nastavení vývojáře, přebilo by proměnné kontejneru
$jeWebProTestyVProhlizeci = getenv('E2E_DATABAZE') === '1' && getenv('ALLOW_TEST_SETTINGS') === '1';

if (! $jeWebProTestyVProhlizeci && file_exists(__DIR__ . '/nastaveni-server.php')) {
    include __DIR__ . '/nastaveni-server.php';
}

$prostredi = Prostredi::detect();

if ($prostredi === Prostredi::Locale) {
    // Locale is special: nastaveni-local.php is optional (developer
    // override) and nastaveni-local-default.php holds env-driven defaults.
    // Neither maps cleanly to the verejne-nastaveni-*.php pattern, so
    // it stays as a bespoke branch.
    if (! $jeWebProTestyVProhlizeci && file_exists(__DIR__ . '/nastaveni-local.php')) {
        include __DIR__ . '/nastaveni-local.php';
    }
    require_once __DIR__ . '/nastaveni-local-default.php';
} else {
    $souborVerejnehoNastaveni = $prostredi->souborVerejnehoNastaveni();
    vytvorSouborSkrytehoNastaveniPodleEnv($souborVerejnehoNastaveni);
    require_once $souborVerejnehoNastaveni;
}
