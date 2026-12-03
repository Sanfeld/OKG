<?php

declare(strict_types=1);

/**
 * Nuclear creatures: forest creatures from a nuclear plant.
 *
 * Installing the module adds them to the creature table, where the Creature
 * Editor edits them like any other:
 *  - two for every fighting level, 1 to 16, with that level's standard
 *    strength (category "Nuclear");
 *  - "any level" creatures (category "Any level", not in the forest by
 *    themselves). When the forest has picked a creature, this module
 *    sometimes gives it the name, weapon and messages of one of them and
 *    keeps its strength, so they turn up at every level.
 *
 * Any creature you give the category "Any level" in the Creature Editor
 * becomes one of these wanderers too (leave "In forest" off).
 *
 * Uninstalling removes the ones nobody has edited since (the editor makes
 * whoever saves a creature its author).
 */

use Lotgd\MySQL\Database;
use Lotgd\Util\ScriptName;

const NUCLEARCREATURES_AUTHOR = 'Nuclear pack';
const NUCLEARCREATURES_ANY = 'Any level';

function nuclearcreatures_getmoduleinfo(): array
{
    return [
        'name' => 'Nuclear creatures',
        'version' => '1.0',
        'author' => 'Sanfeld',
        'category' => 'Forest',
        'download' => '',
        'settings' => [
            'Nuclear creatures,title',
            'chance' => 'Chance in % that a forest creature is replaced by an "Any level" one,range,0,100,1|10',
        ],
    ];
}

/** Standard strength per level: [hp, attack, defense, exp, gold] (as the game's own creatures). */
function nuclearcreatures_stats(int $level): array
{
    $table = [
        1 => [10, 1, 1, 14, 36], 2 => [21, 3, 3, 24, 97], 3 => [32, 5, 4, 34, 148], 4 => [43, 7, 6, 45, 162],
        5 => [53, 9, 7, 55, 198], 6 => [64, 11, 8, 66, 234], 7 => [74, 13, 10, 77, 268], 8 => [84, 15, 11, 89, 302],
        9 => [94, 17, 13, 101, 336], 10 => [105, 19, 14, 114, 369], 11 => [115, 21, 15, 127, 402], 12 => [125, 23, 17, 141, 435],
        13 => [135, 25, 18, 156, 467], 14 => [145, 27, 20, 172, 499], 15 => [155, 29, 21, 189, 531], 16 => [166, 31, 22, 207, 563],
    ];
    return $table[$level] ?? $table[1];
}

/**
 * The creatures: level => [[name, weapon, when it dies, when it kills you], ...].
 * Level 0 = any level.
 */
function nuclearcreatures_list(): array
{
    return [
        1 => [
            ['Tritium Glowmoth', 'Faint green glow', 'It flutters to the ground, glowing slightly less than before.', 'You were beaten by a moth. A glowing one, but still a moth.'],
            ['Lost Summer Intern', 'Yellow visitor helmet', 'The intern wanders off to find coffee and an adult.', 'The intern files an incident report about you. In triplicate.'],
        ],
        2 => [
            ['Stray Dosimeter', 'Relentless beeping', 'The beeping stops. Blessed, blessed silence.', 'Beep. Beep. Beeeeeeeeeep.'],
            ['Radioactive Squirrel', 'Glowing acorns', 'It drops its stash. Those acorns are best left where they fell.', 'Squirrels have been planning this for centuries.'],
        ],
        3 => [
            ['Paperwork Golem', 'Form 27-B in triplicate', 'It collapses into a pile of forms. Someone will have to file them.', 'You have been stamped DENIED.'],
            ['Contamination Sniffer Dog', 'Wet nose of judgement', 'The dog sits, wags its tail and declares you clean.', 'The dog found something. It was you.'],
        ],
        4 => [
            ['Hazmat Goblin', 'Mop of decontamination', 'It peels off its suit and goes home for the day.', 'You have been thoroughly decontaminated. Of your life.'],
            ['Shift Handover Ghost', 'Incomplete logbook', 'It fades away, still muttering "it was like that when I got here".', 'Nobody wrote down what happened to you.'],
        ],
        5 => [
            ['Feral Exclusion Zone Boar', 'Tusks of the Red Forest', 'The boar trots back into the zone, where it has lived happily since 1986.', 'The boar has been undisturbed for decades and intends to stay that way.'],
            ['Overzealous Safety Inspector', 'Clipboard of doom', 'The inspector notes "satisfactory" and leaves, visibly disappointed.', 'Finding: one adventurer, not compliant. Corrective action: none needed.'],
        ],
        6 => [
            ['Cooling Tower Gargoyle', 'Billowing steam', 'It crumbles into wet concrete and drifts away as a small cloud.', 'You vanish into the steam, which everyone mistakes for smoke.'],
            ['Rogue Forklift', 'Pallet of lead bricks', 'The forklift beeps three times and reverses into a wall.', 'Flattened by a pallet of shielding. Very well shielded, though.'],
        ],
        7 => [
            ['Xenon Wisp', 'Neutron hunger', 'The wisp decays with a sigh. It had a half-life of nine hours anyway.', 'The wisp swallowed every neutron you had. And then you.'],
            ['Spent Fuel Pool Serpent', 'Eerie blue glow', 'It sinks back to the bottom of the pool, glowing a calm, beautiful blue.', 'You admired the blue glow from far too close.'],
        ],
        8 => [
            ['Stuck Relief Valve Imp', 'Lying indicator lamp', 'Its lamp says CLOSED. For once, it is telling the truth.', 'The lamp said everything was fine. The lamp was wrong.'],
            ['Steam Generator Wyrm', 'Scalding breath', 'The wyrm hisses out its last breath of superheated steam.', 'You are now lightly poached.'],
        ],
        9 => [
            ['Graphite Golem', 'Smouldering fists', 'The golem cools down into an ordinary, harmless pile of carbon.', 'The golem was hotter than you, in every sense.'],
            ['Containment Breach Slime', 'Creeping ooze', 'You mop up the slime. The waste department sends a thank-you card.', 'The slime has breached your containment.'],
        ],
        10 => [
            ['Rogue Control Rod', 'Graphite tip', 'The rod slides back into place, exactly where it should have been all along.', 'It was supposed to stop things. It started them instead.'],
            ['Mineral Wool Elemental', 'Choking fibres', 'It falls apart into fluffy grey tufts. You will find bits in your armour for weeks.', 'You have been insulated. Permanently.'],
        ],
        11 => [
            ['Hydrogen Bubble Djinn', 'Sudden ignition', 'The djinn pops harmlessly. There was no oxygen in it after all.', 'BOOM. Somebody should have vented earlier.'],
            ['Fallout Wraith', 'Invisible dust', 'The wraith settles quietly on the ground. Best not to stand there.', 'You never saw it coming. Nobody ever does.'],
        ],
        12 => [
            ['Positive Void Coefficient', 'Runaway feedback', 'The more you hit it, the weaker it got. Finally, some negative feedback.', 'The more it hurt you, the stronger it got. Physics can be cruel.'],
            ['Station Blackout Shade', 'Darkness and silence', 'The lights flicker back on. The shade was afraid of the backup diesels.', 'Every light goes out, and the cooling pumps go quiet. So do you.'],
        ],
        13 => [
            ['Cherenkov Wraith', 'Blinding blue glare', 'The blue light fades and the water goes dark and quiet.', 'The last thing you see is the most beautiful blue in the world.'],
            ['Decay Heat Salamander', 'Heat that never stops', 'Even dead, it is still warm. It will be for years.', 'You switched it off. It kept on burning anyway.'],
        ],
        14 => [
            ['Red Forest Treant', 'Rust-coloured branches', 'The treant creaks and falls among the pines that turned red in 1986.', 'The forest has had a long time to think about revenge.'],
            ['Corium Golem', 'Molten core', 'It slumps into a lumpy, harmless-looking puddle. Do not touch it.', 'It melted through the floor, the basement and you.'],
        ],
        15 => [
            ['Prompt Critical Hydra', 'Chain reaction', 'You cut off the last head before it could multiply again.', 'For every head you cut off, two more grew. Exponentially.'],
            ['Sarcophagus Colossus', 'Ten thousand tonnes of concrete', 'The colossus settles down and agrees to stay put for another hundred years.', 'You have been entombed. At least you are well shielded.'],
        ],
        16 => [
            ['The Elephant\'s Foot', 'Unblinking stare', 'It does not die. It just sits there, cooling, and lets you walk away. This time.', 'You looked at it for too long.'],
            ['Demon Core Specter', 'Blue flash and a screwdriver', 'The two halves drift apart and the specter goes quiet.', 'The screwdriver slipped.'],
        ],
        0 => [
            ['Radiation Protection Officer', 'Frisker probe', 'The red helmet waves you through: "Clean. Next!"', 'You failed the frisk. You will be going nowhere for a while.'],
            ['Quality Assurance Auditor', 'Nonconformance report', 'The auditor closes the finding and wishes you a nice day.', 'Your existence has been logged as a nonconformance.'],
            ['Reluctant Backup Diesel', 'Clouds of black smoke', 'It finally starts, coughs once, and dies again. Typical.', 'It started on the first try. Nobody saw that coming, least of all you.'],
            ['Decommissioning Robot', 'Diamond wire saw', 'The robot packs your remains into a waste container, labels it and wanders off.', 'You have been cut into convenient pieces for disposal.'],
            ['Waste Barrel Mimic', 'Rattling yellow trefoil', 'The barrel goes back to being an ordinary barrel. Probably.', 'Never open a barrel with that symbol on it.'],
            ['Stray Neutron', 'Unexpected collision', 'It is absorbed by a passing piece of boron and is never seen again.', 'One little neutron. That is all it ever takes.'],
            ['Surprise Regulator Visit', 'Unannounced inspection', 'The regulator leaves satisfied, which has never happened before.', 'Your licence to adventure has been suspended.'],
            ['Root Cause Analyst', 'The five whys', 'You answered all five whys. The analyst respects you now.', 'Why are you dead? Why? Why? Why? Why?'],
        ],
    ];
}

function nuclearcreatures_install(): bool
{
    module_addhook('creatureencounter');
    $table = Database::prefix('creatures');
    foreach (nuclearcreatures_list() as $level => $creatures) {
        foreach ($creatures as [$name, $weapon, $lose, $win]) {
            $exists = Database::fetchAssoc(Database::query("SELECT creatureid FROM $table WHERE creaturename='" . Database::escape($name) . "' LIMIT 1"));
            if ($exists) {
                continue;
            }
            $any = $level === 0;
            [$hp, $att, $def, $exp, $gold] = nuclearcreatures_stats($any ? 1 : $level);
            Database::query("INSERT INTO $table (creaturename, creaturecategory, creaturelevel, creatureweapon, creaturelose, creaturewin,"
                . " creaturegold, creatureexp, oldcreatureexp, creaturehealth, creatureattack, creaturedefense, creatureaiscript, createdby, forest, graveyard) VALUES ("
                . "'" . Database::escape($name) . "', '" . ($any ? NUCLEARCREATURES_ANY : 'Nuclear') . "', " . ($any ? 1 : $level) . ", "
                . "'" . Database::escape($weapon) . "', '" . Database::escape($lose) . "', '" . Database::escape($win) . "', "
                . "$gold, $exp, $exp, $hp, $att, $def, '', '" . NUCLEARCREATURES_AUTHOR . "', " . ($any ? 0 : 1) . ", 0)");
        }
    }
    return true;
}

function nuclearcreatures_uninstall(): bool
{
    Database::query("DELETE FROM " . Database::prefix('creatures') . " WHERE createdby='" . NUCLEARCREATURES_AUTHOR . "'");
    return true;
}

function nuclearcreatures_dohook(string $hookname, array $args): array
{
    if ($hookname !== 'creatureencounter' || ScriptName::current() !== 'forest') {
        return $args;
    }
    $chance = (int) get_module_setting('chance');
    if ($chance <= 0 || mt_rand(1, 100) > $chance) {
        return $args;
    }
    $row = Database::fetchAssoc(Database::query(
        "SELECT creaturename, creatureweapon, creaturewin, creaturelose FROM " . Database::prefix('creatures')
        . " WHERE creaturecategory='" . NUCLEARCREATURES_ANY . "' ORDER BY RAND() LIMIT 1"
    ));
    if (!$row) {
        return $args;
    }
    // A new face on the creature the forest picked; its strength stays.
    foreach (['creaturename', 'creatureweapon', 'creaturewin', 'creaturelose'] as $field) {
        $args[$field] = $row[$field];
    }
    return $args;
}
