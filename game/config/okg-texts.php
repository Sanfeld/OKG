<?php

declare(strict_types=1);

/**
 * OKG: whole texts replaced wherever the game shows them (through the
 * translator). The key must match the original text exactly, colour codes,
 * double spaces and %s included; the replacement keeps the same %s.
 * Word swaps (config/okg-words.php) still run afterwards.
 */

return [
    // ---- Choosing a job (instead of a race) ----
    "Where do you recall growing up?`n`n" => "You are a new hire at OKG. Which job did you sign on for?`n`n",
    "A little history about yourself" => "Your work at OKG",
    "What do you recall doing as a child?`n`n" => "What are you best at on the job?`n`n",

    // ---- The home page ----
    "`cWelcome to Legend of the Green Dragon, a browser based role playing game, based on Seth Able's Legend of the Red Dragon.`n"
        => "`cWelcome to The Dismantling of OKG: the game about taking apart the reactors O1 and O2 at OKG, piece by piece. Survey it, cut it, sort it into the right box, and stay under your dose.`n",
    "`QThe newest resident of the realm is: `&%s`0`n`n" => "`QThe newest member of the crew is: `&%s`0`n`n",
    "Enter your name and password to enter the realm.`n" => "Badge in with your name and password.`n",
    "`@The most recent hero of the realm is: `&%s`0`n`n" => "`@The last one to finish the O3 outage: `&%s`0`n`n",

    // ---- Simpevarp, the village by the plant (cities module, capital) ----
    "`Q`b`c%s, the Capital City`b`cAll around you, the people of the city of %s move about their business.  No one seems to pay much attention to you as they all seem absorbed in their own lives and problems.  Along various streets you see many different types of shops, each with a sign out front proclaiming the business done therein.  Off to one side, you see a very curious looking rock which attracts your eye with its strange shape and color.  People are constantly entering and leaving via the city gates to a variety of destinations.`n"
        => "`Q`b`c%s, the Village by the Plant`b`cSimpevarp was a fishing village once. Then the power company bought it, and %s became the place where the plant's people park, eat and change clothes. Red wooden houses line the road down to the harbour, where M/S Sigrid lies at the quay. Beyond the fence the three reactor buildings rise over the pines: O1 and O2, being taken apart piece by piece, and O3, still humming. Crews in dark blue helmets come and go through the gate at every shift change.`n",
    "%s, the Capital City" => "%s, the Village by the Plant",
    // The plain village text (when the cities module is off).
    "`@`c`b%s Square`b`cThe village of %s hustles and bustles.  No one really notices that you're standing there.  You see various shops and businesses along main street.  There is a curious looking rock to one side.  On every side the village is surrounded by deep dark forest.`n`n"
        => "`@`c`b%s, the Village by the Plant`b`cSimpevarp was a fishing village once. Then the power company bought it, and %s became the place where the plant's people park, eat and change clothes. Red wooden houses line the road down to the harbour. Beyond the fence the three reactor buildings rise over the pines: O1 and O2, being taken apart piece by piece, and O3, still humming. Crews in dark blue helmets come and go through the gate at every shift change.`n`n",
    "%s Square" => "%s, the Village by the Plant",
    "`n`%`@Nearby some villagers talk:`n" => "`n`%`@Nearby some colleagues talk:`n",

    // ---- M/S Sigrid (travel between the towns) ----
    "`%Travelling the world can be a dangerous occupation."
        => "`%The only way between the towns is M/S Sigrid, the ship that usually carries spent fuel to Clab and takes passengers when there is room.",
    "Although other villages might offer things not found in your current one, getting from village to village is no easy task, and might subject you to various dangerous creatures or brigands."
        => "Oskarshamn, Figeholm and Äspö each have things you won't find in Simpevarp, but the Kalmar Strait can be rough, and you never quite know what else is down in the hold.",
    "Be sure you're willing to take on the adventure before you set out, as not everyone arrives at their destination intact."
        => "Not everyone arrives in the same condition they left in.",
    "Also, pay attention to the signs, some roads are safer than others.`n"
        => "Check the weather before you buy a ticket: some crossings are calmer than others.`n",
    "`nYou don't feel as if you could face the prospect of walking to another city today, it's far too exhausting.`n"
        => "`nYou can't face another crossing today; you're seasick just thinking about it.`n",
    "You set off running through the forest at a breakneck pace heading back the way you came.`n`n"
        => "You run back along the deck and down the gangway the way you came.`n`n",
    "After running for what seems like hours, you finally arrive back at %s."
        => "After what feels like hours, you are back on the quay at %s.",
    "Travel" => "M/S Sigrid",

    // ---- The nuclear waste fund (bank) ----
    "`6As you approach the pair of impressive carved rock crystal doors, they part to allow you entrance into the bank."
        => "`6The glass doors of the Nuclear Waste Fund slide open. Every kilowatt-hour a Swedish reactor ever sold put a little money in here, to pay for taking the plants apart and putting the waste in the rock.",
    "You find yourself standing in a room of exquisitely vaulted ceilings of carved stone."
        => "The office is quiet, carpeted and very Swedish: birch furniture, a potted plant, and a framed drawing of the repository at Forsmark.",
    "Light filters through tall windows in shafts of soft radiance."
        => "Somewhere a printer is printing something important.",
    "About you, clerks are bustling back and forth."
        => "Fund officers move unhurriedly between the desks.",
    "The sounds of gold being counted can be heard, though the treasure is nowhere to be seen.`n`n"
        => "The money is invested to last a hundred thousand years, though none of it is anywhere to be seen.`n`n",
    "You walk up to a counter of jet black marble.`n`n"
        => "You walk up to a counter of pale birch.`n`n",
    "`@Elessa`6, a petite woman in an immaculately tailored business dress, greets you from behind reading spectacles with polished silver frames.`n`n"
        => "`@Elessa`6, a fund officer in a neat grey cardigan, looks up at you over her reading glasses.`n`n",

    // ---- The simulator at Simpevarp (training) ----
    "The sound of conflict surrounds you.  The clang of weapons in grisly battle inspires your warrior heart. "
        => "The simulator hall is dark apart from the glow of a full-size copy of a control room. Alarms you hope never to hear for real go off one after another, while the instructors watch from behind the glass. ",

    // ---- Clab, where the dead cool off (graveyard) ----
    "Your spirit wanders into a lonely graveyard, overgrown with sickly weeds which seem to grab at your spirit as you float past them."
        => "Your spirit drifts down a long tunnel into the rock beneath Simpevarp, into Clab, where the spent fuel from every Swedish reactor waits in deep pools.",
    "Around you are the remains of many broken tombstones, some lying on their faces, some shattered to pieces."
        => "Thirty metres down, the water glows a faint blue, and rack after rack of fuel rests below the surface, cooling off for the next few decades.",
    "You can almost hear the wails of the souls trapped within each plot lamenting their fates.`n`n"
        => "You can hear the hum of the pumps that keep it all cool, and the sighs of everyone else who is cooling off down here.`n`n",
    "In the center of the graveyard is an ancient looking mausoleum which has been worn by the effects of untold years."
        => "At the end of the pool hall is the control room, its long windows looking out over the water.",
    "A sinister looking gargoyle adorns the apex of its roof; its eyes seem to follow  you, and its mouth gapes with sharp stone teeth."
        => "A camera on the ceiling follows you as you float past; its red light never blinks.",
    "The plaque above the door reads `\$%s`), Overlord of Death`)."
        => "The sign on the control room door reads `\$%s`), Keeper of the Pools`).",
    "You enter the mausoleum and find yourself in a cold, stark marble chamber."
        => "You enter the control room: cold, quiet, and lit only by its screens.",
    "The air around you carries the chill of death itself."
        => "The air carries the chill of the pools below.",
    "`\$You walk among the dead now, you are a shade. "
        => "`\$You are in Clab now, cooling off with the spent fuel. ",
    "Everywhere around you are the souls of those who have fallen in battle, in old age, and in grievous accidents. "
        => "All around you are the shades of others who came to grief in O1: in the drywell, in the pump rooms, in the reactor hall. ",
    "Each bears telltale signs of the means by which they met their end.`n`n"
        => "Each one's dosimeter still shows how it happened.`n`n",
    "Their souls whisper their torments, haunting your mind with their despair:`n"
        => "They whisper about their last shift:`n",
    "`nA sepulchral voice intones, \"`QIt is now %s in the world above.`\$\"`n`n"
        => "`nA voice on the PA system announces, \"`QIt is now %s on the surface.`\$\"`n`n",

    // ---- The O3 outage, the final boss (the green dragon) ----
    "`\$You approach the blackened entrance of a cave deep in the forest, though the trees are scorched to stumps for a hundred yards all around."
        => "`\$You come to the gate of O3, the one reactor at OKG still running and the biggest boiling-water reactor in the world. This year's annual outage has begun.",
    "A thin tendril of smoke escapes the roof of the cave's entrance, and is whisked away by a suddenly cold and brisk wind."
        => "The turbine hall roars with scaffolding going up, crane horns, and a thousand contractors who all need to be somewhere else at the same time.",
    "The mouth of the cave lies up a dozen feet from the forest floor, set in the side of a cliff, with debris making a conical ramp to the opening."
        => "The outage schedule is taped to the gate: thousands of jobs, every one of them late before it started.",
    "Stalactites and stalagmites near the entrance trigger your imagination to inspire thoughts that the opening is really the mouth of a great leech.`n`n"
        => "Somewhere inside, the outage itself is waiting for you: a beast made of work orders, permits and coffee.`n`n",
    "You cautiously approach the entrance of the cave, and as you do, you hear, or perhaps feel a deep rumble that lasts thirty seconds or so, before silencing to a breeze of sulfur-air which wafts out of the cave."
        => "You badge in, and as you do you feel, more than hear, the deep rumble of the plant breathing.",
    "The sound starts again, and stops again in a regular rhythm.`n`n"
        => "It stops, and starts again, in the rhythm of the shift changes.`n`n",
    "You clamber up the debris pile leading to the mouth of the cave, your feet crunching on the apparent remains of previous heroes, or perhaps hors d'oeuvres.`n`n"
        => "You step over cable drums and tool carts left behind by the crews who tried before you.`n`n",
    "Every instinct in your body wants to run, and run quickly, back to the warm inn, and the even warmer %s`\$."
        => "Every instinct in your body wants to go back to Simpevarp, to the warm inn and the even warmer %s`\$.",
    "Enter the cave" => "Badge in at O3",
    "Run away like a baby" => "Go home and call in sick",
    "`\$Fighting down every urge to flee, you cautiously enter the cave entrance, intent on catching the great green dragon sleeping, so that you might slay it with a minimum of pain."
        => "`\$Fighting down every urge to call in sick, you walk into O3's reactor building, hoping to catch the outage on a quiet day.",
    "Sadly, this is not to be the case, for as you round a corner within the cave you discover the great beast sitting on its haunches on a huge pile of gold, picking its teeth with a rib."
        => "There are no quiet days in an outage. Round the corner it rises before you: a thousand open work orders, a schedule three weeks behind and a mountain of permits, picking its teeth with a torque wrench.",

    // ---- The Coffee Machine (gypsy.php): the phone down to Clab ----
    "Gypsy Seer's tent" => "The Coffee Machine",
    "`5You duck into a gypsy tent like many you have seen throughout the realm."
        => "`5You join the queue at the coffee machine in the break room, the same kind that stands in every break room at OKG.",
    "All of them promise to let you talk with the deceased, and most of them surprisingly seem to work."
        => "It makes three kinds of coffee, and all three taste like the inside of a filter housing.",
    "There are also rumors that the gypsy have the power to speak over distances other than just those of the afterlife."
        => "Next to it hangs an old grey phone with a direct line down to Clab, 30 metres down, where the ones who did not make it sit and wait for the next day.",
    "In typical gypsy style, the old woman sitting behind a somewhat smudgy crystal ball informs you that the dead only speak with the paying."
        => "Since the last reorganisation, the coffee machine and the phone share a coin slot, and it only takes tiger saw blades.",
    "\"`!For you, %s, the price is a trifling `^%s`! gold.`5\", she rasps."
        => "A note taped over the slot says: \"`!For you, %s: `^%s`! gold a call. No refunds.`5\"",
    "my pretty" => "colleague",
    "my handsome" => "colleague",
    "Seance" => "The phone",
    "Pay to talk to the dead (%s gold)" => "Call Clab (%s gold)",
    "`5You offer the old gypsy woman your `^%s`5 gold for your gen-u-wine say-ance, however she informs you that the dead may be dead, but they ain't cheap."
        => "`5You feed your last `^%s`5 gold into the slot. The machine thinks about it, spits them back out and pours you a cup of hot water. The dead may be dead, but the line down to Clab ain't cheap.",
    "In a deep trance, you talk with the shades" => "On the phone to Clab",
    "`5While in a deep trance, you are able to talk with the dead:`n"
        => "`5Over a crackling line, past the hum of the coffee machine, you can hear the ones down in Clab:`n",
    "Snap out of your trance" => "Hang up",
];
