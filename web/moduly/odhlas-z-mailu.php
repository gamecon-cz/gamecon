<?php

$mail = get('email');

$uzivatel = Uzivatel::zEmailu($mail);
if ($uzivatel) {
    $uzivatel->odhlasZMaileru();

    echo '<p>Váš e-mail ' . htmlspecialchars((string) $mail, ENT_QUOTES) . ' byl úspěšně odhlášen z odběru novinek.</p>';
}
