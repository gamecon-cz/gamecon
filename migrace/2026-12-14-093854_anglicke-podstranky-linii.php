<?php

declare(strict_types=1);

/** @var Godric\DbMigrations\Migration $this */

// English content (stranky.obsah_en) of the subpages of the activity lines that were still Czech under /en/: Legends
// of the Adventurers' Club, the D&D/JaD tournament, the DrD Championship, Celohra (past years and its in-fiction
// pages), the wargaming painting challenge and the intro of the workshops. The Czech content (obsah) stays untouched.
// Structure, links, images, widgets and e-mail addresses are the same as in the Czech text.
// Repeatable: the text is written only while obsah_en is empty (NULL, or blank as the admin form saves it), so an
// English text an editor wrote in the admin is never overwritten. Does nothing for a page that does not exist.
//
// Each translation carries the fingerprint of the Czech text it was made from. When the Czech content of the page is
// still that text, the English one is recorded as up to date (stranky_stav_prekladu, see
// Gamecon\Web\StavPrekladuStranek); when organisers have changed the Czech text meanwhile, no record is written
// and the admin shows the page as "zkontrolovat". The fingerprint ignores e-mail addresses, because development and
// preview databases have them anonymised. The address is matched as greedily as the anonymisation does it
// (AnonymizovanaDatabaze), which also swallows a full stop right after an address.

$normalizuj = static fn(string $text): string => trim(str_replace(["\r\n", "\r"], "\n", $text));
$otiskBezEmailu = static fn(string $text): string => hash(
    'sha256',
    (string)preg_replace('~[\w.+-]+@[\w.-]+~u', '@', $normalizuj($text)),
);

/** @var array<string, array{otiskCeskeho: string, obsahEn: string}> $preklady */
$preklady = [];

$preklady['legendy/fate'] = [
    'otiskCeskeho' => '140e3de64084ff1f1faffe9c3c76971f48dc6d9ef7b2d043079e443b7548f0fa',
    'obsahEn'      => <<<'MD'
#Tales of the Empire and Fate

![](soubory/obsah/legendy/PIFate.jpg)

## Tales of the Empire

Tales of the Empire (Příběhy Impéria, PI for short) is a Czech role-playing game (RPG) by the Ecthelion brothers, Jonáš and Kryštof Ferenc. PI is one of many games that use the Fate RPG system (see below), and it is set in a steampunk and magical Victorian England, or in other parts of the world, at the height of the British Empire.

The setting is a great advantage for beginners, because it builds on widely known and easily imagined realities of actual history, portrayed many times in films, series and books, and then adds fantastic or steampunk elements to them. If you know [Jonathan Strange & Mr Norrell](https://www.youtube.com/watch?v=iE1nsOoTJos), you’ll feel right at home.

In PI you can play any character, from humans to elves or goblins, from dock workers to the highest nobles and politicians. In Legends we play members of a peculiar club, the Adventurers’ Club, a society of individuals from many places who devote themselves to travelling, exploring, solving problems and investigating oddities. 
In other words, a society that people turn to for help when they have nowhere else to go – whether they are ordinary folk or members of the secret service.

- You’ll find a review of Tales of the Empire [HERE](http://www.d20.cz/clanky/produkty/recenze-sote.html) 
- The official site of the game on the Mytago website is  [HERE](http://imperium.mytago.cz/), a description of the core book is [here](http://imperium.mytago.cz/?p=39)
- The official demo version, free to download, is [HERE]( https://www.dropbox.com/s/qdbdn55ao7xi6oq/Pribehy_Imperia_zjednodusena_pravidla.pdf?dl=0) 

## Fate

The strength of the Fate system is that it is simple and concise, yet able to cover a great many situations. It ranks among the universal systems (it doesn’t depend on genre or setting) and also among the skill-based systems. Among RPG players it is one of the most popular and best rated.

Fate uses a simple mechanic of adding a skill to a dice roll, which can then be modified with fate points and aspects. Aspects are short phrases or mottos, defined by the players themselves, that describe their character (they can be anything from a trait or a description to a favourite quote). Fate points are a special resource that lets you influence the game through the story, and you earn them when your aspects make your life complicated.

We play Legends using the second edition of Fate, which Tales of the Empire is based on. Don’t worry if you don’t know Fate, you’ll pick it up very quickly.

- A summary of the Fate rules: [Fate in a Nutshell]( http://www.d20.cz/clanky/pravidla/Fate-a-fae-v-kostce.html)
- A translation of the fourth edition of Fate is [HERE](http://www.d20.cz/clanky/pravidla/preklad-fate-4e-core-system.html), the online version (SRD) is [HERE](http://fatesrd.d20.cz/)
MD,
];

$preklady['legendy/jak-hodnotime-hry'] = [
    'otiskCeskeho' => '77abdfbc59c920ddbf2957090f175f46cd3f93676c5d0afffe5d630144cf5559',
    'obsahEn'      => <<<'MD'
# How we score the games

We have no first, second or third place. The Legends of the Adventurers’ Club are not primarily about competing, but about the experience of linked storytelling in which the stories cross over between groups of players. Even so, we have introduced a scoring system that helps to reflect the quality of the story played, the level of roleplaying and the level of cooperation in the game. The resulting score serves above all as feedback and as a way to reward those who bring creativity, momentum and a distinctive approach to the game. **We have three Categories**, each of which has three Subcategories. It is still simple, yet it lets us describe comprehensively whether a game was (or wasn’t) a winning one.

### Story Creation – How does “A Truly Legendary Story” come about?

Each game is scored on how well the players manage to hold the plot together, develop dramatic moments and bring unexpected twists.

- **Story coherence** – Players who can keep the plot flowing smoothly help to create a cohesive and gripping experience. If the game falls apart into disconnected fragments, or the Game Master has to steer it constantly, its natural momentum weakens.

- **Drama** – tension that draws you into the plot: Actively seeking out dramatic moments and making bold decisions makes the story emotionally stronger. If, on the other hand, the players play too cautiously or avoid conflicts, the game can lose the intensity it needs.

- **Surprise** – refreshing the story with unexpected twists: The best games bring moments the Game Master didn’t expect. Creative players who think outside the usual patterns help to liven up the plot with unexpected developments and make the game unpredictable.

### Character Play – Role play that belongs on the stage

Roleplaying isn’t just about playing by the rules, but about breathing personality into the characters, reflecting the dynamics of the group and tying their fates to the plot.

- **Character personalities**  – Players who give their characters strong personalities make the game authentic and memorable. If the characters come across as flat, are merely a tool for mechanical decision-making and lack a distinctive flavour, the game loses its strong dramatic moments.

- **Group RP** – the connections between players: The best players don’t just play their own characters, they actively support the roleplaying of others. If the group doesn’t work together or the players take no notice of their fellow players’ personalities, the game feels disjointed.

- **Embedding the characters in the story**  – Roleplaying should influence how the story itself develops. Characters who actively shape the plot help to create an experience that can’t be predicted. If the RP doesn’t reach into the story, the plot can become too mechanical.

### Game Effectiveness – How do you turn a defeat into an original solution?

Besides a strong story and good roleplaying, it also matters how the players plan their steps, how they find their way around the information and how they work together as a team.

- **Insight** – Understanding the world and the story: Players who actively gather and analyse information can influence the plot in a considered way. If they get lost in what is going on, the story may be just a string of random events for them.

- **Planning** – An active approach to events: a group that plans its steps well and improvises effectively can lead the story in its own direction. If the players let circumstances drag them along too much, the game can lose momentum.

- **Teamwork** – Effective cooperation between the characters: in a group whose members support each other and make effective use of the differences between their characters, they help to keep the game flowing. If the players act chaotically or ignore their characters’ abilities, the game loses cohesion.

### How does the overall scoring work?

TL;DR: It’s complicated.

---

After both the first and the second game, the game masters fill in the scores for each point on the **group’s record sheet**, from 0 (downright awful) to 5 (excellent). So we have two numbers for each Subcategory, which makes 6 values in total for each parent Category. *It has been a long time since we last saw a score of zero or two ones for any Subcategory.*

Each group gets a total summed score in each of the three main Categories: Story Creation (*A Truly Legendary Story*), Character Play (*A Performance Fit for the Stage*) and Game Effectiveness (*For Originality of Solution*).

The group with the highest score in a given Category typically wins it (*unless it fails completely in the other categories = we also look at the absolute overall summed score, so that the winners aren’t just the roleplayers, or just those who go for the story – and nothing else besides*). However, to keep the competition balanced, we then give the group that Wins in this way a virtual 10 negative points in the other Categories. So far, though, it has never happened that one winning group was so dominant that it won another Category despite this penalty. We then score (evaluate) the next Category. This system helps to encourage variety in play and motivates players towards a balanced combination of creativity, roleplaying and a strategic approach to the game.
MD,
];

$preklady['legendy/prihlaseni'] = [
    'otiskCeskeho' => '3792c18636c0f735a94d1e5b79a1793e05a90d8903f7aca0c06f1d9658085e0d',
    'obsahEn'      => <<<'MD'
# How to sign up for the tournament

![](soubory/obsah/legendy/Door.jpg)

##General procedure

The Legends of the Adventurers’ Club (LKD) are played in two rounds, in three runs. The first run is on Thursday afternoon and Friday morning, the second on Thursday evening and Friday afternoon, and the third on Friday evening and Saturday afternoon – all three runs belong to the same story, so in theory you can sign up for more than one (the individual games are different), but it doesn’t make much sense. **You sign up for the first round only**, for the price shown there – the system will sign you up for the matching second round automatically. 

<p>Signing up for team activities has two parts – the captain and the team members.</p>

<p>The <b>captain</b> is whoever signs up for the team activity first and marks themselves as captain. Start by signing up for the activity as usual, then click <i>Založit nový tým</i> (Create a new team) in the window that pops up. If the activity allows it, also choose the rounds you want to play in, and then confirm the team with the <i>Přihlásit se jako kapitán</i> (Sign up as captain) button.</p>

<p style="text-align:center;">
    <img src="https://gamecon.cz/soubory/obsah/aktivity/tymovky/Tymovky_1_lkd.jpg"
         alt="How to sign up as team captain"
         style="max-width: 450px; width: 100%; height: auto; border: 1px solid #d0d0d0; border-radius: 6px; margin: 10px 0;">
</p>

<p>From that moment, you have <b>72 hours during which the team can be edited</b> before it gets locked. You can change its name, or have one generated by clicking the dice icon. You’ll also see a four-character code – send it to the other team members so they can join. You can change the team size and decide whether the team is private, meaning people can join only with the code, or public, so anyone can join. Once the team is complete and you’re happy with it, just click <i>Zamknout tým a začít hrát</i> (Lock the team and start playing), which closes the team so it can no longer be edited.</p>

<p style="text-align:center;">
    <img src="https://gamecon.cz/soubory/obsah/aktivity/tymovky/Tymovky_2_lkd.jpg"
         alt="Editing a team"
         style="max-width: 450px; width: 100%; height: auto; border: 1px solid #d0d0d0; border-radius: 6px; margin: 10px 0;">
</p>

<p><b>Only the captain can edit the team like this</b>. If you close the team editing by mistake, you can get back to it by clicking <i>tým</i> (team) next to the activity in your programme.</p>

<p style="text-align:center;">
    <img src="https://gamecon.cz/soubory/obsah/aktivity/tymovky/Tymovky_3_lkd.jpg"
         alt="How to get back to editing a team"
          style="max-width: 450px; width: 100%; height: auto; border: 1px solid #d0d0d0; border-radius: 6px; margin: 10px 0;">
</p>

<p>For the <b>other players in the team</b>, signing up is even easier. Sign up for the activity as usual and enter the code the captain sends you into the team code field, or sign up for a public team and click <i>Připojit se</i> (Join). Now just wait for the captain to lock the team and you’re all set.</p>

<p style="text-align:center;">
    <img src="https://gamecon.cz/soubory/obsah/aktivity/tymovky/Tymovky_1_lkd.jpg"
         alt="How to sign up as a team member"
          style="max-width: 450px; width: 100%; height: auto; border: 1px solid #d0d0d0; border-radius: 6px; margin: 10px 0;">
</p>
MD,
];

$preklady['dnd/dm'] = [
    'otiskCeskeho' => 'be760017cb1eac687b3a32df594be18d912838de1f9acde86d480a81f3f73420',
    'obsahEn'      => <<<'MD'
#Dungeon Masters

<!-- Widget that loads the DMs: the DMs are loaded from the activities of the current year (or of last year, if there are none yet) -->
(widget:dnd-pj)

<div style="height: 70px;"></div>

<!--THIS IS THE BACK-TO-SECTION CODE-->

<table><tr>
<td style="vertical-align: top;">
<img src="soubory/obsah/obrazky/arrow-back.png" style= "width: 24px;">
</td>
<td>
<div style="margin-top: 2px;"><a href="dnd">back to the D&D/JaD tournament section</a></div></td>
</tr></table>
MD,
];

$preklady['dnd/jak-se-prihlasit'] = [
    'otiskCeskeho' => '655a171d8e374776b1422ee95fcc5670751373757a9278ca0b9f087c0eea0c6e',
    'obsahEn'      => <<<'MD'
# How to sign up for the tournament

<p>The D&D/JaD tournament (JaD stands for Jeskyně a draci, the Czech edition of D&D) is a team activity, which you’ll recognise by the <i>týmová</i> (team) tag. </p>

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
MD,
];

$preklady['dnd/o-dobrodruzstvi'] = [
    'otiskCeskeho' => 'bb61e20bed9b260e0761c154cf487c66acc5f1a86938852abf137fa9b19fe5de',
    'obsahEn'      => <<<'MD'
#About the adventure

On this page you’ll find all the information about the game world and this year’s adventure. If you’re after general information about how the tournament is organised, you’ll find it in the [About the tournament](https://gamecon.cz/dnd/o-turnaji) section.

##A world after the catastrophe

Welcome, hero, to a world that has survived a great catastrophe. If you’d like to learn more about it, in time you’ll get a chance to look into the scrolls in which our diligent chronicler has recorded the events of the past. Until then, a quick summary will serve you well – and it’s all you need to play the adventure itself. Studying the additional materials isn’t compulsory; they are there purely to round out the atmosphere.


###The Three Tests of the Gods

Hardly anyone today remembers the age of prosperity your kingdom enjoyed before the great catastrophe. Everything changed in a single moment, when the earth split open and hordes of shadow monsters began pouring out of the rifts, immediately attacking every living thing within reach. Their attack lasted barely a few hours, but the rifts appeared absolutely everywhere. When the monsters vanished, they left behind heaps of the dead and the dying. This event later came to be called the **First Test of the Gods – the Test of Fear**.

The monsters’ attacks were survived only by the strongest, those able to stand up to the threat – fortified communities, military units and powerful adventurers. It quickly became clear that while islands of power had managed to repel the onslaught of shadows, some territories had been wiped out entirely. And while some helped the survivors, others sensed an opportunity and decided to conquer the weakened lands. Armies clashed, kingdoms fell and the balance of power shifted dramatically. So many soldiers died in the fighting that the powerful stopped counting. In the end, though, the situation settled. The age of these clashes then came to be known as the **Second Test of the Gods – the Test of Greed**.


Just when it seemed that it was finally all over and the time of renewal was coming, people began to find strange fragments – shards charged with an unknown magic that brought power and ruin in equal measure. The largest shards quickly found their way into the hands of the powerful, and the balance of power shifted once again. Another wave of fighting fully revealed the incredible power of these mysterious shards, and the search for them became an absolute priority for many. The discovery of the fragments is thus regarded as the **Third Test of the Gods – the Test of Responsibility**.

What was really behind these events remains a complete mystery to most beings. The truly powerful, who have some idea of it, do not share their knowledge, and so the tale of the tests of the gods has spread among the people. It helps them find meaning in all that destruction, and a glimpse of light at the end of the tunnel – at least for those who have overcome all of these tests.

##The world today

Long decades have passed since the attack of the shadow monsters, yet many uninhabited regions remain where life has not yet managed to return. The only guarantee of safety is fortified settlements and towns, often several days’ journey apart. Most of the basics have been restored – farming, mining and trade all work, but they are still a long way from the former prosperity.

The only field that is truly flourishing is the ancient art of alchemy. Once-overlooked scholars, good for mixing potions at best, suddenly found themselves at the forefront. It turned out that they alone are able to sense, and at least partly channel, the mysterious power of the shards, which neither wizards nor sorcerers knew what to do with. Two great guilds – the Alchemists of the Silver Path and the White Alchemists – have won themselves a strong position as a result.

The Alchemists of the Silver Path devote themselves mainly to studying powerful shards behind closed doors, to understanding their abilities better and to making their use safer.
The White Alchemists, by contrast, make minor magic items out of the smaller fragments. Chief among them is the potion of Blessing – a vial of this drink can, for one day, turn an ordinary farmer into a mighty strongman who can easily settle scores with his neighbour. The only problem is that drinking Blessing is highly addictive.

Travelling across the continent remains a thing of the past, and the states guard their borders warily. Even a lone wanderer may be a spy, a threat, or a thief who wants to carry off as yet undiscovered shards from their territory. Diplomatic channels are being restored only very slowly, and even adventurers mostly know only the territory of their home state.

###The Kingdom of Etria

This small kingdom now covers only a fraction of its original area. It was named by its new ruler, Etria I, who, after gaining a large magical shard, executed her predecessor and took the throne. The queen and her mercenaries may be the terror of the kingdom and its people, but they are also the only force protecting what is left of its territory from invasion.

A large part of the original territory was carved off by the Baran Protectorate, whose army was only stopped in the mountain passes that now mark the kingdom’s northern border. From the south, there is the threat of expansionist goblin tribes, who certainly do not recognise officially drawn territories, so clashes on the border are a regular occurrence. The eastern mountains belong to a fragile alliance of gnomes and dwarves, while the western sea is cruised by pirate ships that will gladly attack any vessel without a sufficiently armed crew. Etria is thus an isolated kingdom surrounded by enemies, which it keeps at arm’s length only by the strength of its own army.

The people of Etria have precious few reasons to live happily. The originally mostly elven population suffered enormous violence during the Tests of the Gods, and most of the inhabitants were driven out or perished. For that reason, it is mainly a human population that prevails today, dwelling in towns with elven architecture. Even after all these years, the settlements feel rather out of place. The subjects are forced to pay high taxes, which the queen uses to maintain her army. The mercenaries are regarded as protectors of the realm, yet they often abuse their privileges to terrorise ordinary people. So the atmosphere in the kingdom is not exactly cheerful.

The western part of the kingdom is more densely settled and is home to almost all the important towns, including the capital, the port of Taras. A mountain massif cuts across the middle of the kingdom, so the eastern part is harder to reach and has become a poor appendage, not helped by the presence of deep swamps or a dense forest full of perils. 
The most important commodity of the east is the crops grown by a large community of halflings. It is only thanks to them that Etria is not plagued by hunger.


###Moreal

The central town of the eastern part of the kingdom is fortified Moreal, lying on the border between inhospitable wastelands and fertile country. It was once a proud elven seat, but it barely made it through the age of chaos. Its original inhabitants vanished into the abyss of history, of the wars against the monsters of chaos and of the anarchy that followed them. The town gradually crumbled to dust, its architecture perished, its walls collapsed, and the statues and ornaments of a once magnificent culture disappeared under the deposits of time. 

And then humans came. The times grew calmer, and new realms, new communities and a new stability began to emerge. 

The town was given a new name, and the queen’s representatives took over its administration. By force they stamped on it a form that suited Etria far better. Humans settled where elves used to live and brought their culture and their customs into the remains of the town. They used the crumbling stones for new buildings. They decorated it to their own taste and adapted it to their way of life. And so most of Moreal’s population is now human. Although elves, dwarves and other races can be found here too. 

More craftspeople now live in the town – blacksmiths, weavers, tanners and carpenters, whose goods supply the western part of the kingdom. The guild of the White Alchemists also has a strong presence here.
Although the town seemingly produces an enormous amount of commodities, the high taxes mean it does not look exactly rich. The beautifully carved stone houses merely recall its faded glory. A wary atmosphere reigns in the streets, and the inhabitants are suspicious not only of strangers but of locals too. The small community of surviving elves keeps up its resentment of humans, who in turn suspect the halflings of keeping most of the food they produce for themselves. Most inhabitants are afraid of the guards, and the guards in return consider everyone a sinner and a cheat.

Two days ago, something strange happened in Moreal that could disturb the fragile calm of everyday life. Something that very clearly resembles the finding of a shard – a fragment of such power that it could very easily lead to further unrest and strife in the area, as the powerful strive to gain even greater strength and so tip the scales in their favour. 

<img src="soubory/obsah/dnd/moreal_mesto.jpg" style="margin:0 auto;display:block;max-width:90%;" alt="Map of the town of Moreal" />

**And this is where your party’s adventure begins.** Your previous travels have blown you all the way to the gates of Moreal, the only place in the area where you can easily restock all the supplies you need for the road ahead. Although you are only at the beginning of your journey and it certainly can’t be said that your fame reaches far, a messenger approaches you and charges you with finding a large magical fragment that is supposed to be somewhere in the town. 

This is definitely not the usual kind of task that a party of novice adventurers would be given under normal circumstances. It is all the more surprising, then, that the one asking you to carry it out is Brother Antonius – a man who stands aside from such treasure hunts and instead devotes his time to helping the weak and the suffering. 


##Important characters

###Etria I

A human fighter who made her name through successes in border skirmishes and through her cruel treatment of enemy prisoners. Lodged beneath her collarbone is a magical fragment the size of a dagger, which has completely paralysed her left arm but has in return lent her the ability to cast the most powerful spells of sorcerers. 

Her guards are a group made up mostly of humans, tieflings and dragonborn, although members of other races appear among them too. What is required is not race but absolute loyalty and a willingness to carry out orders without talking back. The guards hang around every larger town in the kingdom and oversee the “keeping of order”.


###Brother Antonius

A massive monk, always shrouded from head to toe in a light brown habit. He has become something of a legendary figure, who made his name above all in the time after the catastrophe. Back then, Brother Antonius wandered the land helping the weak, the wounded and the sick, who would have found no one else to stand up for them. 

Many years have passed since then, and Brother Antonius has withdrawn into the background. His reputation endures, while the tales of his appearance grow ever more contradictory, and nobody can really agree on what the man actually looks like. His servants still wander the land, however, and Antonius’s seal opens many doors to this day.

###Roziel

A half-elf who recruited you into the service of Brother Antonius and acts as the one who has given you your task. He may not be one of the famous or the powerful himself, yet he is a valuable contact and a ticket into the world of the powerful and the rich. Well, at least if you complete the task he has entrusted to you.

##Fragments

Magical shards are an integral part of the new world, but their origin and the way they work remain shrouded in mystery. Although they clearly grant magical abilities, they themselves defy ordinary detection. Spells that reveal magic items won’t find fragments, and divination magic is no match for them either. Being inconspicuous seems to be an integral part of their existence. The only ones who have managed to get at least a partial glimpse behind this secret are the alchemists’ guilds.
MD,
];

$preklady['dnd/o-turnaji'] = [
    'otiskCeskeho' => '1926bfb13a29d8884794b6484e327a6388b03952da3e62a4798bd09b5b8b119f',
    'obsahEn'      => <<<'MD'
#About the tournament

# **Systems and rules of the D&D / JaD tournament**

The big RPG tournament will be played in a combination of two systems: Dungeons & Dragons 5e (the 2014 edition\) and Jeskyně a draci (the Czech edition of D\&D; second edition). Why did we go for this option? Above all, to make the tournament accessible to as wide an audience as possible. The two systems are fully compatible – Jeskyně a draci (JaD) is a Czech variant based directly on D\&D 5e, which opens the system and the tournament to players whose English isn’t good enough. On top of that, it adds a few nice extras to the game, such as the unique alchemist class, which has a long tradition in Czech RPGs.

You don’t need a perfect knowledge of both systems and their rules. To enjoy playing in the tournament, a basic grasp of the rules and knowing your own character is enough. It may happen that a particular year or adventure calls for knowing some special rule, or that character creation is restricted in some way – but in that case we will always let you know in advance, so that you can prepare for the game properly and all start from the same position. **[RULES FOR 2026](https://gamecon.cz/dnd/pravidla)**

*Nobody is going to quiz you on whether you know a Stone Giant’s stats…*

# **How the tournament is organised**

For each year of the tournament there will be a standalone adventure, which you and your friends will play through from beginning to end. Your goal will be to enjoy the game as much as you can; our job, in turn, will be to judge fairly how successfully you managed to play the adventure.

The adventure will be split into three blocks, which you book when you sign up, and you will go through all the parts of the story one after another. Nobody gets knocked out during the tournament – you play the whole story right to the end. 

The evaluation and the announcement of the winners will then take place on Sunday during the GameCon closing ceremony.

Each block of the adventure should be achievable within the time limit of a four-hour block. Speed of play is not in itself a scoring factor, but finishing the story is, understandably, very important. 

*Long story short, if you don’t rescue the princess, you’ll find it very hard to win…*

# **The party and the characters**

You’ll set out on the adventure in parties of four to five. We limited the number of players for two reasons. With more characters, it would be hard to give everyone enough room to shine. With fewer, on the other hand, it would be harder for us to judge the cooperation within the party. You can put your party together in advance, or use our Discord and its “hledám spoluhráče” (looking for fellow players) thread to find companions.

Every player creates their character according to the rules on the website. Each year will be set in a slightly different environment, bring new challenges and require a different approach. The characters’ levels, skills and equipment will therefore depend on the particular year, and you can find out more about them here: **[RULES FOR 2026](https://gamecon.cz/dnd/pravidla)**

*Even at a low level you can put on great theatre…*

# **Programme and signing up**

We know that giving three long blocks to a single activity can be quite demanding within the GameCon programme. Signing up for the tournament will therefore open right in the first wave of activities, so that you can pick the blocks that suit you best and build the rest of your programme around them.

In the programme you will directly choose the blocks in which you want to play the individual rounds, for example Fri afternoon \+ Sat morning \+ Sat evening. The leader of your party takes one of these activities and can then invite the others into it with a code. Once all of you are signed up for the activity, signing up is done as far as you’re concerned – but don’t forget to keep an eye on the deadlines for paying for GameCon and the activities you’ve signed up for in time. The automatic sign-out system is merciless.

*No coin, no adventure…*

# **World, adventure and story**

The first year will take place in a trial world; for the following year we would like to choose, or create, a world made to measure for GameCon and for you\! Simply taking part in the tournament gives you a voice with which you can influence where we head in the years to come. To play this year’s tournament, the simple summary we have prepared for you in the information section about this year’s tournament will be enough. **[ADVENTURE FOR 2026](https://gamecon.cz/dnd/o-dobrodruzstvi)**

Every year there will be different adventures, different characters and a different setting waiting for you. Knowledge of previous years is not required and won’t give you any advantage. Over the three rounds you’ll go through the whole story from beginning to end and so enjoy the complete experience.

*We write the script, you turn it into a story.*

# **Scoring and DMs**

So what will be scored? Your progress through the adventure, of course – if your goal is to find and drive off a dragon that is plaguing the royal city and you decide to found a travelling theatre company instead, you probably won’t score many points in this category. In this example adventure, you could earn points for finding out information about the monster, identifying it more precisely and learning its weaknesses. Further points would be for tracking down its lair, and the final assessment would then judge your solution to the problem – killing the dragon / driving it off / coming to an agreement.

Another area we score will be roleplaying. Your characters and parties have some background, traits and motivations, and we will be looking at how well you managed to work them into the story. Did you meet while travelling on a ship, and is your speech laced with sailors’ curses? Excellent. Your paladin used to be a soldier, so he’ll go and have a chat with the local guards first and amuse them with stories from his time in service? Great. A fighter who wasn’t blessed with much tact and embarrasses himself at an audience with the mayor? We’ll be interested in all of that. Remember that neither roleplaying nor creating such scenes needs to be forced – the aim is simply to go through the story in your characters’ shoes.

The last area of scoring will be a look at your style of play. Do you manage to cooperate effectively? Do you take a long time gathering information, but then come up with a brilliant solution? Or are you, on the contrary, able to improvise, and when you get into trouble, can you pull yourselves out of it with an inventive use of some ability? Do you move the story forward yourselves, without needing any hints? In short, we will try to assess and reward your particular style of play.

Some deeds will be easy to score, while others may be a complicated matter. Each round will be evaluated by the DM according to statements set in advance, which we will share with you before the tournament; in addition, the DMs will be able to consult the results with each other and with the organisers of the line. Even so, we can’t avoid a certain amount of individuality; after all, we’re playing RPGs and not, say, darts. The points will be checked as they are added up, and where points are disputed we will discuss the situations together. It is of course in all our interests to deliver as fair a tournament as possible. Part of that guarantee is the fact that a different Dungeon Master will run each of your rounds. You’ll find the list of Game Masters for this year of the tournament here: [DUNGEON MASTERS FOR 2026](https://gamecon.cz/dnd/dm)

It can easily happen that you click perfectly with one Game Master, but the exact opposite may happen too, and you simply don’t get on. Changing DMs ensures that when one block doesn’t run smoothly, the next will be a bit better. After the adventure we will of course collect feedback, and we’ll be grateful for constructive criticism, ideas or suggestions for improvement. The more of them we get, the more things we can improve for next year, making the tournament a bit better for you and for us.

*A DM learns from mistakes…*

# **What to bring?**

To play you will need a **character sheet** (**karta postavy**), whether on paper or in electronic form, a **set of dice** and a **rulebook** – the D\&D 5e 2014 Player’s Handbook and/or Jeskyně a draci – during the game it can easily happen that you can’t remember the exact wording of a spell or an ability, and the rules, spell cards or an app come in handy then. The Dungeon Master will of course always help you look things up, but having your own rulebook will save you time and speed up the game.

*Be prepared and you won’t be surprised…*

# **Winners and prizes**

Regardless of the number of participants, the first three places will be announced. You’ll learn who won during the Sunday closing ceremony of GameCon. Prizes, as well as an entry in the Hall of Fame, await the gold, silver and bronze parties, and the winners will also receive a challenge trophy. When it is handed on the following year, a commemorative plaque with the party’s name will be attached to it.

*Glory to the victors…*
MD,
];

$preklady['dnd/pravidla'] = [
    'otiskCeskeho' => 'dbc3f4a7dc84478fb45bbdbe58d0fbe3d03b34f41ed11c9b5b3ab93c4bc40804',
    'obsahEn'      => <<<'MD'
# Rules

# Character creation

Character creation is limited to the PHB 2014 and the rulebook of JaD (Jeskyně a draci, the Czech edition of D&D).

*We know there will be interest in other D&D expansions, but for the first year of the tournament we want to be open to newcomers too and don’t want to overwhelm them with options. We will widen the selection in the years to come.*

## Races

You can use any races from the PHB and JaD

## Background (Zázemí)

You can use any Background from the PHB or JaD.

## Level

Characters are 4th Level.

The characters are already seasoned adventurers; they may not have won fame and fortune yet, but they are a force to be reckoned with.

## Ability scores

Use the standard array of 15, 14, 13, 12, 10 and 8, adjusted by the usual Racial modifiers.

At 4th Level you get 1 regular Ability Score Improvement (unless you take a Feat instead).

## Hit Points (Body výdrže)

For higher Levels, use the **average** values.

## Classes

You can have any Class and Subclass (Obor) from the PHB and JaD. 

Multiclassing (“multiclass”) is allowed, but the usual prerequisites apply.

**Wizards** have 15 Known spells.

**Paladins, Clerics and Temple Knights (Chrámoví rytíři)** must define their relationship to the gods and their tests (see [About the adventure](https://gamecon.cz/dnd/o-dobrodruzstvi)). Are your gods cruel and petty? Are they disappointed in their children? Do they punish sins?

**Rogue – Šedá eminence (JaD)** may have one Network (Síť) with a Rating (Hodnocení) of 1, centred on Moreal. By default, it therefore has 2 Characteristics (Charakteristiky).

**Alchemist (JaD)** may additionally choose one magic item from the list that the group doesn’t have yet.

## Feats (Odbornosti)

You can gain a Feat in the usual way at 4th Level instead of an Ability Score Improvement.

You can use Feats from JaD or the PHB, with the following exceptions:

* Lucky (“Šťastlivec”; PHB)  
* Vílí spřízněnost (JaD)

## Languages

Languages will be ignored for the game; the characters can make themselves understood and manage to read whatever is needed. To understand obscure and extinct languages, we may ask for a skill check. 

## Equipment

Every character starts with the starting equipment of their class.  
The **group** additionally has 500 gp (ZL), for which you can buy any non-magical equipment and material components for spellcasting according to the price list in the PHB. You can share out the rest of the money among the characters.

The **group** may also choose one magic item from this list:

* Rope of Climbing / Šplhací lano  
* Immovable Rod / Nehybné žezlo  
* Broom of Flying / Létající koště  
* Dust of Disappearance / Prach zmizení  
* Medallion of Thoughts / Medailon myšlenek  
* Keoghtom’s Ointment / Keoghtomovo mazání  
* Eversmoking Bottle / Dýmající láhev  
* Eyes of Charming / Okouzlující oči  
* Slippers of Spider Climbing / Trepky pavoučího šplhu

## Encumbrance

**We won’t be handling encumbrance by the rules, but please use common sense! Your character has (usually) only two hands. They can carry as much as the character could realistically carry.**

## Spells and magic

You can take any spells from JaD or the PHB. Except:  
**Augury (Předvídání)**

# Rules

Remember: unless an optional rule is explicitly allowed or mentioned, we are playing without it this year.



## Rolling dice

We will roll in the open. Not only because this is a tournament, but also because it’s a good habit in general. :) Difficulties that the characters could estimate will be announced openly, but where the difficulty isn’t obvious, we won’t announce the DC (SO).

At least in action-packed and tense situations, we will try to use the principle of failing forward, or of success at a cost. (We don’t promise that you will necessarily like the direction forward or the cost.)

## Inspiration

You can spend Inspiration in two ways:

To gain Advantage, after the die is rolled but before success is determined.

To take a Dramatic (re)action (Vypjatá (re)akce), in which you can take exactly one “action”, but without any further abilities or follow-ups (i.e. one Attack, but not Extra Attack or an attack with your off-hand weapon). Casting a spell in a Dramatic (re)action is subject to the same restrictions as casting a spell as a Bonus Action.

## Social interaction

In conflicts and confrontations with NPCs we will intersperse roleplaying with dice rolls; a successful roll in a social interaction needn’t mean that the NPC does exactly what you want, but that they will at the very least give way to you on something, or ask for a favour in return.

## Movement, time and distance

To speed up the game, we will mostly lean towards a dramatic approach. Sketches and maps will mostly be indicative, to give you a better picture (even if they happen to be drawn on a wipe-clean battle grid). 

*That doesn’t mean we won’t use rules that rely on specific situations (e.g. Opportunity Attacks when moving away from an opponent, or at least approximate ranges), but rules combos that rely on playing on a square grid may not show their full strength.*

## Resting

For a Rest it isn’t enough to have the necessary time (1 or 8 hours respectively); you also need suitable conditions. A Short Rest requires above all relative safety and basic comfort – at the very least a place where the characters can sit down in the dry and put their things down. A Long Rest requires peace and real comfort – at the very least a well-built campsite and enough supplies, an inn…

## Initiative

Besides regular Initiative (determined by a Dexterity check), some DMs may use a simplified narrative initiative (i.e. an order that follows from the opening description of the situation, the events and the actions).

## Situational modifiers

DMs can and will grant, above all, Advantage and Disadvantage for **situations in the fiction** as well. In this way we will try to keep actions believable (which isn’t necessarily the same as realistic), but also true to the genre (coolness and fun definitely trump realism – and sometimes even believability).

Don’t be afraid to speak up if it seems to you that some Advantage or Disadvantage should, given the situation, also count for (or against) your opponents – the DM will again judge it with believability and genre in mind.

## Damage (Zásah)

You will roll Damage for your own character.

For simplicity and a bit more fairness, as long as the character can withstand the hit, DMs will use average DMG. If the character would drop to 0 HP, we’ll roll the DMG on dice – you might get lucky.

### Critical hits

We use the critical hit rules as written in D&D.  
*(Roll all the damage dice twice and add them together.)*

## Dying

**In the first and second rounds** characters won’t be at risk of death, but of levels of Exhaustion. Dropping to 0 HP is followed by saving throws against being **taken out** – an equivalent of death saving throws with the changes below. 

* The saves are rolled until the **first failure** or the **third success**.  
* A failure **takes the character out (see below)**  
* A roll of 20 brings the character round with 1 HP  
* If the character doesn’t roll a 20 and isn’t given help sooner, the character comes round by themselves an hour after dropping to 0 HP.

**A character who is taken out suffers one level of Exhaustion**, is unconscious and can be healed by spells, medicine or potions outside of combat (they need five minutes to recover).

Healing a level of Exhaustion requires a Long Rest started at full HP, out of danger and in comfort (an Inn, a safe camp, not on the road).

**In the third round (the final)** characters can die according to the normal rules.
MD,
];

$preklady['drd/archiv'] = [
    'otiskCeskeho' => '75b7b14f6b61b52fbb1baa8b68702da66acc94d4930d560817709f7a8e7d0d22',
    'obsahEn'      => <<<'MD'
#Older adventures

![](soubory/obsah/drd/web/2022/archiv.jpg)
<div style="color: #666; margin-top: -20px; margin-right: -42px; font-size: 8pt; float: left;">Image from Pinterest.com <a href="https://pin.it/57nlHF3">(link)</a></div>




On this page you will find some of the earlier competition adventures that were played at GameCon. 

You can download the adventures for your own use and for playing with friends. Without the consent of the author or of GameCon, however, you may not use them commercially in any way, distribute them in bulk or make them available to the wider public.

##Chyťte Bandu! – GameCon 2025##

**Authors:** Guff and team

- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC25_Chytte_Bandu.zip">the adventure Chyťte Bandu! (.zip, 183 MB)</a>


##Síla prokletí – GameCon 2024##

**Authors:** Harry and team

- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC24_Sila_prokleti.zip">the adventure Síla prokletí (.zip, 115 MB)</a>


##Turnaj hrdinů – GameCon 2023##

**Authors:** Guff and team

- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC23_Turnaj_hrdinu.zip">the adventure Turnaj hrdinů (.zip, 30.5 MB)</a>


##Osud rodu Zajíců – GameCon 2022##

**Authors:** Guff and team

- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC22_Osud_rodu_Zajicu.zip">the adventure Osud rodu Zajíců (.zip, 22.4 MB)</a>



##Největší fuška kariéry – GameCon 2021##

**Authors:** Mrak and team

- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC21_Nejvetsi_fuska_kariery.zip">the adventure Největší fuška kariéry (.zip, 14.1 MB)</a>


##Věrozvěstové – GameCon 2019##

**Authors:** Harry and team

- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC19_Verozvestove.zip">the adventure Věrozvěstové (.zip, 25.1 MB)</a>



##Šepot z temnoty – GameCon 2018##

**Authors:** Barča and team

- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC18_Sepot_z_temnoty.zip">the adventure Šepot z temnoty (.zip, 19.7 MB)</a>


##Návrat domů – GameCon 2017##

**Authors:** Jerry and team

- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC17_Navrat_Domu.zip">the adventure Návrat domů (.zip, 62.5 MB)</a>


##Čára Zatmění – GameCon 2016##

__Authors:__ Lukáš Dvořáček

- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC16_Cara_Zatmeni.pdf">the adventure Čára Zatmění (.pdf, 6.7 MB)</a>
- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC16_Cara_Zatmeni.zip">attachments to the adventure (.zip, 144 MB)</a>

##Božako - město hříchu – GameCon 2015##

__Authors:__ Guff and team

- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC15_Bozako_mesto_hrichu.pdf">the adventure Božako - město hříchu (.pdf, 17.2 MB)</a>

__Printed materials:__

- <a href="/soubory/obsah/drd/noviny/sluncesvit-15-01.pdf">Sluncesvit 1, 15 May</a> – pdf, 1.3 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-15-02.pdf">Sluncesvit 2, 29 May</a> – pdf, 0.4 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-15-03.pdf">Sluncesvit 3, 10 June</a> – pdf, 0.4 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-15-04.pdf">Sluncesvit 4, 26 June</a> – pdf, 0.3 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-15-05.pdf">Sluncesvit 5, 1 July</a> – pdf, 0.7 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-15-06.pdf">Sluncesvit 6, 8 July</a> – pdf, 0.6 MB



##Umění kovářů – GameCon 2014##

__Authors:__ Jarik, Jerry, Fist, Wulf, Brony, Lukáš

- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC14_umeni_kovaru.pdf">the adventure Umění Kovářů (.pdf, 1.2 MB)</a>

__Printed materials:__

- <a href="/soubory/obsah/drd/noviny/sluncesvit-14-01.pdf">Sluncesvit 1, 26 June</a> – pdf, 0.6 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-14-02.pdf">Sluncesvit 2, 3 July</a> – pdf, 0.94 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-14-03.pdf">Sluncesvit 3, 14 July</a> – pdf, 0.63 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-14-04.pdf">Sluncesvit 4, 16 July</a> – pdf, 0.34 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-14-05.pdf">Sluncesvit 5, 16 July</a> – pdf, 0.63 MB

##Údolí – GameCon 2013##

__Author:__ Guff

- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC13_udoli.zip">the adventure Údolí (.zip, 14 MB)</a>



__Printed materials:__

- <a href="/soubory/obsah/drd/noviny/sluncesvit-13-01.pdf">Sluncesvit 1, 26 May</a> – pdf, 1.0 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-13-02.pdf">Sluncesvit 2, 3 June</a> – pdf, 1.1 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-13-03.pdf">Sluncesvit 3, 9 June</a> – pdf, 1.0 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-13-04.pdf">Sluncesvit 4, 16 June</a> – pdf, 1.1 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-13-05.pdf">Sluncesvit 5, 23 June</a> – pdf, 1.0 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-13-06.pdf">Sluncesvit 6, 30 June</a> – pdf, 2.2 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-13-07.pdf">Sluncesvit 7, 2 July</a> – pdf, 2.2 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-13-08.pdf">Sluncesvit 8, 4 July</a> – pdf, 2.2 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-13-09.pdf">Sluncesvit 9, 6 July</a> – pdf, 2.2 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-13-10.pdf">Sluncesvit 10, 6 July</a> – pdf, 2.2 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-13-special.pdf">Sluncesvit: Special edition, 6 September</a> – pdf, 2.2 MB

##Dotkni se draka – GameCon 2012##

__Author:__ Dodo

- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC12_dotknete-se-draka.zip">the adventure Dotkněte se draka (.zip, 4.5 MB)</a>

__Printed materials:__

- <a href="/soubory/obsah/drd/noviny/sluncesvit-12-01.pdf">Sluncesvit, 23 May</a> – pdf, 3.0 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-12-02.pdf">Sluncesvit, 22 June</a> – pdf, 3.0 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-12-03.pdf">Sluncesvit, 29 June</a> – pdf, 3.0 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-12-04.pdf">Sluncesvit, 4 July</a> – pdf, 1.5 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-12-05.pdf">Sluncesvit, 9 July</a> – pdf, 1.6 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-12-06.pdf">Sluncesvit, 13 July</a> – pdf, 1.6 MB

##Hurikán – Gamecon 2011##
__Author:__ Tari and team

- _Coming soon…_

__Printed materials:__

- <a href="/soubory/obsah/drd/noviny/sluncesvit-11-01.pdf">Sluncesvit, 1 May</a> – pdf, 1.6 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-11-02.pdf">Sluncesvit, 22 May</a> – pdf, 1.5 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-11-03.pdf">Sluncesvit, 25 May</a> – pdf, 1.7 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-11-04.pdf">Sluncesvit, 12 June</a> – pdf, 1.7 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-11-05.pdf">Sluncesvit, 21 June</a> – pdf, 1.7 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-11-06.pdf">Sluncesvit, 26 June</a> – pdf, 1.8 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-11-07.pdf">Sluncesvit, 30 June</a> – pdf, 1.6 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-11-08.pdf">Sluncesvit, 14 July</a> – pdf, 1.7 MB
- <a href="/soubory/obsah/drd/noviny/mapa-vinneho-kraje.pdf">Map of Vinný kraj, 12 July</a> – pdf, 2.4 MB _(good quality)_
- <a href="/soubory/obsah/drd/noviny/mapa-vinneho-kraje-low.pdf">Map of Vinný kraj, 12 July</a> – pdf, 0.9 MB _(average quality)_

##Pravdonošové – GameCon 2010##

__Author:__ Tramis

- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC10_pravdonosove.pdf">the adventure Pravdonošové (.pdf, 29.3 MB)</a>
- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC10_povolavaci-rozkaz.jpg">call-up order (.jpg, 0.3 MB)</a>

__Printed materials:__


- <a href="/soubory/obsah/drd/noviny/sluncesvit-01.pdf">Sluncesvit, 7 May</a> – pdf, 1.7 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-02.pdf">Sluncesvit, 18 May</a> – pdf, 1.7 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-03.pdf">Sluncesvit, 24 May</a> – pdf, 1.5 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-04.pdf">Sluncesvit, 31 May</a> – pdf, 1.6 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-05.pdf">Sluncesvit, 7 June</a> – pdf, 1.6 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-06.pdf">Sluncesvit, 14 June</a> – pdf, 1.6 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-07.pdf">Sluncesvit, 21 June</a> – pdf, 1.6 MB
- <a href="/soubory/obsah/drd/noviny/sluncesvit-08.pdf">Sluncesvit, 30 June</a> – pdf, 1.7 MB
- <a href="/soubory/obsah/drd/noviny/mapa-cisarstvi.pdf">Map of the empire, 5 July</a> – pdf, 1.7 MB

##Nájezdníci – GameCon 2009##

__Authors:__ Elden, Gandalf, John Jarik, Skála, Tari, Tramis, Wulf

- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC09_najezdnici.pdf">the adventure Nájezdníci (.pdf, 1.6 MB)</a>

<!--  CHYBI SOUBORY NA FTP !!!
- <a href="/drd/dobrodruzstvi-2009">the adventure Nájezdníci (prohlédnout html)</a>
-->

##Invaze – GameCon 2008##

__Authors:__ Gandalf, Skála, Tramis

- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC08_invaze.pdf">the adventure Invaze (.pdf, 5.5 MB)</a>

##O život – GameCon 2005##

__Author:__ Erric

- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC05_o_zivot.pdf">the adventure O život (.pdf, 4.5 MB)</a>

##Alexandrova pomsta – GameCon 2003##

__Author:__ Lečo

- <a href="/soubory/obsah/drd/starsi-dobrodruzstvi/GC03_alexandrova_pomsta.pdf">the adventure Alexandrova pomsta (.pdf, 1.3 MB)</a>


  

<!--TOTO JE KÓD ZPĚT DO SEKCE-->

<table><tr>
<td style="vertical-align: top;">
<img src="soubory/obsah/obrazky/arrow-back.png" style= "width: 24px;">
</td>
<td>
<div style="margin-top: 2px;"><a href="drd">back to the DrD Championship section</a></div></td>
</tr></table>
MD,
];

$preklady['drd/dobrodruzstvi'] = [
    'otiskCeskeho' => 'c4f19a4ca940ae7c1d8d4371d5eef1de442b1fbb719c132a0f9db34b63ec6f3a',
    'obsahEn'      => <<<'MD'
#Adventure information

![](soubory/obsah/drd/web/2025/dobrodruzstvi.jpg)
<div style="color: #666; margin-top: -20px; margin-right: -0px; font-size: 8pt; float: left;">Image from Pinterest.com <a href="https://cz.pinterest.com/pin/871798440374117098/">(link)</a></div>

<!------------- DEFINICE STYLU MOŽNO PROMAZAT ----------------->

<style>
.description {min-height: 108px; max-width: 260px;}
.link:hover {cursor: pointer}
.name {font-size: 14pt; margin-bottom: 18px; font-weight: bold;}
.about {margin-top: 12px;}
.clear {clear: both;}
.radek {margin-top: 6px; margin-bottom: 6px;}
.odsaz {margin-left: 40px}
.sirka {max-width:320px; margin-left: auto; margin-right: auto;}

@font-face {
	font-family: "Flaticon";
	src: url("soubory/obsah/fonty/pjove/flaticon.eot");
	src: url("soubory/obsah/fonty/pjove/flaticon.eot#iefix") format("embedded-opentype"),
	url("soubory/obsah/fonty/pjove/flaticon.woff") format("woff"),
	url("soubory/obsah/fonty/pjove/flaticon.ttf") format("truetype"),
	url("soubory/obsah/fonty/pjove/flaticon.svg") format("svg");
	font-weight: normal;
	font-style: normal;
}
[class^="flaticon-"]:before, [class*=" flaticon-"]:before,
[class^="flaticon-"]:after, [class*=" flaticon-"]:after {   
	font-family: Flaticon;
        font-size: 20px;
        color: #800;
font-style: normal;
margin-left: 6px;
}.flaticon-favourites7:before {
	content: "\e000";
}

</style>
<!------------- DEFINICE STYLU ----------------->

<!--TOTO JE KÓD ZPĚT DO SEKCE-->

<table><tr>
<td style="vertical-align: top;">
<img src="soubory/obsah/obrazky/arrow-back.png" style= "width: 24px;">
</td>
<td>
<div style="margin-top: 2px;"><a href="drd">back to the DrD Championship section</a></div></td>
</tr></table>

<!--  KONEC KÓDU ZPĚT DO SEKCE-->


**You can download the following documents**:

- [Information on the DrD Championship 2025 adventure](http://gamecon.cz/soubory/obsah/drd/web/2025/informace_k_dobrodruzstvi.pdf) – all the text below in a single pdf
- [Character sheets](http://gamecon.cz/soubory/obsah/drd/web/2025/osobni-deniky-2025.pdf) – all seven sheets in a single pdf
- [Měsícsvit 1](soubory/obsah/drd/noviny/mesicsvit-25-01.pdf) – Drystan’s childhood (13 May 2025)
- [Měsícsvit 2](soubory/obsah/drd/noviny/mesicsvit-25-02.pdf) – The fate of Thal’s brother Gnall (26 May 2025)
- [Měsícsvit 3](soubory/obsah/drd/noviny/mesicsvit-25-03.pdf) – The fate of Kwaelor’s brother Dewarek (26 May 2025)
- [Měsícsvit 4](soubory/obsah/drd/noviny/mesicsvit-25-04.pdf) – Valandorin’s nightmare (15 June 2025)
- [Měsícsvit 5](soubory/obsah/drd/noviny/mesicsvit-25-05.pdf) – The tragedy of Elarion’s family (16 June 2025)
- [Měsícsvit 6](soubory/obsah/drd/noviny/mesicsvit-25-06.pdf) – Morvain’s loss (22 June 2025)
- [Měsícsvit 7](soubory/obsah/drd/noviny/mesicsvit-25-07.pdf) – Lyndor’s brother (25 June 2025)
- [Sluncesvit 1](soubory/obsah/drd/noviny/sluncesvit-25-01.pdf) – Sluncesvit – the newspaper of the city of Stone (13 May 2025)


<!--
- [Mořešum 2](soubory/obsah/drd/noviny/moresum-24-02.pdf) - Na pivku s Brekishem (28.5.2024)
- [Mořešum 3](soubory/obsah/drd/noviny/moresum-24-03.pdf) - Kam se poděl Rudý Baltazar? (4. 6. 2024)
- [Mořešum 4](soubory/obsah/drd/noviny/moresum-24-04.pdf) - Nevyžádaná lekce historie Markhamu (11. 6. 2024)
- [Mořešum 5](soubory/obsah/drd/noviny/moresum-24-05.pdf) - Dopis starosty Fredericka z Markhamu (18. 6. 2024)
- [Mořešum 6](soubory/obsah/drd/noviny/moresum-24-06.pdf) - Odpověď Frederickovi, starostovi z Markhamu (25. 6. 2024)
- [Mořešumy v jednom](http://gamecon.cz/soubory/obsah/drd/noviny/moresum-24-all.pdf) - všech šest Mořešumů v jednom pdf

-->

**A note on the texts:** We know from experience that a small mistake creeps into the texts from time to time, or that we forget something important. That is why we keep updating the information. **The FINAL version of the documents will be on this site by 30 June 2025 at the latest**. Nothing will change after that date.

**UPDATE 1 July – ALL THE TEXTS ARE NOW FINAL**



#Introduction
On this page you will find information on the adventure. The so-called **Měsícsvit** issues will be added as we go – short texts that will draw you even further into the story. Do pay attention to them; they will be useful to you in the game. 

Don’t miss the page [Organisation of the tournament](http://gamecon.cz/drd/organizace) either, where you will find the specific rules for creating a character and other particulars of the tournament. **If you have any questions**, e-mail the organiser of the Championship and author of the adventure, [Guff](mailto:guff@gamecon.cz).

**Please note: you can take part in the tournament even without knowing the information below**. BUT your progress through the adventure will be slowed down considerably by asking questions and filling in information about the setting. You will certainly find it harder to follow the story, and your chances of winning will be smaller.
If you do take to the specifics of the setting, though, you will help build the atmosphere of the game and “live” the story and the characters more, and we believe the adventure will be more interesting for you and the GM as a result.

#The setting
##Mlžné ostrovy (the Misty Isles)
Just like last year, the whole adventure takes place in a fantasy world – the archipelago of the Misty Isles.

The Misty Isles are a loose community of 16 islands that are immensely varied in their nature, inhabitants, rules and forms of government. All they have in common is that in some matters they recognise the sovereignty of the governor and his council, who sit on the **Central Island** in the city of **Stone**.

It is a purely pragmatic decision – cooperation in matters of trade, and sometimes in law enforcement, for instance, is to the advantage of the individual island regions. The degree of cooperation differs markedly between the parts of the archipelago; as a general rule, the closer a region is to the Central Island, the closer the cooperation.

![](soubory/obsah/drd/web/2025/mlzne_ostrovy.jpg)

##The Central Island
The largest island of the archipelago lies right in the middle. In the south-east a rocky mountain range runs across the island, forming perhaps the only uninhabited part of it. To the west of the mountains lie fertile lowlands dotted with gentle hills and rocky outcrops, where the vast majority of the Central Island’s inhabitants live.

In the south-east and north-east there are two ports – **Greydocks** and **Galsor** – which provide the sea link with the east of the archipelago. Thanks to the shield of the mountains they have fairly strong self-government and don’t let “that lot in Stone” tell them much about how to run things. In the north of the island is another port – **Corlagon** – which serves the north of the archipelago. It is the gateway for all kinds of seafaring adventurers who set out from here on long voyages to the fabled(?) continents north of the archipelago. For every now and then the sea casts up strange things here, of strange shapes and unknown purposes.

The largest and most important city and port, however, is the capital, **Stone**, which is described in the next chapter.

##The city of Stone
Stone is the largest city in the whole archipelago. It serves as the centre of power, learning, trade and culture. The city boasts a generous harbour, government buildings, a university, barracks and a temple of the Church of the Creator. Like every big settlement, Stone has a district of the rich and a district of the poor.

The city is run by a council headed by **Mayor Peredur** (the representative of the shipbuilders’ guild). The other members are **Spark** (judge), **Garrick** (commander of the guard), **Zefyrus** (rector of the university), **Nubia** (member of the Congregation of the Church of the Creator) and **Aharon** (representative of the merchants’ guild).

<!--  Markham je rušné město, které obklopují hradby. Bohatá severní část města nabízí veškerý komfort a bezpečí, zbytek města ovšem tak výstavní není. Nejchudší je západní část města, kde je ghetto, v němž žijí **kudůci**.

Tato rasa je v Markhamu považována za méněcennou a dlouhodobě je utlačována. Místní starostové kvůli tomu už léta vedou spory s radou ve městě Stone. V posledních letech nedošlo k žádnému velkému a krvavému konfliktu, ale drobné potyčky mezi kudůky a ostatními obyvateli města jsou na denním pořádku.
Město vede starosta, ale některé pravomoci jsou delegovány na Centrální ostrov. Například místní soudci nemohou řešit hrdelní zločiny, takže ti, kterým hrozí poprava jsou převážení do Stonu. -->

##The religion of the Church of the Creator
There is no dominant religion on the Misty Isles. What people believe often differs by race or class. In the villages on the coast many people worship sea deities, on the edges of the deep forests people revere nature and the druids as its guardians, and in the mountains they worship the god of the heavens or rock demons.

In the larger towns, and not only on the Central Island, the monotheistic Church of the Creator has the strongest presence. Its influence grew dramatically after the chaos cult Akuri was exposed. The Church turned its rhetoric more against this pernicious cult, which paid off, and the number of its followers and donors is growing nicely. The main temple of the Church is in the capital, Stone. The symbol of the Church is the circle in all its possible forms.

##The chaos cult Akuri
This is a relatively powerful cult that is active throughout the archipelago. It has always acted covertly and inconspicuously, but sooner or later its work was bound to show somewhere. That happened about a year before this year’s adventure, when the chaos cult took complete control of the port town of Veilport on the island of Markham (see last year’s adventure). Your party managed to break the cult’s power in the town and free its citizens from the clutches of chaos.

Now the Akuri cult has gone deep underground again. Its members are hunted down and mostly end up in the darkest dungeons. The cult’s fiercest opponent is the Church of the Creator, which sees it as an existential threat to the whole human (elven, dwarven, …) race.

##Magic
Magic is known and used in the archipelago, and using it is not penalised in any way unless it is used for nefarious purposes. If magic is used for theft, assault and the like, it is treated as an aggravating circumstance, and judges tend to be quite strict in such cases.

#The party
**Note:** The characters remain the same as in last year’s adventure (just one level higher). You do not need to know last year’s adventure at all. All the necessary information on the party and the setting is given here on the site or in the attachments.

The party is in the service of **Judge Spark**, who is also a councillor of the capital city of Stone. It carries out tasks for him on the west coast of the Central Island and, from time to time, beyond it. The party achieved its greatest success about a year ago, when it managed to expose the powerful chaos cult Akuri on the island of Markham and, by its brave deeds, crushed it to dust.

This year the party has been tasked with helping to track down and capture the so-called **Banda (the Gang)**, a band of robbers that has been terrorising the lands north of the city of Stone for decades. The Gang has always gone about it cleverly – it never did so much damage that the authorities were forced to step in. But it seems that patience has finally run out and the Gang will face justice at last.

In the past the Gang has affected the life of every member of your party. You will learn more about these turbulent events from the **Měsícsvit** issues, which will appear on this site at irregular intervals until the end of June.



<!--TOTO JE KÓD ZPĚT DO SEKCE-->

<table><tr>
<td style="vertical-align: top;">
<img src="soubory/obsah/obrazky/arrow-back.png" style= "width: 24px;">
</td>
<td>
<div style="margin-top: 2px;"><a href="drd">back to the DrD Championship section</a></div></td>
</tr></table>

<!--KONEC KÓDU ZPĚT DO SEKCE-->

<!------------- NEMAZAT ------------->
<script>
function ukaz(id)
{
  $(id).animate({height: 'toggle'});
}
</script>
MD,
];

$preklady['drd/organizace'] = [
    'otiskCeskeho' => '4c87db5b6c4aadeee7358132aa135a71b5eae5e921f8451caa50cfdd107a746b',
    'obsahEn'      => <<<'MD'
#Organisation of the DrD Championship

![](soubory/obsah/drd/web/2025/organizace.jpg)
<div style="color: #666; margin-top: -20px; margin-right: 0px; font-size: 8pt; float: left;">Image from Artstation.com<a href="https://www.artstation.com/artwork/lVXl8k"> (link)</a></div>

<!------------- DEFINICE STYLU MOŽNO PROMAZAT ----------------->

<style>
.description {min-height: 108px; max-width: 260px;}
.link:hover {cursor: pointer}
.name {font-size: 14pt; margin-bottom: 18px; font-weight: bold;}
.about {margin-top: 12px;}
.clear {clear: both;}
.radek {margin-top: 6px; margin-bottom: 6px;}
.odsaz {margin-left: 40px}

@font-face {
	font-family: "Flaticon";
	src: url("soubory/obsah/fonty/pjove/flaticon.eot");
	src: url("soubory/obsah/fonty/pjove/flaticon.eot#iefix") format("embedded-opentype"),
	url("soubory/obsah/fonty/pjove/flaticon.woff") format("woff"),
	url("soubory/obsah/fonty/pjove/flaticon.ttf") format("truetype"),
	url("soubory/obsah/fonty/pjove/flaticon.svg") format("svg");
	font-weight: normal;
	font-style: normal;
}
[class^="flaticon-"]:before, [class*=" flaticon-"]:before,
[class^="flaticon-"]:after, [class*=" flaticon-"]:after {   
	font-family: Flaticon;
        font-size: 20px;
        color: #800;
font-style: normal;
margin-left: 6px;
}.flaticon-favourites7:before {
	content: "\e000";
}

</style>

<!------------- DEFINICE STYLU ----------------->

<!--TOTO JE KÓD ZPĚT DO SEKCE-->


<table><tr>
<td style="vertical-align: top;">
<img src="soubory/obsah/obrazky/arrow-back.png" style= "width: 24px;">
</td>
<td>
<div style="margin-top: 2px;"><a href="drd">back to the DrD Championship section</a></div></td>
</tr></table>

<!--KONEC KÓDU ZPĚT DO SEKCE-->


**You can download the whole of the following text** on the organisation of the Championship, along with other useful files:

- [Organisation of the Dračí doupě Championship](http://gamecon.cz/soubory/obsah/drd/web/2025/organizace_turnaje_mdrd.pdf) – all the text below in a single pdf

**A note on the texts:** We know from experience that a small mistake creeps into the texts from time to time, or that we forget something important. That is why we keep updating the information. **The FINAL version of the documents will be on this site by 30 June 2025 at the latest**. Nothing will change after that date.

**UPDATE 1 July – ALL THE TEXTS ARE NOW FINAL**

#Dračí doupě
Is there anyone far and wide who hasn’t heard of this legend? It is possible, so let us introduce it to you. Dračí doupě is the oldest original Czech fantasy role-playing game. Role-playing games (known by the abbreviation RPG) are “tabletop” games in which you step into the shoes of a fictional character and create a unique story together with your fellow players. You describe what the characters do and speak with their voices, but the whole setting stays in your imagination, much like when you read a book. And this Championship is no different. Fantasy here means that you find yourself in a fictional world based on medieval realities, with elements of magic and the supernatural. Whether that world resembles the one from The Lord of the Rings, The Witcher or perhaps Discworld (or whether it is a world all of its own) is up to the creators of the Championship, and you will find it in the details of the [current year](drd/dobrodruzstvi).

#About the Championship
It is a tournament in a game that builds on the traditions of Dračí doupě (version 1.6). Take your party through a carefully prepared adventure, pit your wits and gaming skill against the other competitors and enter the [Hall of fame](drd/sin-slavy) among the legends.

The competition adventure is one continuous story divided into three consecutive parts (quarter-final, semi-final, final). It is played as a knockout. **At least 20 parties advance from the quarter-finals to the semi-finals, and at least 8 parties advance to the final**. The winners are announced and the travelling trophy is handed over at the closing ceremony of GameCon on Sunday. There you can also hear the whole competition story and funny anecdotes from the tournament.  

Why take part? It is not just a competition for tempting prizes and recognition. Because the competition adventure is carefully prepared all year round and run on site by a team of experienced, seasoned Game Masters (GMs), the game is sure to be an unrepeatable experience for RPG fans too. Especially this year, as it is the last year of the tournament! Complete beginners and experienced players alike can take part. Both groups will get their money’s worth. The important thing is to have a good time playing the competition adventure.   

So don’t hesitate: set out into a magical world full of spells, fantastic creatures and treacherous intrigue, discover its secrets and savour its unrepeatable atmosphere.

**If you have any questions**, [e-mail](mailto:guff@gamecon.cz) the organiser of the Championship, [Guff](http://gamecon.cz/guff). 

#What’s new in 2025
Just like in last year’s adventure, we will be moving around the archipelago of **Mlžné ostrovy (the Misty Isles)**, in a classic fantasy spirit with a touch of modern elements. You will find more about the setting of this year’s world/story in the section [Adventure information](http://gamecon.cz/drd/dobrodruzstvi). The basic parameters:

- with 20 parties taking part, we guarantee that **every party will play both the quarter-final and the semi-final**
- in the final there will be 1 GM per party; **the minimum number of finalists is 8**
- a party consists of 5–7 **pre-generated characters**
- the pre-generated characters have everything set – from name, race, class and attributes to special abilities, skills, spells and equipment, plus **one event from their past that shaped them**; but it is the players who have to breathe a soul into them…
- the pre-generated characters have their basic motivations in the story and their character traits set
- this year the semi-final is shorter (4 hours instead of 5) so that we can hold the DrD Championship Pub Quiz
- **in the event of disputes between players and a GM, or complaints about a GM**, you can turn to [Guff](http://gamecon.cz/guff), the organiser of the DrD Championship, who will act as a mediator in resolving them, either on site or [by e-mail](mailto:guff@gamecon.cz).

#General rules
The game is played according to the rules of **DrD version 1.6, edition E**. We play only with the rules for beginners (PPZ) and for advanced players (PPP). **Nothing from the rules for experts (PPE) may be used**. Last year Altar published an electronic version of the PPZ rules (available to buy [here](https://obchod.altar.cz/index.php?main_page=product_info&cPath=1_100&products_id=1065)); the PPP rules are practically impossible to get hold of. That is one more reason why we are more lenient about knowing the rules word for word. What matters to us most is that you have fun.

##Dice rolls and deciding whether an action succeeds
We leave the element of chance out of important events. We want only the players’ skill to decide who advances. As a general rule, the GM will accept a good idea if the players describe it properly. The aim is to build atmosphere, keep up the pace of the game and minimise leafing through handbooks just to work out the right size of a bonus and the like. It is always first and foremost a matter of agreement between the players and the GM. The GM is not there to “outsmart” the players; the main aim is always for the game to be enjoyable, and we expect the same approach from the players. 

##Combat system
The game is played according to the basic combat system. It is up to the players and the GM to agree whether they will use any aids for combat (a map, miniatures and so on). **Modifiers to the roll take into account the difference in size and combat capability. Encumbrance only in specific cases, where it makes sense**.

In combat, the vulnerability and resistance of monsters to various attacks are taken into account. The vulnerability of monsters does not follow the GM’s handbook exactly, but matches the setting of the adventure. Don’t hesitate to ask the GM whether your character knows something about a monster, or has even met one before.

We try to resolve fighting in the open using the basic combat system, or with trap rolls or probability rolls, or by agreement between the players and the GM.

##And outside combat
For **character movement** the GMs have their own simplified rules, which do not match the official rules. This is so that the game flows and more time is spent on the more important passages of the adventure. It applies both to travelling on foot and to using means of transport.

**Fatigue and the time needed for rest** are judged by the GMs according to the rules and logic set by the adventure. Again, this is to speed up the game. Players should bear in mind that resting, let alone sleeping, in the open is a great risk even for seasoned adventurers.

**Negotiating with non-player characters** will always take the form of role-playing. Class abilities are supporting tools in negotiation and using them is of course scored (positively). Nevertheless, players are expected to rely in negotiation on their role-playing and on using the information they have gathered, not on the result of a dice roll.

**The skill system** will not be used in the game. Whether a character can read, write or swim is something they will learn from their character sheet. If a skill is not mentioned on the sheet, the character does not have it. 

#The party
You do not take part in the tournament as individuals, but in a group of **5–7 players** who form a party. The parties compete with each other over which of them gets through the competition adventure better, according to the Championship’s scoring criteria. **A larger number of players in the group gives no advantage**.

During the game a story conflict may arise between the characters in a party. Players should not forget that this is purely a conflict between the characters and not between the players themselves (!).

If you are interested in the DrD Championship and don’t have a party of your own, we recommend that you contact Guff [by e-mail](mailto:guff@gamecon.cz). Experience from previous years clearly shows that most parties consist of players who play together regularly and want to enjoy the tournament the way they are used to. On the other hand, every year 1–5 solo players turn up who, with a bit of goodwill, can form an interesting party and take a full part in the tournament, with a chance of winning too.

#Characters
Each player in a party plays exactly one character, chosen from the pre-generated ones. Characters no. 1 to no. 5 are compulsory. Character no. 6 is used in a six-member party. Character no. 7 is used in a seven-member party.

1. Drystan(a), human sicco, level 9 (party leader)
2. Elarion(a), barbarian sorcerer, level 7
3. Lyndor(ia), barbarian druid, level 7
4. Morvain(a), hobbit theurgist, level 7
5. Thal(a), kroll fighter, level 7
6. Valandorin(a), human sorcerer, level 7
7. Kwaelor(ina), dwarf strider, level 7

You will find more information on the history of the party in the [character sheets](http://gamecon.cz/soubory/obsah/drd/web/2025/osobni-deniky-2025.pdf) and in the section  [Adventure information](http://gamecon.cz/drd/dobrodruzstvi). Some information about the history of the party will also be mentioned in the pre-GameCon newspaper – the **Měsícsvit** issues – see the section  [Adventure information](http://gamecon.cz/drd/dobrodruzstvi).

**Note**: All the character sheets are in the “male” version. If you need the “female” version, contact [Guff](mailto:guff@gamecon.cz). 


**We do not use alignment when creating a character**; we expect players to create a more complex personality for their characters in line with the Championship’s role-playing rules. How thorough you are is entirely up to you. If you create an interesting personality and manage to play it, the game will be far more fun for both you and the GM. We will appreciate it if we can see that you literally “breathe” with your character and that it is not just a set of abstract numbers on a character sheet for you. You will probably also find it easier to obtain key information where we expect role-playing to be used. The articles [“Mistrovství v DrD: O roleplayingu”](http://gamecon.cz/blog/mistrovstvi-v-drd-o-rp) (on role-playing) and [“Mistrovství v DrD: Jak si (ne)vytvořit postavu”](http://gamecon.cz/blog/mdrd-postava) (how (not) to create a character) can help you with this. **However, the personality you create should not contradict the pre-generated information**.

##Warrior
**Intimidation** – we will be glad if warriors use it even when the probability of the intimidation succeeding is unrealistically low.

**Identifying artefacts** – we prefer role-playing to rolls.

##Ranger
**The spell Přivolej druida (Summon Druid)** can be used by the druid as well as the strider.

##Alchemist
**Mana and raw materials** – The amount is given on the character sheet, together with the items already prepared. During the adventure the alchemist can gather raw materials worth 10 gold pieces for every day devoted fully to searching. The search has to take place outside inhabited areas. In a town, raw materials cannot be obtained other than by buying them.

The usual rules apply to items made during the adventure. **During the game the alchemist cannot make “permanent” items from the PPZ**.

**Before the adventure starts, a player cannot** use part of their mana and raw materials to create alchemical items. Once the GM has introduced the adventure, it is up to the player how the alchemist “spends” their mana and raw materials. Nothing stops the player from deciding in advance which potions to make, but they will only be made once the game has begun.

##Thief
**The thief’s special abilities** – we will welcome role-playing before the dice roll wherever there is interaction with a non-player character. But the player can certainly mention that they are using the ability (the player tells the GM: “I’ll try to win that guard’s trust…”, and then role-plays worming their way into the guard’s favour).

**Network** (sicco) – it is up to the player whether to build and use networks and how much money to invest. The network works according to the rules.

#Weapons, armour and equipment

**Money** – Every character has **50 gold pieces** of their own at the start of the adventure. Drystan(a) has **an extra 350 gold pieces** from the office of Judge Spark.

**Equipment** – Every character has fixed equipment at the start. That is what they enter the game with. Once the game has begun they can do with it as they please (hand some of it over to another character in the party, and so on). For simplicity, the character sheets do not list things for ordinary travel (spare clothes, a rain cloak, formal clothes befitting the office). **The characters travel light, stay overnight at inns and have no equipment for long-term sleeping outdoors.**

**Weapons and armour** – Every character has set weapons and armour at the start of the adventure. They can acquire new ones in the course of the adventure. The restrictions given by the rules apply to their use.

**Magic items** – Every character has one magic item at the start of the adventure. See the character sheets. 

#Scoring criteria
When creating the adventure we always try to set objective criteria by which the GMs decide who advances and, eventually, who wins the tournament. It is not always easy, though, especially when the parties are doing well. We have written a [blog post](http://gamecon.cz/blog/mdrd-blog) about the basic criteria. 

Below you will find the basic pillars of the scoring:

**1) Progress through the competition story (the adventure)**. How well the party progresses through the story on the basis of the motivation of the individual characters and of the party. What is scored here is above all the party’s reactions at key moments of the story. Gathering information and working with it is scored here too: how well the party manages to piece together a picture of what the adventure is about. And also how elegantly, effectively and originally it overcomes all the problems and obstacles that come up during play.

**2) Playing roles, or role-playing (RP)**. We have written down the criteria we take into account when scoring RP in the [“RP rules of the Championship”](http://gamecon.cz/blog/mistrovstvi-v-drd-o-rp). This year we are also planning what we call **role-play challenges**. These are game scenes that we will score on the basis of the players’ role-play.

**3) Game time**. The game blocks are limited in time. Each part of the adventure always ends with a certain event (e.g. finding a necessary piece of information or an item) which has to be reached within the given game time. Failing to meet the goal of a game block need not be a reason for not advancing, but it is taken into account.

**On Thursday from 17:00 there will be the talk “Mistrovství DrD – Hodnocení družin, postupová kritéria a FAQ” (DrD Championship – scoring of parties, criteria for advancing and FAQ)**, where players can learn more about how the scoring works and ask about anything unclear in the adventure.

#Game Masters (GMs)
When registering, you can choose not only a game block but also a GM for the first round. For the semi-final, the tournament organisers will assign you a different GM. Just like last year, parties will again be able to name up to two GMs they do NOT want to play Saturday’s semi-final with. We will try to accommodate them. In the final there will be only one GM per party. You will find information on the individual GMs and their playing styles in the section [Game Masters](drd/pj).

#Tournament capacity and length of play
The expected maximum capacity of the tournament is 24 parties. All the parties play the quarter-final round (Thursday, Friday). At least the 20 best parties advance to the semi-final round (Saturday). There are at least 10 GMs available for the morning semi-final and 10 GMs for the afternoon semi-final. Sunday’s final is then played by at least the 8 best parties – those that did best in the quarter-final and semi-final rounds. The quarter-final lasts 4 hours, the semi-final 4 hours and the final 4 hours.

**Please note:** Because the number of GMs for each semi-final block is limited, it may happen that a lower-scoring party advances to the semi-final at the expense of a higher-scoring one. This can occur when (considerably) more of the higher-scoring parties want to play in one semi-final block, where there will then not be enough GMs available. We cannot prevent this in advance. We do not know beforehand how successful the parties will be in the quarter-finals. Our aim is for as many parties as possible to advance to the semi-finals and for all the GMs available for the semi-finals to be fully used.

#What to bring
- dice (d6, d10, d%) – ideally your own set each
- the PPZ and PPP rules – at least one set per party
- a filled-in character sheet
- something to write with and paper
- refreshments

#Prizes for the winners
The winners of the Dračí doupě Championship receive the travelling cup and are entered in the [Hall of fame](drd/sin-slavy). On top of that they receive valuable prizes, which also go to the players of the parties that finish 2nd and 3rd.


<!--TOTO JE KÓD ZPĚT DO SEKCE-->

<table><tr>
<td style="vertical-align: top;">
<img src="soubory/obsah/obrazky/arrow-back.png" style= "width: 24px;">
</td>
<td>
<div style="margin-top: 2px;"><a href="drd">back to the DrD Championship section</a></div></td>
</tr></table>

<!------------- NEMAZAT ------------->
<script>
function ukaz(id)
{
  $(id).animate({height: 'toggle'});
}
</script>
MD,
];

$preklady['drd/pj'] = [
    'otiskCeskeho' => '0480fd60b7bcdb3d1e8924e7a0f0bf73e3d9a5cfd0aa90eb2a23629da2e0bb38',
    'obsahEn'      => <<<'MD'
# Game Masters

![](soubory/obsah/drd/web/2024/pj.jpg)
<div style="color: #666; margin-top: -20px; margin-right: 170px; font-size: 8pt; float: left;">Image from Pinterest.com <a href="https://cz.pinterest.com/pin/111745634490574553/">(link)</a></div>

<!--THIS IS THE BACK-TO-SECTION CODE-->

<table><tr>
<td style="vertical-align: top;">
<img src="soubory/obsah/obrazky/arrow-back.png" style= "width: 24px;">
</td>
<td>
<div style="margin-top: 2px;"><a href="drd">back to the DrD Championship section</a></div></td>
</tr></table>

<!-- Widget that loads the GMs: the GMs are loaded from the activities of the current year (or of last year, if there are none yet) -->
(widget:drd-pj)

<div style="height: 70px;"></div>

<!--THIS IS THE BACK-TO-SECTION CODE-->

<table><tr>
<td style="vertical-align: top;">
<img src="soubory/obsah/obrazky/arrow-back.png" style= "width: 24px;">
</td>
<td>
<div style="margin-top: 2px;"><a href="drd">back to the DrD Championship section</a></div></td>
</tr></table>
MD,
];

$preklady['drd/prihlaseni'] = [
    'otiskCeskeho' => '2e89dad1220d3fbeabfb62a15c04a530f250e76a42bb761529520661840b6726',
    'obsahEn'      => <<<'MD'
#How to sign up

![](soubory/obsah/drd/web/2024/prihlaseni.jpg)
<div style="color: #666; margin-top: -20px; margin-right: 0px; font-size: 8pt; float: left;">Image from Pinterest.com <a href="https://pin.it/1RQ5ZVTcR">(link)</a></div>

<!--TOTO JE KÓD ZPĚT DO SEKCE-->

<table><tr>
<td style="vertical-align: top;">
<img src="soubory/obsah/obrazky/arrow-back.png" style= "width: 24px;">
</td>
<td>
<div style="margin-top: 2px;"><a href="drd">back to the DrD Championship section</a></div></td>
</tr></table>

<!--KONEC KÓDU ZPĚT DO SEKCE-->

##Please note
As soon as you click to sign up for the DrD Championship tournament, the activity in the chosen game block and with the chosen GM is temporarily locked for everyone else. At the same time a **72-hour time limit** starts running for you to complete the sign-up in full. If you do not finish signing up by then (you do not click the *“confirm”* button), the system cancels the sign-up and offers the activity in that game block to other interested players again.

**While it is locked, you can carry on signing up for other activities.**

If you need any help with signing up, please contact the organiser of the Championship at <a href="mailto:guff@gamecon.cz">guff@gamecon.cz</a>.


##Introduction
The DrD Championship is a team activity. A team (party) is always signed up by one player from the team – the one who is the first to sign up for the given quarter-final block. **You can sign up on the activity’s page** – [here](https://gamecon.cz/drd), **or on the programme page** – [here](https://gamecon.cz/program).

##Choosing a GM
In a given quarter-final game block you can usually choose from several GMs. Just click the *“sign up”* link on the block with the name of the GM you have chosen. You can choose a GM by their profile, which is available for all the GMs on the page [Game Masters](https://gamecon.cz/drd/pj).

Once you have chosen a game block and a GM and clicked the *“sign up*” link, a form to fill in appears. **The player has 72 hours to fill in the form and confirm the tournament sign-up**.

What needs to be filled in, and how?

##Team name
Unlike in previous years, this field is **compulsory**. Please choose a team name you won’t be embarrassed by when the organisers call you up onto the podium :-)

##Choosing the later rounds
Saturday’s **semi-final** is played in a morning and an afternoon block. You need to choose one of them. Sunday’s **final** is played at one time only.

**Careful!** Once you have chosen the semi-final and final blocks and confirmed the sign-up by pressing the *“sign up”* button, the choice of semi-final block can no longer be changed!

##Choosing your teammates
This year teams (parties) can have 5 – 7 members. Members are entered into the fields by filling in their name, nickname or ID. The system will *“suggest”* matches as you type.

If there are fewer than seven of you in the party, you need to remove the surplus *“places”* in the party if you do not want a stranger to sign up to join you. You can do this by clicking the *“remove”* link on the last three places.

**Note** After confirming the sign-up by clicking the *“confirm”* button, it is still possible to change the size of the team. All the current members of the team can make this change by clicking the little *“increase/decrease”* triangle for the number of party members on the relevant quarter-final block in their programme. Increasing is possible only if the party has fewer than 7 places. Decreasing is possible only if the party has more than four places and the places being removed are not taken by members. **You cannot “kick” another member out of the party!**.

**Careful!**

- teammates have to be **registered and signed up** for GameCon before they can be picked for the team.
- team members **must not be signed up for another activity** at the time of the chosen quarter-final, semi-final and final game blocks of the DrD Championship

##The confirm button
As soon as the “*founder*” of the party has filled in the team name, chosen the time of the semi-final and quarter-final and named the remaining members of the party, they can click the *“confirm”* button. This formally signs the whole party up for the Championship, and all the teammates receive an e-mail confirming their membership of the party.

**Note**
Until the *“founder”* clicks the confirm button, they can interrupt filling in the form and carry on with it later. That is, they can log out of the GameCon website, close the browser window and so on. The game block they have chosen stays blocked for 72 hours.

If they do not manage to fill in and confirm the form properly by then, the game block becomes available to other interested players again.

##Tips and tricks
1) If you do not want to play in a party with a stranger, whether because you are a well-practised party or because you find it harder to play in front of people you don’t know, **never leave empty fields in your party**.

2) If you are enlarging the party in order to sign up a friend, it is a good idea to agree in advance and do the enlarging and the signing up at the same moment. If the party is not enlarged and the new member signed up without delay, there is a real chance that somebody you don’t know will sign up for the new (vacant) place in your party. 

3) Before signing the party up, it is a good idea to agree among your teammates when you want to play the quarter-final and the semi-final. Otherwise there is a risk that one of the players will sign up for another activity at the time when they are supposed to be playing the DrD Championship, and will have to cancel that activity because of the Championship.

4) If a *“stranger”* signs up for your party and you do not want to play with a stranger, it can be sorted out by agreement. Send me an <a href="mailto:guff@gamecon.cz">e-mail</a> and we will try to work it out.

5) If you do not have a party and would still like to play in the DrD Championship tournament, it is better to contact <a href="mailto:guff@gamecon.cz">Guff</a>, who can then try to bring all the unattached players together into one party. Statistically, we know that only a few parties look for unattached players.

<!--TOTO JE KÓD ZPĚT DO SEKCE-->

<table><tr>
<td style="vertical-align: top;">
<img src="soubory/obsah/obrazky/arrow-back.png" style= "width: 24px;">
</td>
<td>
<div style="margin-top: 2px;"><a href="drd">back to the DrD Championship section</a></div></td>
</tr></table>

<!--KONEC KÓDU ZPĚT DO SEKCE-->

<!------------- NEMAZAT ------------->
<script>
function ukaz(id)
{
  $(id).animate({height: 'toggle'});
}
</script>
MD,
];

$preklady['drd/sin-slavy'] = [
    'otiskCeskeho' => 'e344e97e3194cb261f1c5ebfad0054f9a76bb5119999bc438d5e9c0ed801b292',
    'obsahEn'      => <<<'MD'
#Hall of fame

![](soubory/obsah/drd/pohar.jpg)

<!--TOTO JE KÓD ZPĚT DO SEKCE-->

<table><tr>
<td style="vertical-align: top;">
<img src="soubory/obsah/obrazky/arrow-back.png" style= "width: 24px;">
</td>
<td>
<div style="margin-top: 2px;"><a href="drd">back to the DrD Championship section</a></div></td>
</tr></table>

From 1995 to 2025 the championship of the Czech Republic in Dračí doupě was held at GameCon every year. Immortalised here are the names of those who made it all the way to the top of the podium. From 2014 onwards their nicknames are given too.

The hall of fame would not be complete without the heads of the section, who stood behind the organisation of the championship for years and helped it grow into the form we fondly remember. They were **Wulf** (2009), **Jarik** (2010–2014) and **Guff** (2015–2025). We thank them for everything they did for the championship!


##Year 2025
1. **Tým snů snů** – Zuzana “Charonie” Pojslová, Zuzana “Jena” Müllerová, Helena “Katyja” Špiritová, Aneta “Arri” Roubalíková, Eva “Saskia” Henel Burešová
2. **Hodíme tam Fireball !** – Stanislav “Lumík” Kamenský, Jakub “Trorn” Petr, Roman “Myrn” Vereš, Michal “Fly” Capko, Marek “Chlapik” Krizka, Bronislav “Brony” Pulec, Tomáš “Aiwori” Rakyta
3. shared – **Odinovi Chachaři** – Rostislav “Alkazar” Novák, Petr “Hobbit” Falek, Dominika “Pikachu” Petříková, Vojtěch “Alakadar” Troup, Hana “Nezodpovědník” Zmeškalová, Michal “Beny” Beneš, Alfons “Alf” Zelíčko; **Cosi Kdesi** – Radka “Šarlota Slüčná” Havlíčková, Marek “Marcus IV” Zmeškal, Robin “Kammi” Hudcovič, Michal “Pegusian” Pekárek, Jiří “ZloŘepa” Kučera, Michaela “Sandriel” Hudcovičová

You will find the overall ranking of the parties [here](http://gamecon.cz/soubory/obsah/drd/web/2025/Vysledky-MDrD-2025.pdf)

<a href="/soubory/obsah/drd/vyherci/vyherci-mdrd2025.jpg" target="_blank"><img src="/soubory/obsah/drd/vyherci/vyherci-mdrd2025.jpg" width="480px" style="box-shadow: 3px 3px 10px rgba(0,0,0,0.5);"></a>


##Year 2024
1. **Odinovi Chachaři** – Rostislav “Alkazar” Novák, Petr “Hobbit” Falek, Dominika “Pikachu” Kovarovičová, Vojtěch “Alakadar” Troup, Hana “Nezodpovědník” Lauerová, Michal “Beny” Beneš
2. **Hodíme tam Fireball !** – Stanislav “Lumík” Kamenský, Patrik “Larios” Kamenský, Jakub “Trorn” Petr, Roman “Myrn” Vereš, Michal “Fly” Capko, Marek “Chlapik” Krizka, Lukáš “Nukinua” Fauler
3. **Rumové víly** –  Luboš “Bellg” Kosour, Stanislav Šmerda, Pavel “Semyon” Kosour, Martin “Jurba” Jurek, Jan “Kut” Kutálek, Václav “KliKli” Kosour, Jan “Hanys je king” Kramný

You will find the overall ranking of the parties [here](http://gamecon.cz/soubory/obsah/drd/web/2024/Vysledky-MDrD-2024.pdf)

<a href="/soubory/obsah/drd/vyherci/vyherci-mdrd2024.jpg" target="_blank"><img src="/soubory/obsah/drd/vyherci/vyherci-mdrd2024.jpg" width="480px" style="box-shadow: 3px 3px 10px rgba(0,0,0,0.5);"></a>

##Year 2023
1. **Cossi kdessi** – Radka “Šarlota Slüčná” Havlíčková, Marek “Marcus IV” Zmeškal, Robin “Kammi” Hudcovič, Michal “Pegusian” Pekárek, Jiří “ZloŘepa” Kučera, Michaela “Sandriel” Hudcovičová
2. **Hodíme tam Fireball !** – Stanislav “Lumík” Kamenský, Patrik “Larios” Kamenský, Jakub “Trorn” Petr, Roman “Myrn” Vereš, Michal “Fly” Capko, Marek “Chlapik” Krizka, Tomáš “Aiwori” Rakyta
3. **Rumové víly** –  Luboš “Bellg” Kosour, Stanislav Šmerda, Pavel “Semyon” Kosour, Martin “Jurba” Jurek, Jan “Kut” Kutálek, Václav “KliKli” Kosour, Jan “Cash” Kramný

You will find the overall ranking of the parties [here](http://gamecon.cz/soubory/obsah/drd/web/2023/Vysledky-MDrD-2023.pdf)

<a href="/soubory/obsah/drd/vyherci/vyherci-mdrd2023.jpg" target="_blank"><img src="/soubory/obsah/drd/vyherci/vyherci-mdrd2023.jpg" width="480px" style="box-shadow: 3px 3px 10px rgba(0,0,0,0.5);"></a>

##Year 2022
1. **Rumové víly** –  Luboš “Bellg” Kosour, Stanislav Šmerda, Pavel “Semyon” Kosour, Martin “Jurba” Jurek, Jan “Kut” Kutálek, Václav “KliKli” Kosour, Maruška “Tripunc” Novotná
2. **Hoši od Zlobří řeky** – Jakub “Slupkowitz” Kosina, Matouš “Arco” Kotek, Ondřej “Bambivs” Petrus, Petr “AJR” Maška, Milan “Milmo” Danda, Vladimír “Valda” Hons, Bohumil “Theofil” Kurka
3. **Kdesi cosi kamisi** – Radka “Šarlota Slüčná” Havlíčková, Marek “Marcus IV” Zmeškal, Robin “Kammi” Hudcovič, Michal “Pegusian” Pekárek, Jiří “ZloŘepa” Kučera, Michaela “Sandriel” Hájková


You will find the overall ranking of the parties [here](http://gamecon.cz/soubory/obsah/drd/web/2022/Vysledky-MDrD-2022.pdf)

<a href="/soubory/obsah/drd/vyherci/vyherci-mdrd2022.jpg" target="_blank"><img src="/soubory/obsah/drd/vyherci/vyherci-mdrd2022.jpg" width="480px" style="box-shadow: 3px 3px 10px rgba(0,0,0,0.5);"></a>

##Year 2021
1. **Družina bez nukleárního krolla** – Marej “Marat” Bradávka, Václav Dorazil, Petr “Youda” Plášil, Martin “Tomi” Toman, Jaroslav “Cromer” Umlášek
2. **Starší braši a sestra** – Michal “Balzak” Balák, Karel “Chen Wu” Černohorský, Petr “d_k” Tomaník, Vojtěch “Wild” Vild, Helena “Ree-ali” Vildová
3. **Hodíme tam fireball!** – Michal “Lastovička” Capko, Marek “Chlapik” Krizka, Petr “Nathan” Melka, Tomáš “Nox” Nox, Jakub “Trorn” Petr, Tomáš “Zantur” Stejskal, Roman “Myrn” Vereš

You will find the overall ranking of the parties [here](http://gamecon.cz/soubory/obsah/drd/web/2021/Vysledky-MDrD-2021.pdf)

<a href="/soubory/obsah/drd/vyherci/vyherci-mdrd2021.jpg" target="_blank"><img src="/soubory/obsah/drd/vyherci/vyherci-mdrd2021.jpg" width="480px" style="box-shadow: 3px 3px 10px rgba(0,0,0,0.5);"></a>


##Year 2019
1. **Rumové víly** – Luboš “Bellg” Kosour, Oldřich Havlíček, Stanislav Šmerda, Pavel “Semyon” Kosour, Martin Jurek, Jan “Kut” Kutálek, Václav “KliKli” Kosour
2. **Poslední hlídka** – Magdaléna “Mirelaridon” Holendová, Petr “Peepa” Holenda, Kateřina “Sat” Levínská, Vojtěch “Vojta” Kopecký, Lukáš “Šuky” Fauler, Martina Sládková, Jan “Cishak” Kovář
3. **EDB** – Stanislav “Deshi” Strmeň, Bára “Lai” Strmeňová, Vít “Kasumi” Kučera, Ondrej “Udunai” Onačila, Jan “Orsman” Orsák, Bára “BarčaO” Orsáková, Eliška “EliškaO” Orsáková

You will find the overall ranking of the parties [here](http://gamecon.cz/soubory/obsah/drd/web/2019/Vysledky-MDrD-2019.pdf)

<a href="/soubory/obsah/drd/vyherci/vyherci-mdrd2019.jpg" target="_blank"><img src="/soubory/obsah/drd/vyherci/vyherci-mdrd2019.jpg" width="480px" style="box-shadow: 3px 3px 10px rgba(0,0,0,0.5);"></a>

##Year 2018
1. **Odinovi chachaři** – Rostislav “Alkazar” Novák, Petr “Hobit006” Falek, Jana “Jainah” Pipková, Dominika “Pikachu” Kovarovičová, Vojtěch “Alakadar” Troup, Hana “Nezodpovědník” Lauerová, Michal “Beny” Beneš
2. **EDB** – Stanislav “Deshi” Strmeň, Bára “Lai” Strmeňová, Vít “Kasumi” Kučera, Jan “Orsman” Orsák, Pavel “Owen” Skoda, Bára “BarčaO” Orsáková, Eliška “EliškaO” Orsáková
3. two parties: **Jezevcova motyka** – Jan “Zelenylistecek” Blahut, Jakub “Jezevec” Hrubý, Emil “Kremilek” Černý, David “Garudas” Brych, Milan “Olbin” Brych, Jan “Ardo300” Moravec. **Co si kde si** – Radka “Išava” Havlíčková, Marek “Marcus IV” Zmeškal, Robin “Kammi” Hudcovič, Jindra “Sabaothen” Dušek, David “Swen” Strádal, Michal “Pegusian” Pekárek, Jiří “ZloŘepa” Kučera

<a href="/soubory/obsah/drd/vyherci/vyherci-mdrd2018.jpg" target="_blank"><img src="/soubory/obsah/drd/vyherci/vyherci-mdrd2018.jpg" width="480px" style="box-shadow: 3px 3px 10px rgba(0,0,0,0.5);"></a>

##Year 2017
1. Jaromír “Suchance” Suchánek, Martin “Tomi” Toman, Václav Dorazil, Petr “Youda” Plášil, Marek “Marat” Bradávka, Jaroslav “Cromer” Umlášek
2. Pavel “Maverick” Vladik, Marie “Sojka” Štefanidesová, Jan “Rex” Kmuníček, Stanislava “Elanor” Pilková
3. Jan “Kut” Kutálek, Václav “Klikli” Kosour, Martin Jurek, Pavel “Semyon” Kosour, Stanislav Šmerda, Oldřich Havlíček, Luboš “Bellg” Kosour

<a href="/soubory/obsah/drd/vyherci/vyherci-mdrd2017.jpg" target="_blank"><img src="/soubory/obsah/drd/vyherci/vyherci-mdrd2017.jpg" width="480px" style="box-shadow: 3px 3px 10px rgba(0,0,0,0.5);"></a>


##Year 2016
1. Michal “Balzak” Balák, Petr Tomaník, Helena “Re-ali” Vildová, Karel “Strachkvas Pírko” Černohorský, Petr “Tchezz” Vavřena, Vojtěch “Wild” Vild
2. Bára “Barča” Orsáková, Stanislav “Deshi” Strmeň, Eliška Orsáková, Vít “Kasumi” Kučera, Bára “Lai” Strmeňová, Jan “Orsman” Orsák, Pavel “Owen” Škoda
3. Martin “Melfi” Iš, Ondřej “Horin” Vaněk, Martin “Gron” Hanák, Martin “Phosphoros” Žák, Adam “Seph” Bábík

<a href="/soubory/obsah/drd/vyherci/vyherci-mdrd2016.jpg" target="_blank"><img src="/soubory/obsah/drd/vyherci/vyherci-mdrd2016.jpg" width="480px" style="box-shadow: 3px 3px 10px rgba(0,0,0,0.5);"></a>

##Year 2015
1. Stanislav “Lumík” Kamenský, Lukáš “Zayl” Dubský, Jakub “Trorn” Petr, Tomáš “Zantur” Stejskal, Ladislav “Kwon” Bartoš, Roman “Myrn” Vereš, Pavel “Garry” Novák, Blanka “Blanka” Moravcová.
2. Vlastimil “Pazda” Pazderka, Martin “Melfi” Iš, Martin “Gron” Hanák, Martin “Phosphoros” Žák, Jakub “Mr.Kyslik” Navrátil
3. Daniel “Dodo” Mentlík, Eva “Peva” Pesková, Břetislav “KHS” Nevrkla, Jakub “Cleo” Tobiáš, Petr “Reformic” Fomenko, Martin “Muf” Sokol, Bára “Lai” Strmeňová

<a href="/soubory/obsah/drd/vyherci/vyherci-mdrd2015.jpg" target="_blank"><img src="/soubory/obsah/drd/vyherci/vyherci-mdrd2015.jpg" width="480px" style="box-shadow: 3px 3px 10px rgba(0,0,0,0.5);"></a>

##Year 2014
1. Bohumil “Theofil” Kurka, Tomáš “Pajaro” Růžek, Jakub “Slupkowitz” Kosina, Matouš “Arco” Kotek, Tomáš “Peterson” Peterka, ondřej “PMD” petrus, Petr “AJR” Maška
2. Jan “zelenylistecek” Blahut, Jakub “Jezevec” Hrubý, Emil “Kremilek” Černý, Jenda “Loid” Tochor, David “Garudas” Brych, Jan “Meller” Raděj
3. Daniel “sidon” Petráš, Peter “Sid” Tkačov, Martin “MackO” Tkačov, Samuel “sa3xxx” Kovacik, Marek “frog” Kováčik, Jozef “skauter1” Kleberc

<a href="/soubory/obsah/drd/vyherci/vyherci-mdrd2014.jpg" target="_blank"><img src="/soubory/obsah/drd/vyherci/vyherci-mdrd2014.jpg" width="480px" style="box-shadow: 3px 3px 10px rgba(0,0,0,0.5);"></a>

##Year 2013
1. Marek Bradávka, Martina Novotná Buršíková, Václav Dorazil, Petr Plášil, Jaromír Suchánek, Martin Toman, Jaroslav Umlášek 
2. Rostislav Novák, Petr Falek, Dominika Kovarovičová, Jan Starý, Vojtěch Troup, Lucie Čiháková, Tomáš Ottl, Martin Šrom
3. Jan Blahut, Milan Brych, David Brych, Emil Černý, Jenda Tochor, Jan Raděj, Jana Prošková, Milan Jarolím

<a href="/soubory/obsah/drd/vyherci/vyherci-mdrd2013.jpg" target="_blank"><img src="/soubory/obsah/drd/vyherci/vyherci-mdrd2013.jpg" width="480px" style="box-shadow: 3px 3px 10px rgba(0,0,0,0.5);"></a>

##Year 2012
1. Filip Dvořák, Eva Konířová, Martin Tyla, Václav Razim, Vojtěch Kovařík, Jiří Mrkva, Jarda Ryšavý, Jan Foldyna
2. Patrik Serej, Filip Nguyen, Michal Navrátil, David Urbánek, Teodor Vybíral, Jan Pospíšil, Sára Hrádková, Mojmír Jílek.
3. Martin Jurek, Luboš Kosour, Pavel Kosour, Václav Kosour, Stanislav Šmerda, Jirka Havlík

<a href="/soubory/obsah/drd/vyherci/vyherci-mdrd2012.jpg" target="_blank"><img src="/soubory/obsah/drd/vyherci/vyherci-mdrd2012.jpg" width="480px" style="box-shadow: 3px 3px 10px rgba(0,0,0,0.5);"></a>

##Year 2011
1. Marek Bradávka, Martina Novotná Buršíková, Václav Dorazil, Rostislav Macek, Petr Plášil, Jaromír Suchánek, Martin Toman, Jaroslav Umlášek 
2. Marek Andráši, Ondřej Bittner, Radka Havlíčková, Hana Homsi, Eva Mayerová, Jan Saturka, Michal Vitásek, Magdaléna Vitásková 
3. Martin Jurek, Luboš Kosour, Pavel Kosour, Václav Kosour, Oldřich Havlíček, Stanislav Šmerda

## Year 2010
1. Stanislav Strmeň, Markéta Dušková, Lucie Hromádková, Josef Tourek, Vladimíř Škrna, Jan Chvojka, Jan Soukup 
2. Jindřich Schovanec, Míla Luňáček, Martin Špánek, Jaromír Muller, Jan Hájek, Jarča Luňáčková, Petr Kudlák 
3. Lenka Kabeláčová, Vašek Křapáček, Jana Sigmundová, Jakub Zykl, Ondřej Burian, Vít Bogačík

## Year 2009
1. Lenka Kabeláčová, Jana Sigmundová, Jakub Zykl, Vít Bogačík, Václav Křapáček 
2. Lukáš Nekvinda, Martin Jurek, Pavel Kosour, Stanislav Šmerda, Oldřich Havlíček, Luboš Kosour, Milan Neuwirth 
3. Dan Kadlec, Jan Krahulec, Jan Kadlec, Marian Remiš, Šimon Bureš, Pavol Kosnáč, Jan Smetana

## Year 2008
1. Pavel Dušek, Markéta Dušková, Lucie Hromádková, Jan Saitz, Jan Soukup, Stanislav Strmeň, Josef Tourek, Karel Voldřich 
2. Ondřej Froemmer, Filip Kostelňák, Antonín Novák, Tomáš Pitron, Jiří Trávníček, Miloslav Zaoral 
3. Martin Hanák, Martin Iš, Petr Jarolím, Vlastimil Pazderka, Patrik Petřík, Alena Skokaničová, Josef Tomšej, Ondřej Vaněk

## Year 2007
1. Martina Buršíková, Václav Dorazil, Rostislav Macek, Petr Plášil, Martin Sokol, Jaromír Suchánek, Jakub Tobiáš, Martin Toman 
2. Jan Hájek, Vojtěch Horký, Petr Kudlák, Miloslav Luňáček, Jaroslava Luňáčková, Jan Rohlena, Martin Špánek, Ondřej Zahálka 
3. Martin Korger, Daniel Kozák, Tomáš Kutálek, Jan Láska, Jan Návrat, Barbora Návratová, Jakub Strouhal

## Year 2006
1. Ondřej Bittner, Radka Havlíčková, Hana Homsi, Eva Kubartová, Vladimír Lazárek, Jan Saturka, Michal Vitásek, Magdaléna Vitásková 
2. Richard Böhm, Pavlína Böhmová, Lubomír Gerloch, Ladislav Guľa, Markéta Hrušková, Tomáš Kozel, Zuzana Malcová, Michal Malec 
3. Táňa Binarová, David Brančík, Michal Faldyna, Jan Foldyna, Ivan Haška, Jiří Mrkva, Jaroslav Ryšavý, František Slepánek

<a href="/soubory/obsah/drd/vyherci/vyherci-mdrd2006.jpg" target="_blank"><img src="/soubory/obsah/drd/vyherci/vyherci-mdrd2006.jpg" width="480px" style="box-shadow: 3px 3px 10px rgba(0,0,0,0.5);"></a>

## Year 2005
1. Jakub Doležal, Michaela Hradecká, Lukáš Jandura, Daniel Mentlík, Břetislav Nevrkla, Tomáš Rynekr, Jakub Tobiáš, Jaroslav Víšek 
2. Adam Bábík, Martin Hanák, Martin Iš, Josef Novák, Vlastimil Pazderka, Patrik Petřík, Alena Skokaničová, Ondřej Vaněk 
3. Martin Bitman, Lenka Herrmannová, Tomáš Kos, Pavel Ludvík, Veronika Maderová, David Manda, Aleš Vokálek

## Year 2004
1. Jan Chmelař, Filip Hobl, Adéla Kyselová, René Nekuda, Klára Nováková, Jakub Vaněk, Anna Vaňková, Marie Vaňková 
2. Martin Bitman, Lenka Herrmannová, Tomáš Kos, Jakub Ludvík, Pavel Ludvík, David Manda, Aleš Vokálek 
3. Zdeněk Böhm, Jakub Hušek, Čeněk Jirsák, Petr Jirsák, Martin Otava, Radek Otava, Jan Rameš, Aleš Richter

## Year 2003
1. Jiří Bláha, Martin Bláha, Miroslav Havel, Martin Poláček, Pavel Poláček, Martin Sazima, Martin Zahradil, Pavel Zahradil 
2. Václav Dorazil, Jan Kutra, Petr Kadlec, Rostislav Macek, Petr Plášil, Jaromír Suchánek, Martin Toman, Jiří Vyhlídka 
3. Jan Kohoutek, Jan Macháč, Oldřich Mikula, Aleš Plšek, Ladislav Šídlo, Alžběta Trojanová, Bořek Zelinka

## Year 2002
1. Jan Buchta, Jakub Jandák, Zdeněk Jurečka, Dušan Slezáček, Roman Slezáček, Jakub Vojta, Tomáš Zahradníček 
2. Marek Bradávka, Michal Fejks, Marek Pavlík, Šimon Procházka, Ondřej Stehlík, Jan Stoklásek, Jaroslav Umlášek, Michal Vlach 
3. Daniel Hanslik, Tomáš Juřík, Erika Pekárková, Pavel Polák, Adam Rambousek, Luděk Šrubař, Lenka Ticháková, Ondřej Zeman

## Year 2001
1. Tomáš Kouřil, Petr Pouchlý, Petra Pikartová, Radek Šmíd, Radim Vítek, Josef Zifčák 
2. Miloslav Javorský, Rostislav Macek, Petr Medek, Petr Plášil, Martin Toman, Bronislav Tomek, Antonín Suchánek, Rejštejn 
3. Martin Andrešič, Robert Blahynka, Martin Blahynka, Petr Gottfried, Petr Jakubíček, Milan Lunga, Jiří Novák, Michal Řihánek

## Year 2000
1. Ivo Brejšek, Miroslav Kodrla, Jan Stoklásek, Zdeněk Stošek, Petr Šimůnek, Jaroslav Umlášek 
2. Martin Hanák, Martin Iš, Petr Jarolím, Matouš Ježek, Patrik Petřík, Vít Procházka, Josef Straka, Ondřej Vaněk 
3. Vladan Rychtařík, Radek Adamec, Tomáš Kouřil, Petra Pikartová, Petr Pouchlý, Radim Vítek

## Year 1999
1. Josef Beránek, Jiří Culek, Oldřich Dvořák, Michal Hrabí, Karel Novák, Jiří Peloušek, Jiří Pertl, Martin Vojáček 
2. Jan Barna, Viktor Hladký, Lukáš Osvald, Vít Osvald, Tomáš Prát, Šárka Sahulová, Milan Šlaj, Libor Žižka 
3. Martin Hynek, Zdeněk Kratochvíl, Jan Lichý, Tomáš Lukačina, Vladimír Morčinko, Jan Obdržálek, Zdeněk Pozděna, Lukáš Volhejn, Dalibor Vrba (as the wizard’s familiar)

## Year 1998
1. Jiří Dobrý, Lukáš Fiala, Michal Novotný, Pavel Schiffner, Stanislav Strmeň, Vladimír Škrna, Ondřej Tišler, Tomáš Vodička 
2. Martin Hynek, Jan Lichý, Tomáš Lukačina, Vladimír Morčinko, Jan Obdržálek, Zdeněk Pozděna, Lukáš Volhejn, Dalibor Vrba 
3. Jaroslav Hajn, Lukáš Hladeček, Jiří Hlaváček, Jiří Kučera, Petr Kulda, Vlasta Lohrová, Jana Lončáková, Karel Váňa

## Year 1997
1. Jiří Culek, Oldřich Dvořák, Lukáš Hurt, Tomáš Korejtko, Karel Novák, Jiří Peloušek, Jiří T. Pertl, Jiří Ulip 
2. Antonín Buček, Michael Franěk, Jan Gregorovič, Přemysl Oprchal, Michal Picka, Václav Picka, Ladislav Svoboda, Radek Tomášek 
3. Jan Brhel, Aleš Knápek, Michal Kopecký, Petr Krčmář, Martin Matoška, David Palán, František Paťava, Ondřej Vlček

## Year 1996
1. Michal Balák, Jan Böhm, Martin Krečmer, Pavel Kutina, Viktor Novotný, Petr Tomaník, Vojta Vild, Helena Vildová 
2. Libor Grůza, Jaroslav Hajn, Jiří Hlaváček, Jiří Klouda, Vlasta Lohrová, Jitka Polášková, Adam Rambousek, Michal Veselovský 
3. Jiří Culek, Oldřich Dvořák, Lukáš Hurt, Tomáš Korejtko, Karel Novák, Jiří Peloušek, Jiří T. Pertl, Jiří Ulip

## Year 1995
1. Vendula Čechurová, Ivana Janová, Petra Lindová, Martin Krupička, Martin Lapšanský, Marek Průcha, Vladan Rychtařík 
2. Jan Boháč, Jan Kotůlek, Hana Pacáková, Ladislav Šídlo, Stanislav Škarpa, Josef Vávra, Bořek Zelinka 
3. Michal Boleček, Tomáš Česal, Michal Grepl, Richard Ploskonka, Jan Přidal, Ivo Válka

<!--TOTO JE KÓD ZPĚT DO SEKCE-->

<table><tr>
<td style="vertical-align: top;">
<img src="soubory/obsah/obrazky/arrow-back.png" style= "width: 24px;">
</td>
<td>
<div style="margin-top: 2px;"><a href="drd">back to the DrD Championship section</a></div></td>
</tr></table>
MD,
];

$preklady['wargaming/malovaci-vyzva'] = [
    'otiskCeskeho' => '73ff6fd301fd8d64585cdfd4f609538b30c4726b2a48238910be86c3fdaf4437',
    'obsahEn'      => <<<'MD'
# Show off your painting skills
 
We have a display case! With lighting, too! Now we just need to fill it with great creations by our participants.

After the success of previous years of the competition for miniatures brought from home, we’ve decided to carry on this year too. Paint your miniatures at home (or take the ones you have from workshops in past years), bring them with you to GameCon and, who knows, you might even win something.

 
Rules
--------------
This year we have just one category. It doesn’t matter whether it’s a sci-fi robot, an elegant steampunk gentleman or a barbarian warrior.

You can enter the competition with up to three models whose total footprint in the display case is no more than 15 × 15 cm.

The jury will be the visitors themselves, and the winners will be rewarded. 

You can put your models in the display case at any time during GameCon. Just catch one of the wargaming organisers (red T-shirt in the wargaming room) and they’ll open the case for you.
We’ll be returning the models to their owners over the course of Saturday evening.

*So grab your brushes and get to those miniatures!*
MD,
];

$preklady['celohra/2022-duna'] = [
    'otiskCeskeho' => 'dfb10ab68d06393a370c985c58e2bbfdd47cff3ac8d7069f32530f745d0e5cc4',
    'obsahEn'      => <<<'MD'
# Celohra

## The Voice of the People

### What the slip of paper from the info desk is for -- the Voice of the People

The two Great Houses on Dune compete with each other both for spice and for power in the Landsraad.
But each House is only as strong as the people it rules.

#### I want to take part in Celohra

With the Voice of the People I can secure a nice position in one of the Great Houses.
Every Voice can bring a House a big advantage in the game, so my Voice gives me leverage when negotiating.
I can raise my value even further if I manage to get some more Voices from other people.

#### I am playing Celohra and already have my place in a House

I can win my House even more power and glory by actively looking for more followers.
If I negotiate well, I can take new helpers into our House and perhaps get a Voice or two from them, which we can use in one of the votes.

#### I am not interested in Celohra and do not want to play it

I can give my Voice to the House I like better, or perhaps to whoever writes me the nicer poem for it.
Every Voice has its price and there are no limits to imagination.
Beware! My Voice, too, has a chance to influence the overall result of Celohra.

### How to use the Voice of the People

In the last cycle of both Friday and Saturday (i.e. at 23:15) a great vote will take place in the Landsraad.
The House that wins the vote gets a reward that may help it tip the scales in the struggle for control of Dune.

Each vote is won by the House that puts more Voices of the People into the voting envelope; there is no second place.
The reward in Friday’s vote will be an unspecified (but substantial) amount of spice; on Saturday the vote is about influence points.
Each Voice of the People can be used in only one of the votes.


## What is Celohra?

Celohra, the festival-wide game, is the one game that never gets old. Every year it is written for the current GameCon theme and has a new story and new game mechanics. It is an ideal leisure activity for the moments when you are not at any of the main lines’ programme. You can start playing at any time. Play while there is time – next year something brand new will be waiting for you again.


## This year’s theme

The year is 9850, and the 78th Padishah Vutier Corrino II, Emperor of the Known Universe, has a difficult task. He must decide which House will be entrusted with the imperial fief of Arrakis. Given the circumstances, he decides on a unique experiment. This time he entrusts the fief to two Great Houses at once and hopes that this will somehow stabilise the situation with the spice. These Houses are none other than House Igal and House Spokan.

For those who don’t happen to have a reel of shigawire with an encyclopaedia on them: Celohra takes place on Dune (Arrakis), long before the events described in the film or the book Dune could happen (to give you an idea, Paul Atreides will not be born for another 325 years).


## This year’s rules<sup>[1](/celohra#fn:footnote)</sup>

- Celohra starts on Thursday after the opening ceremony and ends on Sunday (the exact time will be specified later).
- You can visit the Celohra stations and complete the tasks there on your own or in a group.
  We recommend having a look at the game map at the info desk.
- <span style="color:green">Green</span> stations can be read and completed by anyone.
  You may visit the other stations only if you meet the stated condition for entering the station.
  Stations restricted to members of a House must not be visited unless you are a member of that House, and you must not linger near them either.
- Some of the other station colours may open up to you depending on your progress through the game and as a result of the choices you make during it.
- Unless it is another House’s station, you may read the task at a station without any in-game consequences and decide accordingly whether you may/want to complete the station.
  Peeking at this information and finding out what could be completed where to help you is part of <strike>life on Dune</strike> the game, but mind the next point.
- Once you decide that you want to complete a station, there is no going back.
  Especially if you have already taken any of the steps connected with completing the station (handing in material, opening an envelope, starting the task, picking up a prop for completing the station, etc.).
  If a failed attempt to complete a station has an in-game effect, it applies in full.
- No player may come back to the same station within half an hour.
- You needn’t rack your brains too much over the choice of House. In terms of rules and game mechanics they do not differ; the difference may be in how the Houses present themselves (roleplaying).

Can’t see the strategy in those rules? Well, nobody would read long rules covering every possible game situation. Everything you need to know will be written right at the station. Just always read the text of the station, which will guide you through the game. The game is not linear. Where to go after completing a station is up to you and your thinking about “which reward for completing it you could do with”.


The game is based on fair play. It leaves some game situations entirely in the players’ hands, and they will be as good as you (in your House) make them for each other.
Celohra is a scored activity and you can win small prizes in it. Scoring is mainly about your positive contribution to your House, being visible in your team and in Celohra as such, and how much you get involved in the game overall.


## FAQ

### Why don’t we play as the Atreides and the Harkonnens?

Given how well known these Houses are and the reputation they have, Celohra players would have too different conditions when playing for each House, and the game would be unbalanced for them. Besides, bearing such a name could be too constraining for the players. That is why we decided to give a chance to some of the lesser-known Houses and to let the players who sign up for Celohra before GameCon shape the image of their House considerably.


### What will the game be like this year?

Spice harvesters will be built and upgraded. Ornithopters and carryalls will protect them from the worms. The House guard will protect your spice from the other Houses, or perhaps it will rather try to get hold of some.
Military strategy is not your thing? Are you drawn more to the teachings of the Bene Gesserit? Or do you wish to shine at mathematics at last and become a Mentat or a Navigator? These and other specialisations will be available once you join the side of one of the Houses, which can pay for promising students’ education at renowned schools.

Formally, the game would probably fall among semi-cooperative (economic) strategy games. Play within your chosen House is (should be) strongly cooperative, but you will certainly want to defeat the other House, or at least lower its chances of winning.


### How do I start playing?

- The “Thursday evening” way: On Thursday evening there is a group activity for members of the Houses and for players who would like to join one of the Houses. The best option if you don’t manage to join earlier. The record of Thursday’s presentation of the Houses will appear “here” later.
- The “I want to figure it out myself” way: Find one of the <span style="color:green">green</span> stations. Most of them should point you towards choosing a House.
- The “Quick and efficient” way: Find one of the players who are already playing. They usually know how the game works and can get newcomers for their House into the game “quickly and efficiently”. Beware! By choosing the player you ask for help, you are probably directly influencing your future House.


### How do I get involved in the game even before GameCon?

Experienced players already suspect that before GameCon itself a challenge is usually announced; completing it lets you get involved in the game even before GameCon and gain a small in-game advantage to start with.
What have we prepared for you this year? This time we will not prescribe _WHAT_ you are to do. It is entirely up to you whether you send an artistic photograph, make a piece of jewellery, shoot a film or come up with a new exercise routine.
What matters, though, is that your work must contain spice, sand, the colour blue and at most three drops of water (more is better, of course, but wasting water is strictly forbidden).
Players who get involved in the game before GameCon may get the chance to obtain “the right” blood for their character and need not “merely” serve the House.

Send a presentation of your work **by 30 June 2022** to <celohra@gamecon.cz>. The message must contain your first name, surname and GameCon ID (the variable symbol from your finances).
By sending the e-mail you agree that your work may be published on GameCon’s website or Facebook. You can also send confused (and not so confused) questions about Celohra to the same e-mail address.


---
<ol>
<li id="fn:footnote">may change slightly before GameCon starts</li>
</ol>
MD,
];

$preklady['celohra/2023-draci'] = [
    'otiskCeskeho' => 'e8e87d3d8bc76d1c81d0b510f2799d343499cb5c0b293986b4597f2670b44194',
    'obsahEn'      => <<<'MD'
# Celohra

## What is Celohra?

Celohra, the festival-wide game, is the one game that never gets old. Every year it is written for the current GameCon theme and has a new story and new game mechanics. It is an ideal leisure activity for the moments when you are not at any of the main lines’ programme. You can start playing at any time. Play while there is time – next year something brand new will be waiting for you again.

Want to play Celohra right now? No problem, visit our online station [The Leaky Barrel Lair](/celohra/sluj-u-deraveho-sudu).

## This year’s theme

We believe you will find plenty of activities at GameCon that let you fight dragons. But what does such a game look like from the dragons’ point of view?

Hatch from an egg, gobble up a few sheep and carry the gold off to your cave. A dragon’s life sounds tempting. Until the first encounter with someone who would like to sell its claws or tail at the nearest market. 

In their spare moments a small group of dragons can have a look around their cave. Mostly they will meet dwarves, elves, barbarians or other heroes there, who can liven up a menu otherwise full of sheep.

## General rules of Celohra

* Celohra starts on Thursday after the opening ceremony and ends on Sunday at 10:00.
* You can visit the Celohra stations and complete the tasks there on your own or
  in a group (the size of the group is limited; the limit differs depending on
  the adventure chosen).
* You can start the game at any [__<span style="color:green">green</span>__](/soubory/obsah/celohra/stanoviste-vejce.pdf)  station.
* No player may come back to the same station **within half an
  hour**.

The game is based on fair play. It leaves some game situations entirely in
the players’ hands, and they will be as good as you (in your group) make them
for each other. Celohra is a scored activity and you can win small prizes in it.
Scoring is mainly about your positive contribution to your group, being visible in
your team and in Celohra as such, and how much you get involved in the game overall.

For playing Celohra we recommend using a nickname that is unique if possible (it need
not, however, be the same as the nickname you normally use at GameCon). The
Celohra organisers will track your progress through the game by this nickname.

The goal of Celohra is to collect *renown and respect*. Every dragon wishes to be so
renowned that all heroes tremble at the mere mention of its name; and
every dragon wants to be respected among its fellow dragons.

- The detailed rules are also available as a [pdf](/soubory/obsah/celohra/pravidla.pdf).
- For combat there is also a simplified [cheatsheet](/soubory/obsah/celohra/cheatsheet.pdf).

<div style="display:flex; justify-content:space-between;">
<object style="flex:55%" height="600em" data="/soubory/obsah/celohra/pravidla.pdf" >Rules</object>
<span style="flex:1"></span>
<object style="flex:40%" height="550em" data="/soubory/obsah/celohra/cheatsheet.pdf">Cheatsheet</object>
</div>

## FAQ

### What will the game be like this year?

This year the game is purely cooperative. All Celohra players become dragons. Completing the individual stations may be strategically advantageous in smaller groups of players.
During the game, players can improve their dragons’ basic attributes or gain new skills for them. They can then pit their strength against heroes (i.e. enemies) in one of the gamebooks.

### How do I start playing?

- The “Thursday evening” way: On Thursday evening there will be a group activity for current and would-be players. The best option if you don’t manage to join earlier.
- The “I want to figure it out myself” way: Find one of the [__<span style="color:green">green</span>__](/soubory/obsah/celohra/stanoviste-vejce.pdf) stations. Most of them should nudge you in the right direction.
- The “Quick and efficient” way: Find one of the players who are already playing. They usually know how the game works and can get newcomers into the game _quickly and efficiently_. 


Confused (and not so confused) questions about Celohra can be sent to <celohra@gamecon.cz>.

---
<ol>
<li id="fn:footnote">may change slightly before GameCon starts</li>
</ol>
<img src="https://segmentation-fault.cz/hit?action_name=CelohraPravidla" style="border:0" alt="" />
MD,
];

$preklady['celohra/2024-cyberpunk'] = [
    'otiskCeskeho' => '22b60941c60e2857379bef6c63e2d3c4164c232a69088a9a5b66270a91d2dae5',
    'obsahEn'      => <<<'MD'
# Celohra

Want to shape this year’s Celohra, the festival-wide game? Then join the game! Want to shape next year’s? Fill in our Celohra [questionnaire](https://forms.gle/VvsovQSth8BKcZcd8).

## What is Celohra?

Celohra is the one game that never gets old. Every year it is written for the current GameCon theme and has a new story and new game mechanics. It is an ideal leisure activity for the moments when you are not at any of the main lines’ programme. You can start playing at any time. Play while there is time – next year something brand new will be waiting for you again.

## This year’s theme

The year is 24 of the new calendar, and 95&nbsp;% of the world’s wealth is controlled by the Company.
Access to reasonably paid work is only for people with sufficient social credit.
The rest live in poverty and material need in designated parts of every city.
The same goes for New Pardubice; the city that &ndash; who knows why &ndash; has become your new temporary home.

## General rules of Celohra<sup>[1](/celohra#fn:footnote)</sup>

* Celohra starts on Thursday after the opening ceremony and ends on Sunday at 10:00.
* This year Celohra is a relaxing, individual activity; you can nevertheless share
  information with other players, or visit the stations in a
  group, but none of that brings any in-game advantage.
* You can start the game at any <span style="color:green">green</span> station.
* Some stations (the red ones) will only be put up during the game (depending
  on progress through the game, probably during Saturday).
* A blue station cannot be completed **within half an hour** of your last
  visit.

For playing Celohra we recommend using a nickname that is unique if possible (it need not, however, be the same as the nickname
you normally use at GameCon). The Celohra organisers will track your progress through the game by this
nickname.

The game is based on fair play. The goal of Celohra is to live and survive as one of the inhabitants of New Pardubice. Celohra is a scored activity and you can win small prizes in it.·
The main measure for comparison is how much of the storyline you complete and the number of credits you earn. Scoring also takes into account being visible in Celohra as such and how much you get involved in the game overall.

- The detailed Rules are also available as a [pdf](/soubory/obsah/celohra/2024/pravidla.pdf).

<div style="display:flex; justify-content:space-between;">
<object style="flex:100%" height="600em" data="/soubory/obsah/celohra/2024/pravidla.pdf" >Rules</object>
</div>

## FAQ

### What is the game like this year?

This year the game is a relaxing, individual activity. All Celohra players become inhabitants of New Pardubice. During the game, players can improve their abilities, which may help them on their journey.

### How do I start playing?

- The “Thursday evening” way: On Thursday evening there will be a group activity for current and would-be players. The best option if you don’t manage to join earlier.
- The “I want to figure it out myself” way: Find one of the <span style="color:green">green</span> stations. Most of them should nudge you in the right direction.
- The “Quick and efficient” way: Find one of the players who are already playing. They usually know how the game works and can get newcomers into the game _quickly and efficiently_. 

Confused (and not so confused) questions about Celohra can be sent to <celohra@gamecon.cz>.

---
<ol>
<li id="fn:footnote">may change slightly before GameCon starts</li>
</ol>
MD,
];

$preklady['celohra/2025-cestovani-casem'] = [
    'otiskCeskeho' => '14f77fd43fce6bbd8f6d158feee2f26fa39f2678634374b7f3db1fe525081e1f',
    'obsahEn'      => <<<'MD'
# Celohra

Want to shape this year’s Celohra, the festival-wide game? Then join the game! Want to shape next year’s? Fill in our Celohra [questionnaire](https://forms.gle/DPH2eNBrf2Zj2HNv5).

You will find the materials for this year’s Celohra uploaded [in this folder]( https://drive.google.com/drive/folders/1uTJaMPtvJG3HKSWjhoWZHj3W4FTZT6kh?usp=sharing).

## What is Celohra?

Celohra is the one game that never gets old! Every year it is written especially for the current GameCon theme, it has a new story and new game mechanics, and it is a great way to fill the free time in your programme, because you can jump in whenever you like. Play while there is time! 

## What is the game like this year?

The main theme of this year’s edition will be time travel. In terms of game mechanics, the game is a simple puzzle hunt for small teams, whose line-up may well change along the way.

## General rules of Celohra<sup>[1](/celohra#fn:footnote)</sup>

* Celohra starts on Thursday after the opening ceremony and ends on Sunday at 10:00.
* This year Celohra is a team activity and a slightly brainy one; you can share
  information with other players and visit the stations in a
  group. The group need not be the same the whole time.
* You can start the game at any <span style="color:green">green</span> station.

The game is based on fair play. Celohra is a scored activity and you can win small prizes in it.·
The main measure for comparison is how much of the storyline you complete and the number of *clues* you collect. Scoring also takes into account being visible in Celohra as such and how much you get involved in the game overall. In the event of a tie, the approximate time at which the clues were collected may be taken into account.

- The cipher aids are also available as a [pdf](/soubory/obsah/celohra/2025/pomucky_a5.pdf).
- The detailed Rules are also available as a [pdf](/soubory/obsah/celohra/2025/pravidla.pdf).

<div style="display:flex; justify-content:space-between;">
<object style="flex:100%" height="600em" data="/soubory/obsah/celohra/2025/pravidla.pdf" >Rules</object>
</div>

## FAQ

<!--
### What is the game like this year?

This year the game is a relaxing, individual activity. All Celohra players become inhabitants of New Pardubice. During the game, players can improve their abilities, which may help them on their journey.
-->

### How do I start playing?

- The “Thursday evening” way: On Thursday evening there will be a group activity for current and would-be players. The best option if you don’t manage to join earlier.
- The “I want to figure it out myself” way: Find one of the <span style="color:green">green</span> stations. Most of them should nudge you in the right direction.
- The “Quick and efficient” way: Find one of the players who are already playing. They usually know how the game works and can get newcomers into the game _quickly and efficiently_. 

Confused (and not so confused) questions and comments about Celohra can be sent to <celohra@gamecon.cz>.

---
<ol>
<li id="fn:footnote">may change slightly before GameCon starts.</li>
</ol>
MD,
];

$preklady['celohra/hospoda/stul-v-rohu'] = [
    'otiskCeskeho' => 'b3044210f90e2576780f8c8ab77db77646485212f644d396ca1b2885b489842f',
    'obsahEn'      => <<<'MD'
# The Tavern

## The Table in the Corner

_A couple from the table by the window squeeze onto the free bench in the corner, where another pair is already sitting, probably colleagues from work._

Dude in ripped jeans: “What do you know about that …”  
Cute brunette: “… Celohra?”  
Obvious programmer: “Do you want to play it?”  
Blond guy with a tentacle on his T-shirt: “We’d like to find out something about it.”  
Cute brunette: “How can we pick a faction?”  
Obvious programmer: “You can find the rules on the official noticeboard.”  
Dude in ripped jeans: “Well, we’ve read that. Don’t you know anything more?”  
Lad in glasses: “They say you can already join in.”  
Obvious programmer: “That’s just unfounded gossip.”  
Lad in glasses: “If you sign up in the book of faces and publish your portrait, you can get into the game right now.”  
Obvious programmer: “Don’t listen to him, he’s just trying to fool you.”  
Lad in glasses: “Hey, it’s just like I’m telling you. Of course they also have to leave a message in a secret place…”  
Obvious programmer: “Yeah, and sacrifice a goat, sure thing…”  

---

_Gossip has it that you can already join Celohra, the festival-wide game, “reserve” a place in a faction and gain a small in-game advantage for the start of the game. Until 7 July 2021 you can leave a message in the secret mailbox [celohra@gamecon.cz](mailto:celohra@gamecon.cz?subject=Foto%20pro%20Celohru&body=Jm%C3%A9no%20a%20p%C5%99%C3%ADjmen%C3%AD%3A%0AVariabiln%C3%AD%20symbol%3A%0AZam%C3%BD%C5%A1len%C3%A1%20frakce%3A%0A%0AFotografie%20v%20kost%C3%BDmu%20p%C5%99ilo%C5%BEena%20v%20p%C5%99%C3%ADloze.). The message must contain the first name, surname and GameCon variable symbol of the participant and a photograph of them in costume which makes it clear which game faction (cultists or investigators) they want to join. By sending the photograph you agree to its publication on social media. No goat needs to be harmed in order to take part in Celohra. Any questions are handled by the secret mailbox mentioned above._

<!-- Matomo Image Tracker-->
<img src="https://pw.gamecon.cz/matomo.php?idsite=1&rec=1&action_name=CelohraInformace" style="border:0" alt="" />
<img src="https://segmentation-fault.cz/hit?action_name=CelohraInformace" style="border:0" alt="" />
<!-- End Matomo -->

[Sit somewhere else…](/celohra/hospoda)
MD,
];

$preklady['celohra/sluj-u-deraveho-sudu'] = [
    'otiskCeskeho' => 'ab5b79434be4f4b7ef3d346d96b6be194a3b8eeb7fcbab8d7023566d6f4f511b',
    'obsahEn'      => <<<'MD'
# The Leaky Barrel Lair

Celohra, the festival-wide game, is already over at GameCon, but this time you can also play it from the comfort of your home.

- The detailed rules are available as a [pdf](/soubory/obsah/celohra/2023/pravidla.pdf).
- For combat there is also a simplified [cheatsheet](/soubory/obsah/celohra/2023/cheatsheet.pdf).
- To play you will need a [dragon diary](/soubory/obsah/celohra/2023/dracidenik.pdf).
- You can hand in your play records through the [form](https://forms.gle/6tBfQWuD5gCUW3kq5).
- The dragons’ [phenotypes](/soubory/obsah/celohra/2023/draci.pdf) were available at the station [A Meeting with the Fate](/soubory/obsah/celohra/2023/stanoviste/schuzka-se-sudickou.pdf).
- Dragon [abilities](/soubory/obsah/celohra/2023/schopnosti.pdf) could be gained at the station [Better than Ever](/soubory/obsah/celohra/2023/stanoviste/lepsi-nez-kdy-driv.pdf).

### List of stations

- [<span style="color:green">The Egg</span>](/soubory/obsah/celohra/2023/stanoviste/vejce.pdf)
- [The Great Mountain Ridge](/soubory/obsah/celohra/2023/stanoviste/velky-horsky-hrbet.pdf)
- [The Cliff at the End of the World](/soubory/obsah/celohra/2023/stanoviste/skalni-utes-na-konci-sveta.pdf)
- [The Mountain at the Other End of the World](/soubory/obsah/celohra/2023/stanoviste/hora-na-druhem-konci-sveta.pdf)
- [The Entrance to the Cave with a Heap of Gold](/soubory/obsah/celohra/2023/stanoviste/vchod-do-jeskyne.pdf)
- [The Stalactite at the Back](/soubory/obsah/celohra/2023/stanoviste/krapnik-vzadu.pdf)
- [Better than Ever](/soubory/obsah/celohra/2023/stanoviste/lepsi-nez-kdy-driv.pdf)
- [A Meeting with the Fate](/soubory/obsah/celohra/2023/stanoviste/schuzka-se-sudickou.pdf)
- [The Meadow](/soubory/obsah/celohra/2023/stanoviste/louka.pdf)
- [The Sheepfold](/soubory/obsah/celohra/2023/stanoviste/ovcin.pdf)
- [The Cowshed](/soubory/obsah/celohra/2023/stanoviste/kravin.pdf)
- [The Dung Heap](/soubory/obsah/celohra/2023/stanoviste/hromada-hnoje.pdf)
- [The Leaky Barrel Lair](/celohra/sluj-u-deraveho-sudu)

### List of adventures at the Great Mountain Ridge

- [Alharam](/soubory/obsah/celohra/2023/books/alharam.pdf)
- [The Maze of Death](/soubory/obsah/celohra/2023/books/bludiste-smrti.pdf)
- [Defend the Treasure](/soubory/obsah/celohra/2023/books/brante-poklad.pdf)
- [The Training Cave](/soubory/obsah/celohra/2023/books/cvicna-jeskyne.pdf)
- [The Elven Manor](/soubory/obsah/celohra/2023/books/elfi-zamecek.pdf)
- [The HUNT](/soubory/obsah/celohra/2023/books/lov.pdf)
- [My First Cave](/soubory/obsah/celohra/2023/books/moje-prvni-jeskyne.pdf)
- [A Raid on the Village](/soubory/obsah/celohra/2023/books/najezd-na-vesnici.pdf)
- [On the Trail](/soubory/obsah/celohra/2023/books/na-stope.pdf)
- [The Dangerous Crossroads](/soubory/obsah/celohra/2023/books/nebezpecna-krizovatka.pdf)
- [Someone Is Watching Us](/soubory/obsah/celohra/2023/books/nekdo-nas-sleduje.pdf)
- [The Princess Is in Another Castle](/soubory/obsah/celohra/2023/books/princezna-je-v-jinem-hradu.pdf)
- [The Old Dwarven Fortress](/soubory/obsah/celohra/2023/books/stara-trpaslici-pevnost.pdf)
- [The Village in the Valley](/soubory/obsah/celohra/2023/books/vesnice-v-udoli.pdf)
- [There’s a Dragon Just Outside the Village](/soubory/obsah/celohra/2023/books/za-humny-je-drak.pdf)
- [The Castle in the Clouds](/soubory/obsah/celohra/2023/books/zamek-v-oblacich.pdf)
MD,
];

$preklady['o-workshopech-na-gc'] = [
    'otiskCeskeho' => 'e97e3696c57c9e30a5747a7f2e459c78c6817c5578693ba2e07e48a90a1d8ad2',
    'obsahEn'      => <<<'MD'
#About talks and workshops

This year, the talks and workshops at GameCon are joined into shared blocks, each built around one theme. You can of course attend them individually too, but the idea is that within each block they form a complete whole that gives you as much as possible.

The blocks are designed to give you the best possible insight into things and so that you always take something away from them – be it a skill, some knowledge, or straight away material and ideas for your own games. 

You can look forward to the themes of board games, roleplaying, building stories and many more and, as always, to meeting interesting creators.
MD,
];

foreach ($preklady as $url => $preklad) {
    $urlSql  = "'" . $this->connection->real_escape_string($url) . "'";
    $stranka = $this->q(<<<SQL
SELECT id_stranky, obsah, obsah_en FROM stranky WHERE url_stranky = {$urlSql}
SQL,
    )->fetch_assoc();
    if (!$stranka || trim((string)$stranka['obsah_en']) !== '') {
        continue;
    }

    $idStranky  = (int)$stranka['id_stranky'];
    $obsahEnSql = "'" . $this->connection->real_escape_string($preklad['obsahEn']) . "'";
    $this->q(<<<SQL
UPDATE stranky SET obsah_en = {$obsahEnSql} WHERE id_stranky = {$idStranky}
SQL,
    );

    if ($otiskBezEmailu((string)$stranka['obsah']) !== $preklad['otiskCeskeho']) {
        continue;
    }
    // the same as Gamecon\Web\StavPrekladuStranek::otisk()
    $otisk = hash('sha256', $normalizuj((string)$stranka['obsah']));
    $this->q(<<<SQL
INSERT IGNORE INTO stranky_stav_prekladu (id_stranky, otisk_ceskeho_obsahu)
VALUES ({$idStranky}, '{$otisk}')
SQL,
    );
}
