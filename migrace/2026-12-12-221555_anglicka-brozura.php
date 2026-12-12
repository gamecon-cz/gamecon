<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// English content (stranky.obsah_en) of the online brochure "Hráčův průvodce GameConem" (/en/brozura), created in Czech
// by 2026-11-26-100356_stranka-brozura.php. The Czech content (obsah) stays untouched.
// The structure is the same as in the Czech text: HTML wrappers, classes, images, section ids ({#vitej} …, they are
// keys of the links in the table of contents), relative links (they stay under /en/ thanks to <base href>), phone
// numbers and the absolute links to the PDFs. The PDFs and the maps exist in Czech only, so the text says so, and
// places that have a Czech sign on site keep their Czech name in brackets.
// Repeatable: the text is written only while obsah_en is empty (NULL, or blank as the admin form saves it), so an
// English text an editor wrote in the admin is never overwritten. Does nothing when the page does not exist.

$obsahEn = <<<'MD'
<div class="brozura" markdown="1">

# The Player’s Guide to GameCon

<img src="soubory/blackarrow/brozura/dalekohled.avif" class="brozura_obrazek brozura_obrazek-uvod" alt="" width="355" height="226">

Everything important in one place: where to find things, when meals are served, who to turn to and how things work at GameCon. Save this page to your phone so you have it at hand. For printing, there is also a [PDF brochure (in Czech)](https://gamecon.cz/soubory/obsah/download/brozura_2026.pdf).

<nav class="brozura_obsah" id="obsah" markdown="1">

## Contents

1. [Welcome to GameCon!](brozura#vitej)
2. [Accommodation](brozura#ubytovani)
3. [Food and refreshments](brozura#jidlo)
4. [Taking part in an activity](brozura#ucast)
5. [Free programme](brozura#bezplatny-program)
6. [Join the Celohra!](brozura#celohra)
7. [Vote for a miniature!](brozura#figurky)
8. [Before you leave](brozura#pred-odjezdem)
9. [How did you like GameCon?](brozura#zpetna-vazba)
10. [Rules of participation](brozura#pravidla)
11. [Site map](brozura#mapa-arealu)
12. [Map of the indoor spaces](brozura#mapa-vnitrnich-prostor)
13. [Sponsors](brozura#sponzori)

</nav>

<section class="brozura_sekce" markdown="1">

## Welcome to GameCon! {#vitej}

When you arrive, please **check in at the info desk (Infopult)** (see the [map](brozura#mapa-arealu)) – that’s where you sort out your registration, accommodation, materials, money and so on. Don’t hesitate to stop by the info desk later too, whenever you need to sort something out during GameCon.

### Staff colours

<img class="brozura_obrazek" src="soubory/blackarrow/brozura/paska.avif" alt="" width="360" height="357">

<span class="brozura_paska brozura_paska-cervena">A red wristband</span> marks the organisers. Feel free to come to us with anything – we’ll either help you or point you in the right direction.

<span class="brozura_paska brozura_paska-oranzova">An orange wristband</span> marks the other GameCon staff. They’ll be glad to help you.

<span class="brozura_paska brozura_paska-modra">A blue wristband</span> marks game masters (they run one of the activities) and the Hermans in the board game library (they’ll be happy to explain the rules of any board game).

**The other colours** belong to participants (they differ by type of accommodation).

### Help and emergency contacts

<img class="brozura_obrazek" src="soubory/blackarrow/brozura/lektvar.avif" alt="" width="301" height="352">

**All organisational matters and problems** are handled by the **info desk**. In an emergency and after closing time, call [735 513 899](tel:+420735513899). The info desk is open:

<div class="brozura_tabulka" markdown="1">

| day       | open             |
|-----------|------------------|
| Wednesday | from about 16:00 |
| Thursday  | 9:00–21:00       |
| Friday    | 8:30–21:00       |
| Saturday  | 8:30–20:00       |
| Sunday    | 8:30–16:00       |

</div>

**If you are injured or ill**, find the **medic** – through the info desk or on [735 540 479](tel:+420735540479).

**Unpleasant situations** are handled by the **Kindred Spirit (Spřízněná duše)**, who is a real psychologist, Míša. You can reach her through the info desk, on [705 943 002](tel:+420705943002) or at [spriznenaduseGC@gmail.com](mailto:spriznenaduseGC@gmail.com).

[back to contents](brozura#obsah){.brozura_zpet}

</section>

<section class="brozura_sekce" markdown="1">

## Accommodation {#ubytovani}

<img class="brozura_obrazek" src="soubory/blackarrow/brozura/postel.avif" alt="" width="360" height="304">

You can check in from **Wednesday**, from about **16:00**. You can also buy accommodation on site at the info desk.

Everyone has their own room key. **Losing a key** costs a penalty of **CZK 2,500**.

**If you leave on Friday, Saturday or Sunday**, you have to leave your room **by 15:00**; **on Monday**, please hand in your **key by 9:00**.

If you are staying **in the hotel**, you need to leave your room **by 10:00** – this applies to every day without exception.

### Classic rooms

The rooms are arranged in units, so two rooms share a bathroom, a toilet and a small hallway with a fridge. Try to meet the shower at least once a day, and more often is fine too! You’ll find kitchenettes on every floor.

### Hotel rooms

In your room you’ll find a towel, a hairdryer, a fridge and a kettle. Each room has a bathroom, a toilet and a small kitchenette, shared within the unit or all to itself (depending on the type of room you chose). Try to meet the shower at least once a day, and more often is fine too!

Breakfast is served on the ground floor of building B (see the [map](brozura#mapa-arealu)) every day from 6:30 to 9:30.

[back to contents](brozura#obsah){.brozura_zpet}

</section>

<section class="brozura_sekce" markdown="1">

## Food and refreshments {#jidlo}

<img class="brozura_obrazek" src="soubory/blackarrow/brozura/pribory.avif" alt="" width="360" height="337">

### Meals ordered in advance

<div class="brozura_tabulka" markdown="1">

| meal      | when                                |
|-----------|-------------------------------------|
| Breakfast | 8:00–10:00                          |
| Lunch     | 12:00–14:00, on Sunday 13:00–15:00  |
| Dinner    | 17:30–19:30                         |

</div>

All meals are served **in the canteen (Menza)** (see the [map](brozura#mapa-arealu)). You’ll find what is cooked when in the [menu](jidelnicek).

**Game masters and organisers may jump the queue when they are short of time!** We try not to, but with a tight schedule it is sadly sometimes a necessity.

**Breakfast for those staying in the hotel** is served **on the ground floor of building B** (see the [map](brozura#mapa-arealu)) between **6:30 and 9:30**.

### Refreshments and drinks

<img class="brozura_obrazek" src="soubory/blackarrow/brozura/lahve.avif" alt="" width="360" height="333">

**Water dispensers** are dotted all around GameCon. Anyone who doesn’t use them will be munching their *own* painkillers.

If you have your own **NickNack** (a reusable cup) at home, definitely pack it. And if you don’t, you can stop by the **info desk** and get one straight from GameCon!

**Next to the meeting point (Sraziště)** (see the [map](brozura#mapa-arealu)) you’ll find a **food truck and a coffee stand**. The food truck is open between 10:00 and 20:00, and you can get a coffee from 9:00 to 19:15 (except on Thursday, when the stand opens at 14:00, and on Sunday, when it closes at 13:00).

**In the Vrtule club** (see the [map](brozura#mapa-arealu)) you can order classic restaurant food between 14:00 and 22:00. Between 14:00 and 1:00 you can also buy alcoholic and soft drinks there.

**Tea and shisha** are to be had **behind the board game library** (see the [map](brozura#mapa-arealu)). It is open between 8:30 and 2:00.

[back to contents](brozura#obsah){.brozura_zpet}

</section>

<section class="brozura_sekce" markdown="1">

## Taking part in an activity {#ucast}

### When and where should I be?

<img class="brozura_obrazek" src="soubory/blackarrow/brozura/vlajka.avif" alt="" width="336" height="352">

**15 minutes early at the meeting point (Sraziště), by the flag of your activity’s section.** You’ll find it in front of the main entrance to the halls of residence. If you aren’t at the meeting point on time, your place will go to a substitute!

**For a talk, go straight to the talks room.** It is in building B (go through the lobby into building B, turn right, and at the end of the corridor on the right there is a door with a sign saying “Přednášky” (Talks)).

**You can drop in to the board game library (Deskoherna)** every day from 8:00 until 3:00 at night (from 14:00 on Thursday and until 14:00 on Sunday). You’ll find it in the corridor and the gym to the left of the lobby.

### I can’t come because &lt;generic excuse&gt;

<img class="brozura_obrazek" src="soubory/blackarrow/brozura/presypaci-hodiny.avif" alt="" width="360" height="341">

It happens. Please **cancel as soon as you can** (through the [programme](program) or at the info desk). You’ll make it easier to find a substitute, and you’ll also avoid paying the full cancellation fee.

### I want to play, but I didn’t get a place when signing up

Keep an eye on the [programme](program) – people drop out of many games literally at the last minute. Don’t be afraid to make the most of it.

Hang around the **substitutes’ flag (Náhradníci)**, you may be lucky…

**Don’t be afraid to try something new**, even in a section you don’t know! Unless stated otherwise, all games are suitable for newcomers.

[back to contents](brozura#obsah){.brozura_zpet}

</section>

<section class="brozura_sekce" markdown="1">

## Free programme {#bezplatny-program}

### Board game libraries

<img class="brozura_obrazek" src="soubory/blackarrow/brozura/kostky.avif" alt="" width="354" height="272">

The board game libraries are in the corridor and the gym to the left of the lobby, and they are open **from 8 in the morning until 3 at night**.

You can go there with friends, or you can team up right in the board game library with someone else who is looking for fellow players.

**If you’d like to try a game you don’t know**, our Hermans, as well as the sellers at the stalls, will be happy to teach you – and if you don’t know what to play, they’ll gladly recommend something to try.

### Talks

You’ll find the talks room **in building B** (see the [map](brozura#mapa-arealu)).

**There is no limit on the number of places**, you only need to sign up, either through the [programme](program) or on the page of the [Talks line](prednasky).

### Community meet-ups

On Saturday, various community meet-ups take place throughout the day, where you can meet other members of particular communities. The number of places is unlimited, you only need to sign up, either through the [programme](program) or on the page of the [Side programme line](doprovodny-program).

### Concert

<img class="brozura_obrazek" src="soubory/blackarrow/brozura/housle.avif" alt="" width="235" height="354">

**On Saturday from 20:00 there is a concert and a party in the Vrtule club.** The concert goes on until midnight, and you can stay in Vrtule until 3 at night. Just mind the quiet hours.

[back to contents](brozura#obsah){.brozura_zpet}

</section>

<section class="brozura_sekce" markdown="1">

## Join the Celohra! {#celohra}

<img class="brozura_obrazek" src="soubory/blackarrow/brozura/lupa.avif" alt="" width="279" height="350">

Celohra, the festival-wide game, is the one game that never gets old. Every year it is written for the current GameCon theme and has a new story and new game mechanics.

It is the ideal way to fill the moments when you aren’t at any activity of the main lines. You can start playing at any time. Play while there is time – next year something brand new will be waiting for you again.

**How do you join in this year?** For more information, visit the [Celohra page](celohra).

[back to contents](brozura#obsah){.brozura_zpet}

</section>

<section class="brozura_sekce" markdown="1">

## Vote for a miniature! {#figurky}

<img class="brozura_obrazek" src="soubory/blackarrow/brozura/stetce.avif" alt="" width="197" height="352">

Want to show off your precise miniature-painting skills, or just the progress you’ve made since painting at earlier GameCons? Then grab a brush and paint!

It doesn’t matter whether it’s a sci-fi robot, an elegant steampunk gentleman or a barbarian warrior – there are no limits to creativity. The only condition is that you can enter **at most three models on a total area of 15 × 15 cm**.

You’ll find all the information and materials you need to take part in the competition and to vote on the [painting challenge page](wargaming/malovaci-vyzva).

### Photograph your miniature!

Got a cool miniature you’d like to share with the world? No problem! In the wargaming part of the board game library you’ll find a photo corner designed to make your miniature stand out in all its detail. Just put your phone in the stand provided, place the miniature in front of the backdrop and share it with the world! And don’t forget to tag us.

[back to contents](brozura#obsah){.brozura_zpet}

</section>

<section class="brozura_sekce" markdown="1">

## Before you leave {#pred-odjezdem}

<img class="brozura_obrazek" src="soubory/blackarrow/brozura/pytel.avif" alt="" width="354" height="342">

**Tidy your room, take out the rubbish if it doesn’t fit in the bin, and strip the bed linen** – leave it folded in the room, thanks. **Return your key to the porter’s lodge.**

**Settle any amount you still owe** for activities added later **at the info desk or [online](finance)**. If you’ve paid too much, you can keep the credit for next year or we can refund it – unless you are short of cash, though, we prefer to refund by bank transfer.

[back to contents](brozura#obsah){.brozura_zpet}

</section>

<section class="brozura_sekce" markdown="1">

## How did you like GameCon? {#zpetna-vazba}

<img class="brozura_obrazek" src="soubory/blackarrow/brozura/srdce.avif" alt="" width="360" height="286">

Please **let us and your game master know what you liked, or what could be polished for next time**, so that we can all keep getting better! It means a lot to us. You can give feedback on games to the game masters or organisers in person while still at GameCon, or fill in an online form (either on the spot or any time later) – [you’ll find the questionnaires in the practical information](prakticke-informace#dotazniky).

[back to contents](brozura#obsah){.brozura_zpet}

</section>

<section class="brozura_sekce" markdown="1">

## Rules of participation {#pravidla}

<img class="brozura_obrazek" src="soubory/blackarrow/brozura/pravidla.avif" alt="" width="360" height="307">

### 1: Don’t be an idiot

If something interesting crosses your mind, **think it through first**, especially in the evening… **Behave safely and considerately**, towards yourself and above all towards others.

<img class="brozura_obrazek brozura_obrazek-vlevo" src="soubory/blackarrow/brozura/lebka.avif" alt="" width="352" height="274">

**If you behave inappropriately or dangerously**, a game master may exclude you from an activity and/or an organiser from GameCon, even without giving a reason or a refund. And for good. It has never happened so far and we’d like to keep it that way.

### 2: Drink only as much as you can handle

<img class="brozura_obrazek" src="soubory/blackarrow/brozura/rum.avif" alt="" width="219" height="352">

If you throw up somewhere, we’re the ones who have to deal with it (and clean it up), which certainly doesn’t add to our fun or mood (nor to that of anyone else around).

### 3: Try to help us

We can’t be everywhere. If you come across a problem or something missing, try to sort it out yourself, or let us know through the info desk or an organiser.

### 4: Quiet hours

<img class="brozura_obrazek" src="soubory/blackarrow/brozura/figurka.avif" alt="" width="313" height="360">

They exist.

Some participants want to sleep. Many organisers and game masters need to sleep so that GameCon works for you too. And we want to stay on good terms with the university and the police.

**So keep the mess to a minimum, outside in the street and in the corridors** – mess meaning both noise and litter. For late nights, head to the **Night Lounge (Noční kecárna)** in the Vrtule club, where you can also buy alcoholic and soft drinks. Last orders at 3:00. Or you can use the board game library, which also closes at 3:00.

### 5: Meet us halfway

<img class="brozura_obrazek" src="soubory/blackarrow/brozura/masky.avif" alt="" width="352" height="242">

When we ask for something or tell you something, we have a reason for it, but not always the time (or the mana) to explain it – please do it, even if it seems odd or pointless to you.

[back to contents](brozura#obsah){.brozura_zpet}

</section>

<section class="brozura_sekce" markdown="1">

## Site map {#mapa-arealu}

<a class="brozura_mapa" href="soubory/blackarrow/brozura/mapa-arealu-velka.avif" target="_blank" rel="noopener"><img src="soubory/blackarrow/brozura/mapa-arealu.avif" alt="Map of the halls of residence site in Ostrava-Poruba, labelled in Czech: buildings A to E of the halls, the info desk, the meeting point, the board game libraries, wargaming, the canteen, the food truck, the tea room, the Vrtule club and public transport stops" width="1200" height="1692" loading="lazy"></a>

Tap the map to enlarge it (it opens in a new tab). The map is in Czech only. You can also [download it as a PDF](https://gamecon.cz/soubory/obsah/materialy/obecne/ostrava_mapa_arealu.pdf).

[back to contents](brozura#obsah){.brozura_zpet}

</section>

<section class="brozura_sekce" markdown="1">

## Map of the indoor spaces {#mapa-vnitrnich-prostor}

<a class="brozura_mapa" href="soubory/blackarrow/brozura/mapa-vnitrnich-prostor-velka.avif" target="_blank" rel="noopener"><img src="soubory/blackarrow/brozura/mapa-vnitrnich-prostor.avif" alt="Map of the indoor spaces of the halls of residence, labelled in Czech, with the GameCon locations marked and described in the legend below the map" width="1600" height="568" loading="lazy"></a>

Tap the map to enlarge it (it opens in a new tab). The map is in Czech only. You can also [download it as a PDF](https://gamecon.cz/soubory/obsah/materialy/obecne/ostrava_mapa_vnitrnich_prostor.pdf).

<ul class="brozura_legenda">
<li><img src="soubory/blackarrow/brozura/ikony/infopult.avif" alt="" width="96" height="96">Info desk (Infopult)</li>
<li><img src="soubory/blackarrow/brozura/ikony/sraziste.avif" alt="" width="128" height="128">Meeting point (Sraziště)</li>
<li><img src="soubory/blackarrow/brozura/ikony/recepce.avif" alt="" width="128" height="128">Reception (Recepce)</li>
<li><img src="soubory/blackarrow/brozura/ikony/wargaming.avif" alt="" width="128" height="128">Wargaming</li>
<li><img src="soubory/blackarrow/brozura/ikony/prednasky.avif" alt="" width="128" height="128">Talks (Přednášky)</li>
<li><img src="soubory/blackarrow/brozura/ikony/komunitni-srazy.avif" alt="" width="128" height="128">Community meet-ups (Komunitní srazy)</li>
<li class="brozura_legenda-deskoherny"><img src="soubory/blackarrow/brozura/ikony/deskoherny.avif" alt="" width="424" height="96">Board game libraries 1 to 3 (Deskoherny)</li>
<li><img src="soubory/blackarrow/brozura/ikony/foodtruck.avif" alt="" width="128" height="128">Food truck and coffee cart</li>
<li><img src="soubory/blackarrow/brozura/ikony/cajovna.avif" alt="" width="128" height="128">Tea room (Čajovna)</li>
<li><img src="soubory/blackarrow/brozura/ikony/bar.avif" alt="" width="128" height="128">Vrtule club and bistro, and the Night Lounge (Noční kecárna)</li>
<li><img src="soubory/blackarrow/brozura/ikony/snidarna.avif" alt="" width="128" height="128">Breakfast room for hotel guests</li>
<li><img src="soubory/blackarrow/brozura/ikony/zachod.avif" alt="" width="128" height="128">Toilets</li>
<li><img src="soubory/blackarrow/brozura/ikony/parkoviste.avif" alt="" width="128" height="128">Car park for partners and hotel guests</li>
</ul>

### Important phone numbers

<div class="brozura_tabulka" markdown="1">

| contact                  | phone                                    |
|--------------------------|------------------------------------------|
| Info desk                | [735 513 899](tel:+420735513899)         |
| Medic                    | [735 540 479](tel:+420735540479)         |
| Kindred Spirit           | [705 943 002](tel:+420705943002)         |

</div>

[back to contents](brozura#obsah){.brozura_zpet}

</section>

<section class="brozura_sekce" markdown="1">

## Sponsors {#sponzori}

Thank you to our sponsors and partners!

(widget:sponzori)

[back to contents](brozura#obsah){.brozura_zpet}

</section>

</div>
MD;

$obsahEnSql = "'" . $this->connection->real_escape_string($obsahEn) . "'";
$this->q(<<<SQL
UPDATE stranky
SET obsah_en = {$obsahEnSql}
WHERE url_stranky = 'brozura'
  AND (obsah_en IS NULL OR TRIM(obsah_en) = '')
SQL,
);
