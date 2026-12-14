<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// English content of the page Praktické informace (/en/prakticke-informace) after the Czech text was restructured.
// obsah_en was written by 2026-11-20-102100_preklady-stranek-2.php as a translation of the old Czech text; since then
// the Czech obsah got the marker `(navigace-sekci)` and the timeline `(widget:terminy)` instead of the list of dates
// (…prakticke-informace-terminy-a-sekce), was rewritten from mixed HTML into Markdown (…prakticke-informace-v-markdownu)
// and links the online brochure (…prakticke-informace-odkaz-na-brozuru-online). The English text needs its own marker:
// Stranka::isSNavigaciSekci() looks at the content in the page language.
//
// The new text has the structure of the Czech one (the same sections, links, expandable blocks, ids and images), plus
// a short notice for visitors from abroad right under the main heading, which the Czech text does not need.
//
// Editors change the texts in the admin, so obsah_en is overwritten only when it is empty or still exactly the text
// the old migration wrote (line endings and surrounding whitespace aside). An English text edited in the admin stays
// as it is and has to be brought in line by hand. Running the migration again changes nothing.

$stranka = $this->q(<<<'SQL'
SELECT id_stranky, obsah_en
FROM stranky
WHERE url_stranky = 'prakticke-informace'
SQL,
)->fetch_assoc();
if (!$stranka) {
    return;
}

// what 2026-11-20-102100_preklady-stranek-2.php wrote
$puvodniObsahEn = <<<'MD'
# Practical information
This year GameCon takes place <b>%GC_BEZI_OD|datum:FORMAT_DATUM_LETOS%–%GC_BEZI_DO|datum:FORMAT_DATUM_LETOS%</b>

Registration opens
%REG_GC_OD|datum:FORMAT_ZACATEK_UDALOSTI%

First programme wave
%PRVNI_VLNA_KDY|datum:FORMAT_ZACATEK_UDALOSTI%

Second programme wave
%DRUHA_VLNA_KDY|datum:FORMAT_ZACATEK_UDALOSTI%

Third programme wave
%TRETI_VLNA_KDY|datum:FORMAT_ZACATEK_UDALOSTI%

First wave of cancelling unpaid orders (the money must be in the GameCon account by then)
%HROMADNE_ODHLASOVANI_1|datum:FORMAT_ZACATEK_UDALOSTI%

Second wave of cancelling unpaid orders (the money must be in the GameCon account by then)
%HROMADNE_ODHLASOVANI_2|datum:FORMAT_ZACATEK_UDALOSTI%

Merch orders close %PREDMETY_BEZ_TRICEK_LZE_OBJEDNAT_A_MENIT_DO_DNE|datum:FORMAT_DATUM_LETOS%

Accommodation orders close %UBYTOVANI_LZE_OBJEDNAT_A_MENIT_DO_DNE|datum:FORMAT_DATUM_LETOS% (after that, only on site)

Food orders close %JIDLO_LZE_OBJEDNAT_A_MENIT_DO_DNE|datum:FORMAT_DATUM_LETOS% (after that, only on site)

## Quick links: brochure, site maps and menu

To make your experience even better, we’ve prepared a **[guide
brochure](https://gamecon.cz/soubory/obsah/download/brozura_2026.pdf)** (in Czech) with all the important information, maps, links and contacts. We recommend downloading it to your phone so you have it at hand when you actually need it!

You can download the **site map** separately [here](https://gamecon.cz/soubory/obsah/materialy/obecne/ostrava_mapa_arealu.pdf). A more detailed **map of the indoor spaces** is [here](https://gamecon.cz/soubory/obsah/materialy/obecne/ostrava_mapa_vnitrnich_prostor.pdf).

And the **menu is on [this page](https://gamecon.cz/jidelnicek)**.


## Registering for GameCon and prices
<p>There is <b>no entry fee</b> at GameCon, so you can take part in the festival for its whole duration completely <b>free of charge</b>. You only pay for the activities, accommodation and food you <b>actually order</b>. The board game library, talks and part of the side programme are free!</p>

 <p>All you need to do is create a GameCon account and, once registration opens, fill in the <a href="prihlaska">registration form</a>.</p>

<p>You <b>pay for your orders in <a href="finance">Finances</a></b> by bank transfer. Don’t forget to <b>settle your balance before the 1st and 2nd waves of cancellations</b> (dates above or in <a href="finance">Finances</a>). If your orders stay unpaid, we’ll have to cancel some of them.</p>

<p>And if you <b>order extra activities during GameCon</b>, don’t forget to <b>check your balance at the end and either pay online or stop by the info desk</b> (you can pay by instant bank transfer or in cash).</p>


## How activities work

We warmly recommend trying sections you don’t know too! Unless stated otherwise, all games are suitable for newcomers and the game masters will be happy to show you the ropes. You’ll find everything you need to know in the descriptions of the individual lines of activities.

<details>
<summary>Programme waves and signing up for activities</summary>
<article>
<p>Instead of everything opening at once, signing up for activities is split into several waves, which helps spread the rush. <b>If you miss the first wave, don’t despair – the second and third offer plenty of interesting options that are just as much fun</b>.</p>

<p>Once a programme wave opens, you can sign up for an activity on the page of its line or through the <a href="program">Programme</a>. Many activities have limited capacity, so <b>we recommend signing up as soon as they open</b> to make sure you get a place.</p>
 	<p>The exceptions are:
        <ul>
<li><p><b>Board game library</b>
You don’t need to sign up for the board game library at all – just register for GameCon, check in at the info desk and you can play for free.</p></li>
<li><p><b>Talks</b>
Talks have no capacity limit and are free for participants; just sign up for them either through the <a href="program">Programme</a> or on their <a href="prednasky">line of activities</a>.</p></li>
</ul></p>

</article>
</details>

 <details>
    <summary>Watching activities</summary>
    <article>
        <p>If an activity that caught your eye is already full, you can start watching it. You’ll then <b>get an e-mail notification</b> when someone drops out, and you can take the place. Watch out: the number of watchers isn’t limited, so someone may still beat you to it – <b>we recommend reacting quickly</b>.</p>

<p>So that activities aren’t blocked for other participants, <b>you can’t be signed up for one activity and watch another one at the same time</b>. You have to decide whether you’d rather hope that a place frees up, or go for a programme that appeals to you less but is a sure thing.</p>

<p>Feel free to use watching during GameCon too – people drop out of many games literally at the last minute, so you might manage to snag a place.</p>
</details>

<details id="tymovky">
    <summary>Team activities</summary>
    <article>
<p>You’ll recognise team activities by the <i>týmová</i> (team) tag. You’ll come across them most often in the D&D tournament, the Legends of the Adventurers’ Club and in action games and bonuses.</p>

<p>Signing up for team activities has two parts – the captain and the team members.</p>

<p>The <b>captain</b> is whoever signs up for the team activity first and marks themselves as captain. Start by signing up for the activity as usual, then click <i>Založit nový tým</i> (Create a new team) in the window that pops up. If the activity allows it, also choose the rounds you want to play in, and then confirm the team with the <i>Přihlásit se jako kapitán</i> (Sign up as captain) button.</p>

<p style="text-align:center;">
    <img src="https://gamecon.cz/soubory/obsah/aktivity/tymovky/Tymovky_1.png"
         alt="How to sign up as team captain"
         style="max-width: 450px; width: 100%; height: auto; border: 1px solid #d0d0d0; border-radius: 6px; margin: 10px 0;">
</p>

<p>From that moment, you have <b>72 hours during which the team can be edited</b> before it gets locked. You can change its name, or have one generated by clicking the dice icon. You’ll also see a four-character code – send it to the other team members so they can join. You can change the team size and decide whether the team is private, meaning people can join only with the code, or public, so anyone can join. Once the team is complete and you’re happy with it, just click <i>Zamknout tým a začít hrát</i> (Lock the team and start playing), which closes the team so it can no longer be edited.</p>

<p style="text-align:center;">
    <img src="https://gamecon.cz/soubory/obsah/aktivity/tymovky/Tymovky_2.png"
         alt="Editing a team"
         style="max-width: 450px; width: 100%; height: auto; border: 1px solid #d0d0d0; border-radius: 6px; margin: 10px 0;">
</p>

<p><b>Only the captain can edit the team like this</b>. If you close the team editing by mistake, you can get back to it by clicking <i>tým</i> (team) next to the activity in your programme.</p>

<p style="text-align:center;">
    <img src="https://gamecon.cz/soubory/obsah/aktivity/tymovky/Tymovky_3.png"
         alt="How to get back to editing a team"
          style="max-width: 450px; width: 100%; height: auto; border: 1px solid #d0d0d0; border-radius: 6px; margin: 10px 0;">
</p>

<p>For the <b>other players in the team</b>, signing up is even easier. Sign up for the activity as usual and enter the code the captain sends you into the team code field, or sign up for a public team and click <i>Připojit se</i> (Join). Now just wait for the captain to lock the team and you’re all set.</p>

<p style="text-align:center;">
    <img src="https://gamecon.cz/soubory/obsah/aktivity/tymovky/Tymovky_1.png"
         alt="How to sign up as a team member"
          style="max-width: 450px; width: 100%; height: auto; border: 1px solid #d0d0d0; border-radius: 6px; margin: 10px 0;">
</p>

</details>

<details>
    <summary>Getting to your activities</summary>
   <article>
        <p><b>Meet 15 minutes before the activity starts</b> at the meeting point (Sraziště), by the flag of the activity’s section. You’ll find the meeting point on the open space <b>in front of the halls of residence</b>. If you aren’t there on time, the game master may call you (keep your phone switched on), or your place may go to a substitute!</p>

<p>If you know in advance that <b>you’ll be late</b> but still plan to come, <b>let the info desk know, in person or by phone</b>. We’ll pass the message on to the game master.</p>

<p><b>For a talk, go straight to the talks room. To get there, go through the lobby into building B, turn right just behind the door, and at the end of the corridor on the right you’ll find a door with a sign saying Přednášky (Talks)</b>.</p>

<p><b>You can drop in to the board game library</b> every day from 8:00 until 3:00 at night (from 14:00 on Thursday and until 14:00 on Sunday). You’ll find it in the gyms and in the corridor between buildings A and C, behind the info desk.</p>
</article>
</details>

<details>
    <summary>What if I can’t come – cancellation terms</summary>
   <article>
<p> <b>If you can’t come</b>, <b>ideally cancel as soon as you know</b> (through the <a href="program">programme</a> or at the info desk). It makes it easier for us to find substitutes, and you’ll also avoid paying the full cancellation fee.</p>

<p> The cancellation terms work like this:
<ul>
<li><p>If you cancel <b>more than 24 hours in advance</b>, you won’t be charged any cancellation fee.</p></li>
<li><p> If you cancel <b>less than 24 hours in advance</b>, you’ll pay half the price of the activity.</p></li>
<li><p>If you <b>don’t turn up at all</b>, you’ll have to pay the full amount.</p></li>
</ul></p>
</details>

<details>
    <summary>Substitutes</summary>
   <article>
<p>People drop out of many activities literally at the last minute, so you may be lucky and grab a place in a game even without signing up for it in advance. <b>Hang around the substitutes’ flag</b>, or step forward if you see a game master looking for a substitute.</p>

<p>As a substitute, <b>you pay the full price of the activity</b>; the game master adds the activity to your programme afterwards by entering you in the attendance list. So <b>at the end of GameCon, make sure your balance isn’t in the red</b> – if it is, either settle it online or stop by the info desk (instant bank transfer or cash).</p>
</details>


## Minors and children

If you are <b>under 15</b>, send us a scan of the signed [parental consent form](https://gamecon.cz/soubory/obsah/materialy/2026/souhlas_rodicu_2026.pdf) (in Czech) for taking part in GameCon at [info@gamecon.cz](mailto:info@gamecon.cz) in advance.

When choosing activities, check their <b>age limit</b> (every activity has a tag with the minimum age). If you are below the age limit but think you can handle the game, try getting in touch with the head of the section (you’ll find their contact on the section’s page under Activities) and agree on it directly with them.

If you only want to supervise a child during an activity, <b>arrange it in advance</b> with the game master through the head of the section, to find out whether it’s possible. If not, please respect the game master’s wishes.


## Rules of participation

<details>
    <summary>1. Don’t be an idiot</summary>
    <article>
        <p>If something interesting crosses your mind, try to think it through before you do it – especially in the evening! Be considerate of yourself and others. If you behave inappropriately or dangerously, a game master may exclude you from an activity and/or an organiser from GameCon, even without giving a reason or a refund. And for good. It has never happened so far and we’d like to keep it that way.</p>
    </article>
</details>

<details>
    <summary>2. Drink only as much as you can handle</summary>
    <article>
        <p>If you throw up somewhere, we’re the ones who have to deal with it (and clean it up), which certainly doesn’t add to our fun or mood – and surely not to that of anyone else around either.</p>
</details>

<details>
    <summary>3. Quiet hours</summary>
    <article>
        <p>They exist and GameCon is no exception. Some participants want to sleep, and many organisers and game masters really need to, so that GameCon works for you too. And we want to stay on good terms with the university and the police.</p>

        <p>So keep the mess to a minimum – both noise and litter – outside in the street and in the corridors. For late nights, head to the Night Lounge (Noční kecárna) in the Vrtule club, or to the board game library.</p>
</details>

<details>
    <summary>4. Try to help us</summary>
    <article>
        <p>We can’t be everywhere. If you come across a problem or something missing, try to fix it yourself, or let us know at the info desk or through an organiser.</p>
</details>


<details>
    <summary>5. Meet us halfway</summary>
    <article>
        <p>When we ask for something or tell you something, we have a reason for it, but not always the time (or energy) to explain it. Please do it, even if it seems strange or pointless to you.</p>
    </article>
</details>


##The venue

<details>
    <summary>Where does GameCon take place and how do I get there?</summary>
    <article>
        <p><b>GameCon</b> takes place in <b>Ostrava, at the halls of residence of VSB – Technical University of Ostrava</b>. The address is <b>Studentská 1770/1, Ostrava-Poruba</b> (in Waze, just enter “GameCon”).</p>

        <p><b>From Ostrava-Svinov railway station</b> you can get there <b>by bus</b> (stop Poruba, Studentské koleje) or <b>by tram</b> from Svinovské mosty (stop VŠB-TUO), followed by a few minutes’ walk through the campus. You can buy a ticket right on board with a contactless card.</p>

        <p>If you come by car, you can park in the surrounding streets, but note that finding a free space may be harder during GameCon. <b>Street parking around the halls is free, and there are also large car parks on the campus, but some of them are paid</b>.</p>
</article>
</details>

<details>
    <summary>Is GameCon suitable for wheelchair users?</summary>
    <article>
        <p><b>The venue is wheelchair accessible</b>. There are also several accessible units for accommodation. If you need a bed in one of them, write to us at <a href="mailto:info@gamecon.cz">info@gamecon.cz</a>.</p>

<p>However, some activities may not be wheelchair accessible – typically some larps or action games. If you want to check a specific programme, write to the head of the section. You’ll find their e-mail on the section’s page.</p>
</article>
</details>

<details>
    <summary>Can I bring a pet?</summary>
    <article>
        <p>Sorry, no pets are allowed at GameCon.</p>
</article>
</details>

<details>
 <summary>Info desk</summary>
    <article>

        <p><b>When you arrive, go to the info desk first</b>; that’s where you sort out your registration, accommodation, materials, money and everything else. Don’t hesitate to stop by the info desk later too, whenever you need to sort something out during GameCon.</p>
        <p>
            <b>Opening hours</b>:
        <ul>
            <li>Wednesday from about 16:00</li>
            <li>Thursday 9:00–21:00</li>
            <li>Friday 8:30–21:00</li>
            <li>Saturday 8:30–20:00</li>
            <li>Sunday 8:30–16:00</li>
        </ul>
        </p>
<p>Before you leave, <b>settle any amount you still owe</b> for activities, accommodation or food added later, online or at the info desk. If you’ve paid too much, you can either keep the credit for next year or we can refund it – preferably by bank transfer.</p>
    </article>
</details>

<details>
    <summary>Night Lounge and quiet hours</summary>
    <article>
        <p>You’ll find the Night Lounge (Noční kecárna) <b>in the Vrtule club</b>. It will be open every day until 3:00.</p>

        <p>When socialising outside, please remember that <b>night-time quiet hours apply by law</b>. And when you’re inside, be considerate of those who are already asleep. Any trouble would fall on GameCon too, and we all want to stay on good terms with the halls and the police.</p>
    </article>
</details>


<h2 id="ubytovani">Accommodation at GameCon</h2>

   <p><b>You can order accommodation <a href="prihlaska">in the registration form</a></b>. You always order just a bed, not a whole room, and every participant who wants to stay overnight has to book it individually. In the registration form you can also say who you’d like to share a room with, and if possible, we’ll arrange it.</p>

<p>Check-in is possible <b>from Wednesday, from about 16:00</b>.</p>

<p><b>You can also order accommodation on site</b>. In that case, ask at the info desk about free beds. We’ll try to find you a place, but please note that we can’t guarantee the roommates you’d like, nor that the type of room you’d prefer will be available.</p>

<p><b>Before you leave</b>, tidy your room, strip the bed linen, take out the rubbish if it doesn’t fit in the bin, and return your key to the porter’s lodge. Please <b>leave your room by 14:00 on Sunday</b> (or by 9:00 on Monday if you volunteer to help clean up after GameCon).</p>

<p>If you order accommodation but then don’t come to GameCon, we can’t refund the money.</p>


<details>
    <summary>Classic rooms</summary>
    <article>
        <p>The accommodation is <b>in the halls of residence</b>. The rooms are grouped in units: a toilet and showers are shared by two rooms, the rooms have pillows, duvets and bed linen, and there is a fridge in the unit’s hallway. <b>Everyone staying will have their own room key</b> (losing a key costs a penalty of CZK 2,500, because it would mean replacing several locks and keys in the system).</p>

<p>A unit has either two double rooms, or one triple and one double room, so there are at most five of you sharing a unit. We can’t guarantee which type of unit you’ll be in.</p>

<p>A single room means a double room just for you – the other bed stays empty and nobody else will be put in with you.</p>
      </article>
</details>

<details>
    <summary>Hotel rooms</summary>
    <article>
<p>If you’re looking for more comfort and privacy, you can choose one of the hotel rooms. Compared with the classic accommodation, they offer <b>a quieter setting and nicer, more spacious rooms</b>, and <b>breakfast is included in the price</b> – a buffet in the hotel restaurant right in the building. <b>Everyone staying has their own room key</b> (losing a key costs a penalty of CZK 2,500, because it would mean replacing several locks and keys in the system).</p>

<p>The hotel rooms come in two categories – Standard and Deluxe.</p>

<p><b>Standard</b><br>
A unit has one single and one double room with a shared bathroom and toilet. The rooms have basic hotel amenities – a TV, a kettle, a fridge, a hairdryer and towels.</p>

<img src="https://gamecon.cz/soubory/obsah/obrazky/hotelove-pokoje-ostrava/jednoluzkovy-pokoj-standard.jpg"
     alt="Standard single room"
     width="250"
     style="margin-right: 10px;">

<img src="https://gamecon.cz/soubory/obsah/obrazky/hotelove-pokoje-ostrava/dvouluzkovy-pokoj-standard.jpg"
     alt="Standard double room"
     width="250"
     style="margin-right: 10px;">

<img src="https://gamecon.cz/soubory/obsah/obrazky/hotelove-pokoje-ostrava/koupelna-standard.jpg"
     alt="Standard bathroom"
     width="250">

<p><b>Deluxe</b><br>
<p>The more private option, which comes in three forms:
<br>– two single rooms with a shared bathroom and toilet,
<br>– a single room with its own bathroom and toilet,
<br>– a double room with its own bathroom and toilet.</p>

<p>The rooms are more spacious and better furnished than the Standard ones. The amenities are the same: a TV, a kettle, a fridge, a hairdryer and towels.</p>

<img src="https://gamecon.cz/soubory/obsah/obrazky/hotelove-pokoje-ostrava/jednoluzkovy-pokoj-deluxe.jpg"
     alt="Deluxe single room"
     width="250"
     style="margin-right: 10px;">

<img src="https://gamecon.cz/soubory/obsah/obrazky/hotelove-pokoje-ostrava/dvouluzkovy-pokoj-deluxe.jpg"
     alt="Deluxe double room"
     width="250"
     style="margin-right: 10px;">

<img src="https://gamecon.cz/soubory/obsah/obrazky/hotelove-pokoje-ostrava/koupelna-deluxe.jpg"
     alt="Deluxe bathroom"
     width="250">
</article>
</details>

<details>
    <summary>Accessible rooms</summary>
    <article>
   <p>There are several wheelchair-accessible units at the venue. If you’d like to stay in one, order a bed in the room type you want (single/double) and write to us at <a href="mailto:info@gamecon.cz">info@gamecon.cz</a>.</p>

<p>Otherwise, it’s the classic unit-type accommodation <b>in the halls of residence</b>. A unit consists of one single and one double room with a shared bathroom and toilet. The rooms have pillows, duvets and bed linen, and there is a fridge in the unit’s hallway. <b>Everyone staying will have their own room key</b> (losing a key costs a penalty of CZK 2,500, because it would mean replacing several locks and keys in the system).</p>
      </article>
</details>


## Food at GameCon

<details>
    <summary>Meals in the canteen</summary>
    <article>
        <p>In the <a href="prihlaska">registration form</a> you can also order <b>breakfasts</b>, <b>lunches</b> and <b>dinners</b> in advance, served by the VŠB university canteen (Menza VŠB). The menu will be available a few days before GameCon.</p>

        <p>Meals are served <b>in the canteen</b> at these times:
        <ul>
            <li>breakfast 8:00–10:00</li>
            <li>lunch 12:00–14:00 (on Sunday 13:00–15:00)</li>
            <li>dinner 17:30–19:30</li>
        </ul>
        </p>

<p>Meals are handed out for meal vouchers, which you get at the info desk when you arrive. You can also <b>order or cancel meals for the next day at the info desk, by the morning of the day before at the latest</b>. If you order a meal at the info desk, you get a voucher; if you cancel one, you hand the voucher back.</p>
    </article>
</details>

<details>
    <summary>Food truck and coffee stand next to the meeting point</summary>
    <article>

        <p><b>Next to the meeting point</b> you’ll find a <b>coffee stand</b> run by Laura Coffee, a local café and roastery, and a <b>food truck</b> all day long.</p>

<p>Food truck opening hours: 10:00–20:00</p>

<p>Coffee stand opening hours:
        <ul>
            <li>Thursday 14:00–19:15</li>
            <li>Friday 9:00–19:15</li>
            <li>Saturday 9:00–19:15</li>
            <li>Sunday 9:00–13:00</li>
        </ul>
        </p>


    </article>
</details>

<details>
    <summary>Vrtule club and bistro</summary>
    <article>

        <p>Opposite the halls of residence is the <b>Vrtule club and bistro</b>, where you can order food, drinks and alcohol. At night, <b>you’ll find the Night Lounge here</b>.</p>

<p>You can order hot food here, but bear in mind that it’s a regular restaurant, so it will take a while.</p>

<p>The bistro will serve food 14:00–22:00. You can order drinks, alcoholic or not, between 14:00 and 1:00.</p>

        </article>
</details>

<details>
    <summary>Tea room</summary>
    <article>

   <p><b>Behind the board game library</b> there’s a stand of the Smokehill tea room, where you can order <b>tea, snacks and shisha</b> – and borrow a smaller board game to go with them, for example.</p>

<p><p>The tea room will be open daily 8:30–2:00.</p>
    </article>
</details>


<details>
    <summary>Kitchenettes in the accommodation</summary>
    <article>

   <p>You can cook in the accommodation. Every floor has shared kitchenettes with a <b>ceramic hob and a microwave</b>. Note that they <b>have no dishes or cookware</b>. If you’ve booked accommodation, you’ll have a fridge in your unit.</p>
    </article>
</details>

<details>
    <summary>Drinks at the venue</summary>
    <article>

  <p>As for drinks, <b>there are water dispensers all around the venue</b> that you can use as much as you like.</p>

If you fancy a coffee, stop by the <b>coffee stand next to the meeting point</b>; for tea, pop into the <b>Smokehill tea room behind the board game library</b>; and for <b>alcohol</b>, head to <b>the Vrtule club</b>.
    </article>
</details>


## Important contacts at GameCon

<b>Info desk</b>: Got a problem (practical or any other)? The info desk will help you, or point you in the right direction. If it’s an emergency, or they’ve already closed, call <a href="tel:+420735513899">+420 735 513 899</a>.

  <p>
            <b>Opening hours</b>:
        <ul>
            <li>Wednesday from about 16:00</li>
            <li>Thursday 9:00–21:00</li>
            <li>Friday 8:30–21:00</li>
            <li>Saturday 8:30–20:00</li>
            <li>Sunday 8:30–16:00</li>
        </ul>
        </p>


<b>Medic</b>: Injured or ill? We have a medic at GameCon. You can reach them directly on <a href="tel:+420735540479">+420 735 540 479</a> or through the info desk.

<b>Kindred Spirit</b>: Has something unpleasant happened, or are you not feeling well and want to talk about it? Then let our Kindred Spirit (Spřízněná duše) know. During GameCon you can call <a href="tel:+420705943002">+420 705 943 002</a>; outside GameCon, write to [spriznenaduseGC@gmail.com](mailto:spriznenaduseGC@gmail.com). On the other end you’ll find our
qualified psychologist Míša, who will be very glad to help you. Really. And everything you tell her stays confidential, unless you want otherwise.


<h2 id="dotazniky">Feedback questionnaires</h2>

<p>Your opinion matters to us! Through your feedback we get comments and ideas that we love working with to improve GameCon and make it a better experience year after year.</p>

<ul>
<li><strong><a href="https://forms.gle/zkjgMmJXnxDVrPME7" target="_blank" rel="noopener noreferrer">General feedback</a></strong></li>
</ul>

<p>Don’t forget to rate the individual activities and game masters too. GameCon is a labour of love for all of us, so we’re always glad to hear what you liked, or what we can work on for next year.</p>

<ul>
<li><strong><a href="https://forms.gle/pTYdB9ncmz8FvWHK7" target="_blank" rel="noopener noreferrer">Action games and bonuses</a></strong></li>
<li><strong><a href="https://forms.gle/2v5cx5LK2Ynr43uq6" target="_blank" rel="noopener noreferrer">Celohra</a></strong></li>
<li><strong><a href="https://forms.gle/J7t1PjeTby6yzyG57" target="_blank" rel="noopener noreferrer">Board game library, tournaments and turbo tournaments</a></strong></li>
<li><strong><a href="https://forms.gle/iSd9WK6kScSjqoVb6" target="_blank" rel="noopener noreferrer">Epic board games</a></strong></li>
<li><strong><a href="https://forms.gle/KWfZePrkDVdQCJAw6" target="_blank" rel="noopener noreferrer">Larps</a></strong></li>
<li><strong><a href="https://forms.gle/5tbjsJYPkgA7FDEA6" target="_blank" rel="noopener noreferrer">Legends of the Adventurers’ Club</a></strong></li>
<li><strong><a href="https://forms.gle/TY8gM2JSmbSAB2Yh7" target="_blank" rel="noopener noreferrer">Talks</a></strong></li>
<li><strong><a href="https://forms.gle/3f6bJ7FfSvdFob9V9" target="_blank" rel="noopener noreferrer">RPG</a></strong></li>
<li><strong><a href="https://forms.gle/LR6FVdXqUpWdxtaX8" target="_blank" rel="noopener noreferrer">Wargaming and miniature painting</a></strong></li>
<li><strong><a href="https://forms.gle/Xk3feyBvJ6eWk1mz5" target="_blank" rel="noopener noreferrer">D&amp;D tournament</a></strong></li>
</ul>

<p>And if you’d like to help us make GameCon better from the inside as an organiser, we’ll be glad to have you on board! You’ll find more information and the positions we’re currently looking for <a href="https://gamecon.cz/organizacni-vypomoc">here</a>.</p>
MD;

$novyObsahEn = <<<'MD'
# Practical information

(navigace-sekci)

**Coming from abroad?** GameCon is aimed primarily at Czech- and Slovak-speaking participants. Only a limited number of activities are run in English, and the signs at the venue are in Czech only. You’re very welcome all the same – and if you’re not sure about anything, just ask us.

## Important dates

(widget:terminy)

## Quick links: brochure, site maps and menu

To make your experience even better, we’ve prepared a **[guide
brochure](https://gamecon.cz/soubory/obsah/download/brozura_2026.pdf)** (in Czech) with all the important information, maps, links and contacts. We recommend downloading it to your phone so you have it at hand when you actually need it! The same brochure is also [right here on the website](brozura): it opens straight away, with nothing to download, and is easier to read on a phone than the PDF.

You can download the **site map** separately [here](https://gamecon.cz/soubory/obsah/materialy/obecne/ostrava_mapa_arealu.pdf) (in Czech). A more detailed **map of the indoor spaces** is [here](https://gamecon.cz/soubory/obsah/materialy/obecne/ostrava_mapa_vnitrnich_prostor.pdf) (in Czech).

And the **menu is on [this page](https://gamecon.cz/jidelnicek)**.

## Registering for GameCon and prices

There is **no entry fee** at GameCon, so you can take part in the festival for its whole duration completely **free of charge**. You only pay for the activities, accommodation and food you **actually order**. The board game library, talks and part of the side programme are free!

All you need to do is create a GameCon account and, once registration opens, fill in the [registration form](prihlaska).

You **pay for your orders in [Finances](finance)** by bank transfer. Don’t forget to **settle your balance before the 1st and 2nd waves of cancellations** (dates above or in [Finances](finance)). If your orders stay unpaid, we’ll have to cancel some of them.

And if you **order extra activities during GameCon**, don’t forget to **check your balance at the end and either pay online or stop by the info desk** (you can pay by instant bank transfer or in cash).

## How activities work

We warmly recommend trying sections you don’t know too! Unless stated otherwise, all games are suitable for newcomers and the game masters will be happy to show you the ropes. You’ll find everything you need to know in the descriptions of the individual lines of activities.

<details markdown="1">
<summary>Programme waves and signing up for activities</summary>

<article markdown="1">

Instead of everything opening at once, signing up for activities is split into several waves, which helps spread the rush. **If you miss the first wave, don’t despair – the second and third offer plenty of interesting options that are just as much fun**.

Once a programme wave opens, you can sign up for an activity on the page of its line or through the [Programme](program). Many activities have limited capacity, so **we recommend signing up as soon as they open** to make sure you get a place.

The exceptions are:

- **Board game library**
  You don’t need to sign up for the board game library at all – just register for GameCon, check in at the info desk and you can play for free.
- **Talks**
  Talks have no capacity limit and are free for participants; just sign up for them either through the [Programme](program) or on their [line of activities](prednasky).

</article>
</details>

<details markdown="1">
<summary>Watching activities</summary>

<article markdown="1">

If an activity that caught your eye is already full, you can start watching it. You’ll then **get an e-mail notification** when someone drops out, and you can take the place. Watch out: the number of watchers isn’t limited, so someone may still beat you to it – **we recommend reacting quickly**.

So that activities aren’t blocked for other participants, **you can’t be signed up for one activity and watch another one at the same time**. You have to decide whether you’d rather hope that a place frees up, or go for a programme that appeals to you less but is a sure thing.

Feel free to use watching during GameCon too – people drop out of many games literally at the last minute, so you might manage to snag a place.

</article>
</details>

<details id="tymovky" markdown="1">
<summary>Team activities</summary>

<article markdown="1">

You’ll recognise team activities by the *týmová* (team) tag. You’ll come across them most often in the D&D tournament, the Legends of the Adventurers’ Club and in action games and bonuses.

Signing up for team activities has two parts – the captain and the team members.

The **captain** is whoever signs up for the team activity first and marks themselves as captain. Start by signing up for the activity as usual, then click *Založit nový tým* (Create a new team) in the window that pops up. If the activity allows it, also choose the rounds you want to play in, and then confirm the team with the *Přihlásit se jako kapitán* (Sign up as the captain) button.

<p style="text-align:center;">
    <img src="https://gamecon.cz/soubory/obsah/aktivity/tymovky/Tymovky_1.png" alt="How to sign up as team captain" style="max-width: 450px; width: 100%; height: auto; border: 1px solid #d0d0d0; border-radius: 6px; margin: 10px 0;">
</p>

From that moment, you have **72 hours during which the team can be edited** before it gets locked. You can change its name, or have one generated by clicking the dice icon. You’ll also see a four-character code – send it to the other team members so they can join. You can change the team size and decide whether the team is private, meaning people can join only with the code, or public, so anyone can join. Once the team is complete and you’re happy with it, just click *Zamknout tým a začít hrát* (Lock the team and start playing), which closes the team so it can no longer be edited.

<p style="text-align:center;">
    <img src="https://gamecon.cz/soubory/obsah/aktivity/tymovky/Tymovky_2.png" alt="Editing a team" style="max-width: 450px; width: 100%; height: auto; border: 1px solid #d0d0d0; border-radius: 6px; margin: 10px 0;">
</p>

**Only the captain can edit the team like this**. If you close the team editing by mistake, you can get back to it by clicking *tým* (team) next to the activity in your programme.

<p style="text-align:center;">
    <img src="https://gamecon.cz/soubory/obsah/aktivity/tymovky/Tymovky_3.png" alt="How to get back to editing a team" style="max-width: 450px; width: 100%; height: auto; border: 1px solid #d0d0d0; border-radius: 6px; margin: 10px 0;">
</p>

For the **other players in the team**, signing up is even easier. Sign up for the activity as usual and enter the code the captain sends you into the team code field, or sign up for a public team and click *Připojit se* (Join). Now just wait for the captain to lock the team and you’re all set.

<p style="text-align:center;">
    <img src="https://gamecon.cz/soubory/obsah/aktivity/tymovky/Tymovky_1.png" alt="How to sign up as a team member" style="max-width: 450px; width: 100%; height: auto; border: 1px solid #d0d0d0; border-radius: 6px; margin: 10px 0;">
</p>

</article>
</details>

<details markdown="1">
<summary>Getting to your activities</summary>

<article markdown="1">

**Meet 15 minutes before the activity starts** at the meeting point (Sraziště), by the flag of the activity’s section. You’ll find the meeting point on the open space **in front of the halls of residence**. If you aren’t there on time, the game master may call you (keep your phone switched on), or your place may go to a substitute!

If you know in advance that **you’ll be late** but still plan to come, **let the info desk know, in person or by phone**. We’ll pass the message on to the game master.

**For a talk, go straight to the talks room. To get there, go through the lobby into building B, turn right just behind the door, and at the end of the corridor on the right you’ll find a door with a sign saying Přednášky (Talks)**.

**You can drop in to the board game library** every day from 8:00 until 3:00 at night (from 14:00 on Thursday and until 14:00 on Sunday). You’ll find it in the gyms and in the corridor between buildings A and C, behind the info desk.

</article>
</details>

<details markdown="1">
<summary>What if I can’t come – cancellation terms</summary>

<article markdown="1">

**If you can’t come**, **ideally cancel as soon as you know** (through the [programme](program) or at the info desk). It makes it easier for us to find substitutes, and you’ll also avoid paying the full cancellation fee.

The cancellation terms work like this:

- If you cancel **more than 24 hours in advance**, you won’t be charged any cancellation fee.
- If you cancel **less than 24 hours in advance**, you’ll pay half the price of the activity.
- If you **don’t turn up at all**, you’ll have to pay the full amount.

</article>
</details>

<details markdown="1">
<summary>Substitutes</summary>

<article markdown="1">

People drop out of many activities literally at the last minute, so you may be lucky and grab a place in a game even without signing up for it in advance. **Hang around the substitutes’ flag**, or step forward if you see a game master looking for a substitute.

As a substitute, **you pay the full price of the activity**; the game master adds the activity to your programme afterwards by entering you in the attendance list. So **at the end of GameCon, make sure your balance isn’t in the red** – if it is, either settle it online or stop by the info desk (instant bank transfer or cash).

</article>
</details>

## Minors and children

If you are **under 15**, send us a scan of the signed [parental consent form](https://gamecon.cz/soubory/obsah/materialy/2026/souhlas_rodicu_2026.pdf) (in Czech) for taking part in GameCon at [info@gamecon.cz](mailto:info@gamecon.cz) in advance.

When choosing activities, check their **age limit** (every activity has a tag with the minimum age). If you are below the age limit but think you can handle the game, try getting in touch with the head of the section (you’ll find their contact on the section’s page under Activities) and agree on it directly with them.

If you only want to supervise a child during an activity, **arrange it in advance** with the game master through the head of the section, to find out whether it’s possible. If not, please respect the game master’s wishes.

## Rules of participation

<details markdown="1">
<summary>1. Don’t be an idiot</summary>

<article markdown="1">

If something interesting crosses your mind, try to think it through before you do it – especially in the evening! Be considerate of yourself and others. If you behave inappropriately or dangerously, a game master may exclude you from an activity and/or an organiser from GameCon, even without giving a reason or a refund. And for good. It has never happened so far and we’d like to keep it that way.

</article>
</details>

<details markdown="1">
<summary>2. Drink only as much as you can handle</summary>

<article markdown="1">

If you throw up somewhere, we’re the ones who have to deal with it (and clean it up), which certainly doesn’t add to our fun or mood – and surely not to that of anyone else around either.

</article>
</details>

<details markdown="1">
<summary>3. Quiet hours</summary>

<article markdown="1">

They exist and GameCon is no exception. Some participants want to sleep, and many organisers and game masters really need to, so that GameCon works for you too. And we want to stay on good terms with the university and the police.

So keep the mess to a minimum – both noise and litter – outside in the street and in the corridors. For late nights, head to the Night Lounge (Noční kecárna) in the Vrtule club, or to the board game library.

</article>
</details>

<details markdown="1">
<summary>4. Try to help us</summary>

<article markdown="1">

We can’t be everywhere. If you come across a problem or something missing, try to fix it yourself, or let us know at the info desk or through an organiser.

</article>
</details>

<details markdown="1">
<summary>5. Meet us halfway</summary>

<article markdown="1">

When we ask for something or tell you something, we have a reason for it, but not always the time (or energy) to explain it. Please do it, even if it seems strange or pointless to you.

</article>
</details>

## The venue

<details markdown="1">
<summary>Where does GameCon take place and how do I get there?</summary>

<article markdown="1">

**GameCon** takes place in **Ostrava, at the halls of residence of VSB – Technical University of Ostrava**. The address is **Studentská 1770/1, Ostrava-Poruba** (in Waze, just enter “GameCon”).

**From Ostrava-Svinov railway station** you can get there **by bus** (stop Poruba, Studentské koleje) or **by tram** from Svinovské mosty (stop VŠB-TUO), followed by a few minutes’ walk through the campus. You can buy a ticket right on board with a contactless card.

If you come by car, you can park in the surrounding streets, but note that finding a free space may be harder during GameCon. **Street parking around the halls is free, and there are also large car parks on the campus, but some of them are paid**.

</article>
</details>

<details markdown="1">
<summary>Is GameCon suitable for wheelchair users?</summary>

<article markdown="1">

**The venue is wheelchair accessible**. There are also several accessible units for accommodation. If you need a bed in one of them, write to us at [info@gamecon.cz](mailto:info@gamecon.cz).

However, some activities may not be wheelchair accessible – typically some larps or action games. If you want to check a specific programme, write to the head of the section. You’ll find their e-mail on the section’s page.

</article>
</details>

<details markdown="1">
<summary>Can I bring a pet?</summary>

<article markdown="1">

Sorry, no pets are allowed at GameCon.

</article>
</details>

<details markdown="1">
<summary>Info desk</summary>

<article markdown="1">

**When you arrive, go to the info desk first**; that’s where you sort out your registration, accommodation, materials, money and everything else. Don’t hesitate to stop by the info desk later too, whenever you need to sort something out during GameCon.

**Opening hours**:

- Wednesday from about 16:00
- Thursday 9:00–21:00
- Friday 8:30–21:00
- Saturday 8:30–20:00
- Sunday 8:30–16:00

Before you leave, **settle any amount you still owe** for activities, accommodation or food added later, online or at the info desk. If you’ve paid too much, you can either keep the credit for next year or we can refund it – preferably by bank transfer.

</article>
</details>

<details markdown="1">
<summary>Night Lounge and quiet hours</summary>

<article markdown="1">

You’ll find the Night Lounge (Noční kecárna) **in the Vrtule club**. It will be open every day until 3:00.

When socialising outside, please remember that **night-time quiet hours apply by law**. And when you’re inside, be considerate of those who are already asleep. Any trouble would fall on GameCon too, and we all want to stay on good terms with the halls and the police.

</article>
</details>

<h2 id="ubytovani">Accommodation at GameCon</h2>

**You can order accommodation [in the registration form](prihlaska)**. You always order just a bed, not a whole room, and every participant who wants to stay overnight has to book it individually. In the registration form you can also say who you’d like to share a room with, and if possible, we’ll arrange it.

Check-in is possible **from Wednesday, from about 16:00**.

**You can also order accommodation on site**. In that case, ask at the info desk about free beds. We’ll try to find you a place, but please note that we can’t guarantee the roommates you’d like, nor that the type of room you’d prefer will be available.

**Before you leave**, tidy your room, strip the bed linen, take out the rubbish if it doesn’t fit in the bin, and return your key to the porter’s lodge. Please **leave your room by 14:00 on Sunday** (or by 9:00 on Monday if you volunteer to help clean up after GameCon).

If you order accommodation but then don’t come to GameCon, we can’t refund the money.

<details markdown="1">
<summary>Classic rooms</summary>

<article markdown="1">

The accommodation is **in the halls of residence**. The rooms are grouped in units: a toilet and showers are shared by two rooms, the rooms have pillows, duvets and bed linen, and there is a fridge in the unit’s hallway. **Everyone staying will have their own room key** (losing a key costs a penalty of CZK 2,500, because it would mean replacing several locks and keys in the system).

A unit has either two double rooms, or one triple and one double room, so there are at most five of you sharing a unit. We can’t guarantee which type of unit you’ll be in.

A single room means a double room just for you – the other bed stays empty and nobody else will be put in with you.

</article>
</details>

<details markdown="1">
<summary>Hotel rooms</summary>

<article markdown="1">

If you’re looking for more comfort and privacy, you can choose one of the hotel rooms. Compared with the classic accommodation, they offer **a quieter setting and nicer, more spacious rooms**, and **breakfast is included in the price** – a buffet in the hotel restaurant right in the building. **Everyone staying has their own room key** (losing a key costs a penalty of CZK 2,500, because it would mean replacing several locks and keys in the system).

The hotel rooms come in two categories – Standard and Deluxe.

**Standard**<br>
A unit has one single and one double room with a shared bathroom and toilet. The rooms have basic hotel amenities – a TV, a kettle, a fridge, a hairdryer and towels.

<img src="https://gamecon.cz/soubory/obsah/obrazky/hotelove-pokoje-ostrava/jednoluzkovy-pokoj-standard.jpg" alt="Standard single room" width="250" style="margin-right: 10px;">
<img src="https://gamecon.cz/soubory/obsah/obrazky/hotelove-pokoje-ostrava/dvouluzkovy-pokoj-standard.jpg" alt="Standard double room" width="250" style="margin-right: 10px;">
<img src="https://gamecon.cz/soubory/obsah/obrazky/hotelove-pokoje-ostrava/koupelna-standard.jpg" alt="Standard bathroom" width="250">

**Deluxe**<br>

The more private option, which comes in three forms:<br>
– two single rooms with a shared bathroom and toilet,<br>
– a single room with its own bathroom and toilet,<br>
– a double room with its own bathroom and toilet.

The rooms are more spacious and better furnished than the Standard ones. The amenities are the same: a TV, a kettle, a fridge, a hairdryer and towels.

<img src="https://gamecon.cz/soubory/obsah/obrazky/hotelove-pokoje-ostrava/jednoluzkovy-pokoj-deluxe.jpg" alt="Deluxe single room" width="250" style="margin-right: 10px;">
<img src="https://gamecon.cz/soubory/obsah/obrazky/hotelove-pokoje-ostrava/dvouluzkovy-pokoj-deluxe.jpg" alt="Deluxe double room" width="250" style="margin-right: 10px;">
<img src="https://gamecon.cz/soubory/obsah/obrazky/hotelove-pokoje-ostrava/koupelna-deluxe.jpg" alt="Deluxe bathroom" width="250">

</article>
</details>

<details markdown="1">
<summary>Accessible rooms</summary>

<article markdown="1">

There are several wheelchair-accessible units at the venue. If you’d like to stay in one, order a bed in the room type you want (single/double) and write to us at [info@gamecon.cz](mailto:info@gamecon.cz).

Otherwise, it’s the classic unit-type accommodation **in the halls of residence**. A unit consists of one single and one double room with a shared bathroom and toilet. The rooms have pillows, duvets and bed linen, and there is a fridge in the unit’s hallway. **Everyone staying will have their own room key** (losing a key costs a penalty of CZK 2,500, because it would mean replacing several locks and keys in the system).

</article>
</details>

## Food at GameCon

<details markdown="1">
<summary>Meals in the canteen</summary>

<article markdown="1">

In the [registration form](prihlaska) you can also order **breakfasts**, **lunches** and **dinners** in advance, served by the VŠB university canteen (Menza VŠB). The menu will be available a few days before GameCon.

Meals are served **in the canteen** at these times:

- breakfast 8:00–10:00
- lunch 12:00–14:00 (on Sunday 13:00–15:00)
- dinner 17:30–19:30

Meals are handed out for meal vouchers, which you get at the info desk when you arrive. You can also **order or cancel meals for the next day at the info desk, by the morning of the day before at the latest**. If you order a meal at the info desk, you get a voucher; if you cancel one, you hand the voucher back.

</article>
</details>

<details markdown="1">
<summary>Food truck and coffee stand next to the meeting point</summary>

<article markdown="1">

**Next to the meeting point** you’ll find a **coffee stand** run by Laura Coffee, a local café and roastery, and a **food truck** all day long.

Food truck opening hours: 10:00–20:00

Coffee stand opening hours:

- Thursday 14:00–19:15
- Friday 9:00–19:15
- Saturday 9:00–19:15
- Sunday 9:00–13:00

</article>
</details>

<details markdown="1">
<summary>Vrtule club and bistro</summary>

<article markdown="1">

Opposite the halls of residence is the **Vrtule club and bistro**, where you can order food, drinks and alcohol. At night, **you’ll find the Night Lounge here**.

You can order hot food here, but bear in mind that it’s a regular restaurant, so it will take a while.

The bistro will serve food 14:00–22:00. You can order drinks, alcoholic or not, between 14:00 and 1:00.

</article>
</details>

<details markdown="1">
<summary>Tea room</summary>

<article markdown="1">

**Behind the board game library** there’s a stand of the Smokehill tea room, where you can order **tea, snacks and shisha** – and borrow a smaller board game to go with them, for example.

The tea room will be open daily 8:30–2:00.

</article>
</details>

<details markdown="1">
<summary>Kitchenettes in the accommodation</summary>

<article markdown="1">

You can cook in the accommodation. Every floor has shared kitchenettes with a **ceramic hob and a microwave**. Note that they **have no dishes or cookware**. If you’ve booked accommodation, you’ll have a fridge in your unit.

</article>
</details>

<details markdown="1">
<summary>Drinks at the venue</summary>

<article markdown="1">

As for drinks, **there are water dispensers all around the venue** that you can use as much as you like.

If you fancy a coffee, stop by the **coffee stand next to the meeting point**; for tea, pop into the **Smokehill tea room behind the board game library**; and for **alcohol**, head to **the Vrtule club**.

</article>
</details>

## Important contacts at GameCon

**Info desk**: Got a problem (practical or any other)? The info desk will help you, or point you in the right direction. If it’s an emergency, or they’ve already closed, call [+420 735 513 899](tel:+420735513899).

**Opening hours**:

- Wednesday from about 16:00
- Thursday 9:00–21:00
- Friday 8:30–21:00
- Saturday 8:30–20:00
- Sunday 8:30–16:00

**Medic**: Injured or ill? We have a medic at GameCon. You can reach them directly on [+420 735 540 479](tel:+420735540479) or through the info desk.

**Kindred Spirit**: Has something unpleasant happened, or are you not feeling well and want to talk about it? Then let our Kindred Spirit (Spřízněná duše) know. During GameCon you can call [+420 705 943 002](tel:+420705943002); outside GameCon, write to [spriznenaduseGC@gmail.com](mailto:spriznenaduseGC@gmail.com). On the other end you’ll find our
qualified psychologist Míša, who will be very glad to help you. Really. And everything you tell her stays confidential, unless you want otherwise.

<h2 id="dotazniky">Feedback questionnaires</h2>

Your opinion matters to us! Through your feedback we get comments and ideas that we love working with to improve GameCon and make it a better experience year after year.

- **<a href="https://forms.gle/zkjgMmJXnxDVrPME7" target="_blank" rel="noopener noreferrer">General feedback</a>**

Don’t forget to rate the individual activities and game masters too. GameCon is a labour of love for all of us, so we’re always glad to hear what you liked, or what we can work on for next year.

- **<a href="https://forms.gle/pTYdB9ncmz8FvWHK7" target="_blank" rel="noopener noreferrer">Action games and bonuses</a>**
- **<a href="https://forms.gle/2v5cx5LK2Ynr43uq6" target="_blank" rel="noopener noreferrer">Celohra</a>**
- **<a href="https://forms.gle/J7t1PjeTby6yzyG57" target="_blank" rel="noopener noreferrer">Board game library, tournaments and turbo tournaments</a>**
- **<a href="https://forms.gle/iSd9WK6kScSjqoVb6" target="_blank" rel="noopener noreferrer">Epic board games</a>**
- **<a href="https://forms.gle/KWfZePrkDVdQCJAw6" target="_blank" rel="noopener noreferrer">Larps</a>**
- **<a href="https://forms.gle/5tbjsJYPkgA7FDEA6" target="_blank" rel="noopener noreferrer">Legends of the Adventurers’ Club</a>**
- **<a href="https://forms.gle/TY8gM2JSmbSAB2Yh7" target="_blank" rel="noopener noreferrer">Talks</a>**
- **<a href="https://forms.gle/3f6bJ7FfSvdFob9V9" target="_blank" rel="noopener noreferrer">RPG</a>**
- **<a href="https://forms.gle/LR6FVdXqUpWdxtaX8" target="_blank" rel="noopener noreferrer">Wargaming and miniature painting</a>**
- **<a href="https://forms.gle/Xk3feyBvJ6eWk1mz5" target="_blank" rel="noopener noreferrer">D&D tournament</a>**

And if you’d like to help us make GameCon better from the inside as an organiser, we’ll be glad to have you on board! You’ll find more information and the positions we’re currently looking for [here](https://gamecon.cz/organizacni-vypomoc).
MD;

$normalizuj = static fn (?string $text): string => trim(str_replace("\r\n", "\n", (string)$text));

$soucasnyObsahEn = $normalizuj($stranka['obsah_en']);
if ($soucasnyObsahEn !== '' && $soucasnyObsahEn !== $normalizuj($puvodniObsahEn)) {
    // edited in the admin (or already the new text)
    return;
}

$novyObsahEnSql = "'" . $this->connection->real_escape_string($novyObsahEn) . "'";
$this->q(<<<SQL
UPDATE stranky
SET obsah_en = {$novyObsahEnSql}
WHERE id_stranky = {$stranka['id_stranky']}
SQL,
);
