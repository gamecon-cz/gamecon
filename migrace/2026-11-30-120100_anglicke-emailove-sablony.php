<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// English wording of the e-mails that go to participants and Game Masters, who may be foreigners
// (`emailova_sablona.jazyk = 'en'`, column added by 2026-11-30-120000_jazyk-emailovych-sablon.php).
// E-mails for the CFO, info@, heads of sections and reports stay Czech only.
// INSERT IGNORE so that a repeated run does not overwrite an English text an editor already changed.
// Symbols are the same as in the Czech text, except the Czech gender ending %a%, which English does not need.
// Translated from the current Czech default wording (2026-10-16-122300_emailove-sablony.php and later changes).
$sablony = [];

// --- Account and registration (HTML: a newline becomes <br />)

$sablony['obnova_hesla'] = [
    'predmet' => 'Reset your GameCon password',
    'text'    => <<<'TEXT'
Hi,

we have received a request to set a new password on Gamecon.cz. Click the link below to set your new password:

<a href="%odkaz%">%odkaz%</a>

The link is valid for 1 hour. If you didn't ask to change your password, just ignore this e-mail and your password will stay as it is.

Best wishes,
The GameCon organising team
TEXT,
];

$sablony['rychla_registrace'] = [
    'predmet' => 'Your account on GameCon.cz',
    'text'    => <<<'TEXT'
Hi,

thank you for coming to GameCon this year! Click the link below to confirm your account on our website and set your nickname and password, so you can use the website and maybe come back next year too. If you leave it for later, you will need to have a new password generated.

<a href="%odkaz_k_potvrzeni%">%odkaz_k_potvrzeni%</a>
TEXT,
];

// --- Activities (HTML)

$sablony['uvolnene_misto'] = [
    'predmet' => 'GameCon: Free place on %aktivita%',
    'text'    => <<<'TEXT'
A place has opened up on %aktivita%, which takes place on %cas%. You are getting this e-mail because you are watching this activity. Sign up for it in the <a href="https://gamecon.cz/en/program">programme</a> (be quick, before someone else takes the place).
TEXT,
];

$sablony['nedostaveni_se_na_aktivitu'] = [
    'predmet' => 'You didn\'t turn up for your activity',
    'text'    => <<<'TEXT'
Hi,

it looks like the activity %aktivita% went ahead without you!

We understand that something may come up that means you can't or don't want to take part in an activity, but next time we really ask you to

ALWAYS CANCEL YOUR SIGN-UP.

We ask this so that the Game Master and the other participants don't have to wait for you and wonder whether you're coming. It also makes finding a substitute much quicker. If you cancel more than %lhuta_bez_pokuty% before the activity starts, you get all your money back. If you cancel later, you pay %pokuta_procenta%%% of its price.

Is this a mistake? Then something has probably gone wrong in our system, and we are very sorry. Please let us know, so we can fix it and don't alarm you again for nothing.

Thank you for your cooperation!

Best wishes,
The GameCon organising team
TEXT,
];

$sablony['uzavreni_prezence'] = [
    'predmet' => 'GameCon: Please close attendance for %na_aktivitach%',
    'text'    => <<<'TEXT'
Please check and close attendance for
%aktivity%
TEXT,
];

// --- Costume rental (text)

$sablony['kostym_rezervace_potvrzena'] = [
    'predmet' => 'GameCon: costume %kostym% for %aktivita%',
    'text'    => <<<'TEXT'
Hi,

you have reserved the costume %kostym% for the activity %aktivita% (%cas%).

You can pick it up at the costume rental no earlier than %vyzvednuti_od%, and please return it by %vratit_do%. You can cancel the reservation or swap the costume on the website until %uzaverka%; after that, only at the costume rental.

You'll find your costume reservations at %odkaz%

Best wishes,
The GameCon organising team
TEXT,
];

$sablony['kostym_rezervace_uvolnena'] = [
    'predmet' => 'GameCon: your reservation of the costume %kostym% has been cancelled',
    'text'    => <<<'TEXT'
Hi,

your sign-up for the activity %aktivita% (%cas%) has been cancelled, and with it your reservation of the costume %kostym%.

If you already have the costume, please return it to the costume rental.

Best wishes,
The GameCon organising team
TEXT,
];

// --- Cancelling the GameCon registration (text)

$uvodOdhlaseni      = 'We have just cancelled your registration for this year\'s GameCon.';
$oddelovacOdhlaseni = str_repeat('═', mb_strlen($uvodOdhlaseni));
$sablony['odhlaseni_z_gameconu'] = [
    'predmet' => 'Your GameCon %ROCNIK% registration has been cancelled',
    'text'    => <<<TEXT
{$uvodOdhlaseni}

{$oddelovacOdhlaseni}

If you forgot to send your payment, register again in the next activity sign-up wave, which opens on %dalsi_vlna%, and make sure your payment arrives.
TEXT,
];

$sablony['hromadne_odhlaseni_neplatic_zruseno'] = [
    'predmet' => 'Cancelled %co%',
    'text'    => <<<'TEXT'
Because your payment didn't reach GameCon's account in time, we had to %zruseno%.

You can sign up for activities again in the next wave, and you can order items again at any time. Just please keep an eye on your payments.

Best wishes,
The GameCon organising team
TEXT,
];

$uvodVarovaniNeplatice      = 'Please pay for your GameCon %ROCNIK% orders';
$oddelovacVarovaniNeplatice = str_repeat('═', mb_strlen('Please pay for your GameCon 2026 orders'));
$sablony['varovani_brzke_odhlaseni_neplatic'] = [
    'predmet' => 'Unpaid orders for GameCon %ROCNIK%',
    'text'    => <<<TEXT
{$uvodVarovaniNeplatice}

{$oddelovacVarovaniNeplatice}

Hi %jmeno%, please pay for all your orders, otherwise we will have to cancel your GameCon %ROCNIK% registration in three days.
TEXT,
];

// --- Debtor reminders (text). The QR codes for the payment go as attachments.

$zaplaceni = <<<'TEXT'
Just send the amount to GameCon's account %UCET_CZ% (%IBAN%) with the variable symbol %vs%, or use the payment QR code attached to this e-mail.%platba_ze_zahranici%

Please send any questions, uncertainties or complaints as a reply to this e-mail, or to finance@gamecon.cz.
TEXT;
$naShledanouJindy = 'Thank you, and we hope to see you at a future GameCon!';
$ucetniUzaverka   = ', and our accounting deadline is fast approaching';

foreach ([
    'tyden' => ['GameCon %ROCNIK% - outstanding balance', ''],
    'mesic' => ['GameCon %ROCNIK% - REMINDER: outstanding balance', $ucetniUzaverka],
] as $typ => [$predmet, $uzaverka]) {
    $prosba = "It comes to CZK %dluh%{$uzaverka}. Could you please settle it as soon as possible?";

    $sablony["upominka_{$typ}_pritomen"] = [
        'predmet' => $predmet,
        'text'    => $typ === 'tyden'
            ? <<<TEXT
Hi!

We hope you enjoyed this year's GameCon!

However, there is still an outstanding balance in our system, probably for last-minute activities or other orders during GameCon. {$prosba}

{$zaplaceni}

Thank you very much, and we look forward to seeing you next year!

PS: While we're at it, let us remind you that you can fill in the feedback questionnaires on GameCon and on individual activities, which are very important to us for further improvement. You'll find them here: https://gamecon.cz/en/prakticke-informace#dotazniky
TEXT
            : <<<TEXT
Hi!

We hope you have fond memories of GameCon!

However, there is still an outstanding balance in our system, probably for last-minute activities or other orders during GameCon. {$prosba}

{$zaplaceni}

Thank you very much, and we look forward to seeing you next year!

PS: There is still a little time left to give feedback on GameCon and on individual activities. You'll find the questionnaires here: https://gamecon.cz/en/prakticke-informace#dotazniky. Filling them in is very important for improving the event.
TEXT,
    ];

    $sablony["upominka_{$typ}_jen_prihlasen"] = [
        'predmet' => $predmet,
        'text'    => <<<TEXT
Hi!

We're sorry you didn't make it to GameCon this year in the end.

Even so, there is an outstanding balance on your GameCon account for the orders from this year's registration. {$prosba}

{$zaplaceni}

{$naShledanouJindy}
TEXT,
    ];

    $sablony["upominka_{$typ}_nedorazil_drive"] = [
        'predmet' => $predmet,
        'text'    => <<<TEXT
Hi!

We're getting in touch about your GameCon account.

There is still an outstanding balance on your GameCon account from GameCon %rok_posledni_ucasti%. {$prosba}

{$zaplaceni}

{$naShledanouJindy}
TEXT,
    ];

    $sablony["upominka_{$typ}_nedorazil_nikdy"] = [
        'predmet' => $predmet,
        'text'    => <<<TEXT
Hi!

We're getting in touch about your GameCon account.

There is an outstanding balance on your GameCon account. {$prosba}

{$zaplaceni}

{$naShledanouJindy}
TEXT,
    ];
}

// --- Balance expiry (text)

$sablony['promlceni_varovani_mesic'] = [
    'predmet' => 'GameCon %ROCNIK% - Your balance of CZK %zustatek% will expire',
    'text'    => <<<'TEXT'
Hi %jmeno%,

you have a balance of CZK %zustatek% on your GameCon account, but you haven't been to GameCon in %posledni_roky%.

Because of this inactivity, the balance on your GameCon account is at risk of expiring.

The balance will expire shortly after this year's GameCon %ROCNIK% ends.

What you can do about it:
- Register for this year's GameCon %ROCNIK% (registration opens on %registrace_od%)
- Contact us at info@gamecon.cz and let us know where you'd like the balance refunded

Your balance: CZK %zustatek%

Thank you for your understanding!
The GameCon organising team
TEXT,
];

$sablony['promlceni_varovani_tyden'] = [
    'predmet' => 'REMINDER: GameCon %ROCNIK% - Your balance of CZK %zustatek% will expire',
    'text'    => <<<'TEXT'
Hi %jmeno%,

this is a reminder of our previous e-mail.

You have a balance of CZK %zustatek% on your GameCon account, but you haven't been to GameCon in %posledni_roky%.

REGISTRATION OPENS IN A WEEK!
Registration for GameCon %ROCNIK% opens on %registrace_od%.

If you don't register for and take part in this year's GameCon, your balance will expire shortly after the event ends.

What you can do:
- Register for this year's GameCon %ROCNIK%
- Contact us at info@gamecon.cz if you have any questions

Your balance: CZK %zustatek%

Thank you!
The GameCon organising team
TEXT,
];

$uvozovkyKRetezci = fn(string $retezec): string => "'" . $this->connection->real_escape_string($retezec) . "'";

foreach ($sablony as $kod => $sablona) {
    $kodSql     = $uvozovkyKRetezci($kod);
    $predmetSql = $uvozovkyKRetezci($sablona['predmet']);
    $textSql    = $uvozovkyKRetezci($sablona['text']);
    $this->q(<<<SQL
INSERT IGNORE INTO emailova_sablona(kod, jazyk, predmet, text)
VALUES ({$kodSql}, 'en', {$predmetSql}, {$textSql})
SQL,
    );
}
