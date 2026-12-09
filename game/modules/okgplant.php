<?php

declare(strict_types=1);

/**
 * OKG plant: the fighting area is the decommissioned reactor O1.
 *
 *  - Rooms: every level works in a part of O1, from the admin building at
 *    level 1 to the reactor pressure vessel at level 15. The O1 page says
 *    where you are working today.
 *  - Components: installing the module adds plant systems and components as
 *    creatures (category "O1 system", three per level) and takes the game's
 *    fantasy creatures out of the plant (In forest: off; uninstalling puts
 *    them back). The "Nuclear" creatures stay in.
 *  - VDI: for plant systems the VDI (black helmet, the system expert) says
 *    what the system carried: seawater and test water run cold, reactor water hot.
 *  - Tools: the weapons become the crew's tools, from a screwdriver up to an
 *    oxy-acetylene torch, and the armor becomes safety equipment, from cotton
 *    gloves up to a Sundström powered mask (Mk II, Mk III ... in later tiers).
 *  - Waste classes: free class, DFA, SMA, MLA (as the Waste department
 *    sorts). After each win the pieces are sorted into a box (runmodule).
 *  - Surveys: before each fight the component is surveyed and gets a
 *    waste class (free class, DFA, SMA, MLA). Deeper rooms run hotter.
 *    Hotter pieces fight harder and pay more. The level is kept on the
 *    creature (okg_contamination) for sorting the boxes after the fight.
 */

use Lotgd\MySQL\Database;
use Lotgd\Util\ScriptName;

const OKGPLANT_CATEGORY = 'O1 system';
const OKGPLANT_AUTHOR = 'OKG plant';

function okgplant_getmoduleinfo(): array
{
    return [
        'name' => 'OKG plant (O1 rooms and surveys)',
        'version' => '1.0',
        'author' => 'Sanfeld',
        'category' => 'Forest',
        'download' => '',
        'prefs' => [
            'OKG plant,title',
            'piece' => 'The last piece cut, waiting to be sorted,viewonly|',
            'sortedright' => 'Boxes sorted right,int|0',
            'sortedwrong' => 'Boxes sent back,int|0',
        ],
        'settings' => [
            'OKG plant,title',
            'closed' => 'Village places closed for now (page names with spaces between: pavilion.php = Name Badge Printer / lodge.php = Staff Lodge / gardens.php = Smoking Shelter / stables.php = Vehicle Pool / rock.php = Veterans Bench / clan.php = Crew Rooms),text|pavilion.php lodge.php gardens.php stables.php rock.php clan.php',
            'onetown' => 'One town only: Simpevarp and no travel (off = also Oskarshamn and Figeholm and Äspö by M/S Sigrid),bool|1',
            'plantonly' => 'Only plant creatures in O1 (fantasy creatures out of the forest)?,bool|1',
            'dfa' => 'DFA (slightly contaminated): extra strength and pay in %,range,0,100,5|10',
            'sma' => 'SMA (contaminated): extra strength and pay in %,range,0,100,5|25',
            'oldweapons' => 'Original weapon names (kept so uninstalling can restore them),hidden|',
            'oldarmor' => 'Original armor names (kept so uninstalling can restore them),hidden|',
            'mla' => 'MLA (very contaminated): extra strength and pay in %,range,0,200,5|45',
        ],
    ];
}

/** The room of O1 for each level. */
function okgplant_rooms(): array
{
    return [
        1 => ['the admin building', 'Corridors of offices, empty desks and procedures nobody has revised since 2017.'],
        2 => ['the mechanical workshops', 'Workbenches, tool cages and a smell of cutting oil that never quite leaves.'],
        3 => ['the outer turbine hall', 'A vast, echoing hall. Most of the turbine is already gone; the crane rails remain.'],
        4 => ['the condenser pit', 'Down among the condensers, where seawater once cooled the steam.'],
        5 => ['the feedwater system', 'Pumps, preheaters and pipe runs that once fed water to the reactor.'],
        6 => ['the pump rooms', 'Low ceilings, big pumps, and flanges with far too many bolts.'],
        7 => ['the waste building', 'Evaporators, resin tanks and drums: where the plant once cleaned up after itself.'],
        8 => ['the reactor building, ground floor', 'Cable trays, instrument racks and ventilation ducts, layer on layer.'],
        9 => ['the drywell', 'Inside the containment. Insulated pipes in every direction and very little room to swing a saw.'],
        10 => ['the condensation pool', 'The big pool below the drywell, drained now, with blowdown pipes reaching down into it.'],
        11 => ['the main steam lines', 'The steam lines from the reactor to the turbine, and the valves that guarded them.'],
        12 => ['the recirculation system', 'Pumps and loops that once drove water through the core.'],
        13 => ['the reactor hall', 'The fuel pool, the fuel handling machine and the big crane above the reactor.'],
        14 => ['the reactor internals', 'Steam separators, the core shroud and guide tubes, lifted out under water.'],
        15 => ['the reactor pressure vessel', 'The heart of O1. Everything else was the way here.'],
        16 => ['the biological shield', 'The concrete that kept the reactor in. Some of it still remembers.'],
    ];
}

/** level => [[name, weapon, when it is cut up, when it beats you], ...] */
function okgplant_components(): array
{
    return [
        1 => [
            ['Filing Cabinet of Procedures', 'Revision 14 of everything', 'You empty it into a recycling box. Nobody will miss Revision 14.', 'Buried under procedures. Somebody will find you at the next audit.'],
            ['Abandoned Office Chair', 'Squeaking wheels', 'Cut, flattened, boxed. The squeak goes quiet at last.', 'It rolled into you at exactly the wrong moment.'],
            ['Forgotten Coffee Machine', 'Thirty years of scale', 'You box it with honours. It kept O1 running longer than anyone.', 'Death by descaling solution. Nobody ever read the label.'],
        ],
        2 => [
            ['Seized Bench Vise', 'Jaws of rust', 'It finally lets go. It goes in the clean scrap box.', 'You are held firmly in place. Forever.'],
            ['Tangle of Welding Cables', 'Knots no one can undo', 'You cut through the knot. Alexander the Great would be proud.', 'You tripped over it. Everyone does.'],
            ['Old Lathe', 'Spinning chuck', 'Cut into four tidy pieces. The chuck goes in a box of its own.', 'Never wear loose sleeves near a lathe. Now you know why.'],
            ['Machine Foundation', 'Grout and anchor bolts', 'Wall-sawed free. The anchor bolts come out last, one by one.', 'You leaned on an anchor bolt. It did not lean back.'],
        ],
        3 => [
            ['Lube Oil Tank', 'Slippery floor', 'Drained, cut and boxed. The floor will still be slippery next year.', 'You slipped. Nobody laughed. Well, one person laughed.'],
            ['Crane Rail Section', 'Twelve metres of steel', 'You cut it into lengths that fit in the box. Exactly.', 'It was heavier than the lifting plan said.'],
            ['Rusted Handrail', 'Flaking paint of unknown vintage', 'Sampled, cut and boxed. The paint goes to the lab.', 'The paint sample came back. So did you, on a stretcher.'],
            ['Turbine Pedestal', 'Two metres of reinforced concrete', 'Cut into blocks with the wire saw and lifted out by the crane.', 'The wire saw jumped the pulley. So did you.'],
        ],
        4 => [
            ['Condenser Tube Bundle', 'Ten thousand thin tubes', 'Cut by the thousand. You will dream about tubes tonight.', 'The tubes won. There were simply too many of them.'],
            ['Low-Pressure Turbine Casing', 'Enormous steel shell', 'Segmented and boxed. The lifting crew in their light green helmets give you a thumbs up.', 'The casing came down a little earlier than planned.'],
            ['Seawater Inlet Pipe', 'Barnacles and mussels', 'Scraped, cut and boxed. The mussels stay in the Baltic.', 'Defeated by mussels. It happens to the best of us.'],
            ['Condenser Pit Wall', 'Seawater-soaked concrete', 'Core-drilled, split and loaded. The pit is open to the sky.', 'Forty years of seawater had loosened it. Just not where you were cutting.'],
        ],
        5 => [
            ['Feedwater Pump', 'Grinding impeller', 'Unbolted, lifted out and boxed. It pumped for forty years.', 'It still had one last push left in it.'],
            ['Feedwater Preheater', 'Hidden hot spots', 'Surveyed twice, cut once. Boxed.', 'The hot spot was right where the drawing said it was not.'],
            ['Stubborn Feedwater Valve', 'Frozen spindle', 'You cut the valve body around the spindle. Problem solved.', 'It would not open. Neither will your eyes, for a while.'],
        ],
        6 => [
            ['Cooling Water Pump', 'Vibrating bulk', 'Lifted, cut and boxed. The vibration stops forever.', 'You felt it shake. Then you felt nothing.'],
            ['Flange With Forty-Eight Bolts', 'Bolt number forty-seven', 'All forty-eight bolts out. Forty-seven of them fought you.', 'Bolt forty-seven snapped. So did your patience.'],
            ['Floor Drain Tank', 'Sludge of uncertain origin', 'Emptied, rinsed, cut and boxed. Nobody asks what the sludge was.', 'You looked too closely at the sludge.'],
            ['Pump Plinth', 'Rebar cage', 'Sawed off at the floor. The rebar cage goes in a box of its own.', 'The rebar sprang back.'],
        ],
        7 => [
            ['Evaporator', 'Concentrated residues', 'Decontaminated as far as it will go, then boxed for the mountain.', 'The residues were more concentrated than you were.'],
            ['Resin Tank', 'Spent ion exchange resin', 'The resin goes in its own container. The tank goes in yours.', 'The resin exchanged your ions for something much worse.'],
            ['Waste Drum Conveyor', 'Endless rollers', 'Cut into sections and boxed. It carried drums for decades.', 'You were carried away. Literally.'],
        ],
        8 => [
            ['Cable Tray Jungle', 'Forty years of extra cables', 'You cut through layer after layer. Every cable was "still in use".', 'Lost in the cable trays. Search and rescue has been notified.'],
            ['Instrument Rack', 'Blinking lights that mean nothing', 'Every card pulled, every rack cut. Boxed.', 'One lamp was still lit. You trusted it. Never trust the lamp.'],
            ['Ventilation Duct', 'Dust from 1972', 'Sealed, cut and boxed. The dust goes with it.', 'You breathed in some history.'],
            ['Cable Penetration Wall', 'Sealed penetrations', 'Opened penetration by penetration. Every seal was sampled first.', 'You cut through something that was not on the drawing.'],
        ],
        9 => [
            ['Insulated Pipe Run', 'Mineral wool', 'Insulation off, pipe cut, everything boxed separately.', 'Barsebäck sends its regards.'],
            ['Pipe Snubber', 'Sudden lock-up', 'It locks one last time. You cut it free.', 'It held the pipe in an earthquake. It held you even better.'],
            ['Drywell Hatch', 'Two tonnes of steel door', 'Cut from its hinges and boxed. The drywell is open for good.', 'The hatch closed. You were on the wrong side.'],
            ['Drywell Floor Slab', 'Rebar every ten centimetres', 'Sawed into slabs and lifted out through the hatch.', 'The slab tipped the wrong way.'],
        ],
        10 => [
            ['Blowdown Pipe', 'Stale air from below', 'Cut into sections and lifted out of the pool.', 'You went down to check. You are still down there.'],
            ['Pool Strainer', 'Clogged mesh', 'Strainer out, mesh boxed, lesson learned.', 'Clogged. Like the strainers at Barsebäck, and now you.'],
            ['Sludge Layer', 'Decades of settling', 'Vacuumed up into drums. The pool floor sees daylight.', 'You sank into the sludge, slowly.'],
            ['Condensation Pool Wall', 'Steel liner on concrete', 'Liner peeled, concrete sawed. The pool is a hole in the ground now.', 'The liner held the water in for forty years. It held you too.'],
        ],
        11 => [
            ['Main Steam Isolation Valve', 'Spring-loaded slam', 'It slams shut one last time. Then you cut it up.', 'It closed in three seconds, just like the tech spec said.'],
            ['Safety Relief Valve', 'Sudden blast', 'Removed, cut and boxed. It will never pop again.', 'It opened. You were standing in front of the outlet.'],
            ['Steam Line Elbow', 'Thick-walled steel', 'The thickest cut of the week. Boxed.', 'Your saw blade gave up before the elbow did.'],
        ],
        12 => [
            ['Recirculation Pump', 'Hot motor housing', 'Lifted out with the big crane and boxed in pieces.', 'It circulated you, along with everything else.'],
            ['Pump Seal Housing', 'Leaking seal', 'Cut out and wrapped twice before boxing.', 'The seal leaked. Onto you.'],
            ['Reactor Water Cleanup Filter', 'Concentrated crud', 'Filter and housing go straight to the mountain.', 'It cleaned the reactor water for forty years. Now it cleaned you out.'],
        ],
        13 => [
            ['Fuel Pool Rack', 'Neutron-absorbing plates', 'Cut under water and boxed for the mountain.', 'You leaned too far over the pool.'],
            ['Fuel Handling Machine', 'Mechanical grab', 'Dismantled piece by piece. The grab goes last.', 'It grabbed. It does not let go.'],
            ['Reactor Hall Crane Hook', 'Swinging tonnes', 'Lowered one last time, cut and boxed.', 'The hook swung. You did not duck.'],
            ['Fuel Pool Wall', 'Stainless liner and heavy concrete', 'Cut with diamond wire under strict dose control. Done.', 'Heavy concrete is heavy. You found out how heavy.'],
        ],
        14 => [
            ['Steam Separator', 'Dense steel stack', 'Cut under water, remotely, and boxed for the mountain.', 'Too hot to go near. You went near.'],
            ['Core Shroud Section', 'Activated steel', 'Segmented under water. Every piece goes to the mountain.', 'Activated steel does not forgive.'],
            ['Control Rod Guide Tube', 'Long thin menace', 'Cut into lengths and boxed. Mountain-bound.', 'It guided the control rods for decades. It guided you to Clab.'],
        ],
        15 => [
            ['Reactor Vessel Head', 'Domed steel lid', 'Lifted, cut and boxed. The vessel is open.', 'The lid came off. Then it came down.'],
            ['Control Rod Drive Housing', 'Bristling tubes below the vessel', 'One hundred and more tubes, cut one by one.', 'You counted them wrong. One was still hot.'],
        ],
        16 => [
            ['Activated Concrete Wall', 'Embedded rebar', 'Chipped, cut and loaded into the last boxes. The shield is gone.', 'The concrete held. It always does.'],
            ['Biological Shield Plug', 'Hundreds of tonnes', 'Wire-sawed into blocks and boxed.', 'It was built to stop everything. It stopped you.'],
        ],
    ];
}

/**
 * What a plant piece is made of, for the jobs: concrete (Concrete Cutter),
 * electrical (Electrician), office and sludge (nobody's speciality) and
 * metal (Demolition) for everything else: pipes, valves, pumps, tanks,
 * steel, floors and grating.
 */
function okgplant_material(string $name): string
{
    static $concrete = ['Machine Foundation', 'Turbine Pedestal', 'Condenser Pit Wall', 'Pump Plinth', 'Cable Penetration Wall',
        'Drywell Floor Slab', 'Condensation Pool Wall', 'Fuel Pool Wall', 'Activated Concrete Wall', 'Biological Shield Plug'];
    static $electrical = ['Tangle of Welding Cables', 'Cable Tray Jungle', 'Instrument Rack', 'Forgotten Coffee Machine'];
    static $other = ['Filing Cabinet of Procedures', 'Abandoned Office Chair', 'Sludge Layer'];
    if (in_array($name, $concrete, true)) {
        return 'concrete';
    }
    if (in_array($name, $electrical, true)) {
        return 'electrical';
    }
    return in_array($name, $other, true) ? 'other' : 'metal';
}

/** Standard strength per level: [hp, attack, defense, exp, gold] (as the game's own creatures). */
function okgplant_stats(int $level): array
{
    $t = [
        1 => [10, 1, 1, 14, 36], 2 => [21, 3, 3, 24, 97], 3 => [32, 5, 4, 34, 148], 4 => [43, 7, 6, 45, 162],
        5 => [53, 9, 7, 55, 198], 6 => [64, 11, 8, 66, 234], 7 => [74, 13, 10, 77, 268], 8 => [84, 15, 11, 89, 302],
        9 => [94, 17, 13, 101, 336], 10 => [105, 19, 14, 114, 369], 11 => [115, 21, 15, 127, 402], 12 => [125, 23, 17, 141, 435],
        13 => [135, 25, 18, 156, 467], 14 => [145, 27, 20, 172, 499], 15 => [155, 29, 21, 189, 531], 16 => [166, 31, 22, 207, 563],
    ];
    return $t[$level] ?? $t[1];
}

/** The weapons: the crew's tools, worst to best (damage 1-15). */
function okgplant_tools(): array
{
    return [
        1 => 'Screwdriver', 2 => 'Pliers', 3 => 'Adjustable Wrench', 4 => 'Hand Saw', 5 => 'Bolt Cutters',
        6 => 'Pipe Cutter', 7 => 'Cordless Drill', 8 => 'Tiger Saw', 9 => 'Portable Band Saw', 10 => 'Angle Grinder',
        11 => 'Hydraulic Shears', 12 => 'Diamond Wire Saw', 13 => 'Plasma Cutter', 14 => 'Oxy-Propane Torch', 15 => 'Oxy-Acetylene Torch',
    ];
}

/** The armor: safety equipment, least to most protective (defense 1-15). */
function okgplant_ppe(): array
{
    return [
        1 => 'Cotton Gloves', 2 => 'Safety Glasses', 3 => 'Non-Slip Gloves', 4 => 'Safety Shoes', 5 => 'Leather Work Gloves',
        6 => 'Dark Blue Helmet', 7 => 'Cloth Breathing Mask', 8 => 'Cutting Gloves', 9 => 'Full-Face Goggles', 10 => 'Rubber Gloves',
        11 => 'Protective Coverall', 12 => 'Taped Double Coverall', 13 => 'Rubber Mask with Charcoal Filters',
        14 => 'Full-Face Mask with Charcoal Filters', 15 => 'Sundström Powered Mask',
    ];
}

/** A tool's or a piece of gear's name in a tier: tier 0 is plain, then Mk II, Mk III ... after each dragon kill. */
function okgplant_tiername(string $name, int $tier): string
{
    $roman = ['', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII', 'XIII', 'XIV', 'XV', 'XVI', 'XVII', 'XVIII', 'XIX', 'XX'];
    return $tier > 0 ? $name . ' Mk ' . ($roman[$tier] ?? (string) ($tier + 1)) : $name;
}

/**
 * Weapons become tools and armor becomes safety equipment (old names kept
 * in a setting so uninstalling puts them back). Characters carrying an old
 * item get the new name; new characters start with work gloves and clothes.
 */
function okgplant_gear(bool $on): void
{
    $acc = Database::prefix('accounts');
    $kinds = [
        'weapons' => ['table' => 'weapons', 'id' => 'weaponid', 'name' => 'weaponname', 'power' => 'damage', 'col' => 'weapon', 'colpower' => 'weapondmg', 'list' => okgplant_tools(), 'start' => ['startweapon', 'Work Gloves', 'Fists']],
        'armor' => ['table' => 'armor', 'id' => 'armorid', 'name' => 'armorname', 'power' => 'defense', 'col' => 'armor', 'colpower' => 'armordef', 'list' => okgplant_ppe(), 'start' => ['startarmor', 'Dark Blue Work Clothes', 'T-Shirt']],
    ];
    foreach ($kinds as $kind => $k) {
        $t = Database::prefix($k['table']);
        $setting = 'old' . $kind;
        if ($on) {
            if ((string) get_module_setting($setting, 'okgplant') !== '') {
                continue; // already done
            }
            $old = [];
            $res = Database::query("SELECT {$k['id']} AS id, {$k['name']} AS name, {$k['power']} AS power, level FROM $t");
            while ($w = Database::fetchAssoc($res)) {
                $new = okgplant_tiername($k['list'][(int) $w['power']] ?? (string) $w['name'], (int) $w['level']);
                $old[(int) $w['id']] = $w['name'];
                Database::query("UPDATE $t SET {$k['name']} = '" . Database::escape($new) . "' WHERE {$k['id']} = " . (int) $w['id']);
                Database::query("UPDATE $acc SET {$k['col']} = '" . Database::escape($new) . "' WHERE {$k['col']} = '" . Database::escape((string) $w['name']) . "' AND {$k['colpower']} = " . (int) $w['power']);
            }
            set_module_setting($setting, json_encode($old), 'okgplant');
            [$name, $value, $orig] = $k['start'];
            Database::query("UPDATE $acc SET {$k['col']} = '" . Database::escape($value) . "' WHERE {$k['col']} = '" . Database::escape($orig) . "'");
            savesetting($name, $value);
        } else {
            $old = json_decode((string) get_module_setting($setting, 'okgplant'), true) ?: [];
            foreach ($old as $id => $name) {
                Database::query("UPDATE $t SET {$k['name']} = '" . Database::escape((string) $name) . "' WHERE {$k['id']} = " . (int) $id);
            }
            set_module_setting($setting, '', 'okgplant');
            savesetting($k['start'][0], $k['start'][2]);
        }
    }
}

/**
 * With the setting "One town only" (on by default) there is just Simpevarp
 * and no travel. Otherwise the three other towns come from the race modules' home cities: humans live
 * in Oskarshamn, elves in Figeholm and dwarves in Äspö, 450 m underground.
 * Trolls and pirates would bring towns of their own, so they are switched off.
 */
function okgplant_towns(): void
{
    $acc = Database::prefix('accounts');
    foreach (['racehuman' => 'Oskarshamn', 'raceelf' => 'Figeholm', 'racedwarf' => 'Äspö'] as $mod => $town) {
        if (!file_exists(__DIR__ . "/$mod.php")) {
            continue; // archived (OKG has jobs instead of races): nothing to rename
        }
        $old = (string) get_module_setting('villagename', $mod);
        set_module_setting('villagename', $town, $mod);
        if ($old !== '' && $old !== $town) {
            Database::query("UPDATE $acc SET location = '" . Database::escape($town) . "' WHERE location = '" . Database::escape($old) . "'");
        }
    }
    $capital = (string) getsetting('villagename', 'Simpevarp');
    $one = get_module_setting('onetown', 'okgplant');
    if ($one === null || $one === '' || (bool) $one) {
        // One town for now: no travel, everyone lives in Simpevarp (and Biltema and the PPE room are there).
        if (is_module_active('cities')) {
            deactivate_module('cities');
        }
        Database::query("UPDATE $acc SET location = '" . Database::escape($capital) . "' WHERE location IN ('Oskarshamn', 'Figeholm', 'Äspö')");
    } elseif (!is_module_active('cities') && Database::fetchAssoc(Database::query("SELECT modulename FROM " . Database::prefix('modules') . " WHERE modulename = 'cities'"))) {
        // More towns: travel needs the cities module.
        activate_module('cities');
    }
    foreach (['racetroll', 'racepirate'] as $mod) {
        if (is_module_active($mod)) {
            $old = (string) get_module_setting('villagename', $mod);
            deactivate_module($mod);
            if ($old !== '') {
                Database::query("UPDATE $acc SET location = '" . Database::escape($capital) . "' WHERE location = '" . Database::escape($old) . "'");
            }
        }
    }
}

/** The Waste department's classes, cleanest first. */
function okgplant_classes(): array
{
    return [
        'free' => [
            'short' => 'free class', 'label' => '`@FREE CLASS`0', 'reading' => 'at background', 'advice' => 'Clean: it can go straight to recycling.',
            'box' => 'Free class box (recycling)',
            'carried' => ['it only ever carried seawater', 'it ran test water, nothing more', 'it carried service water, outside the controlled loops'],
        ],
        'dfa' => [
            'short' => 'DFA', 'label' => '`2DFA`0', 'reading' => 'just above background', 'advice' => 'Slightly contaminated: it can be cleaned to free class.',
            'box' => 'DFA (send for decontamination)',
            'carried' => ['it carried condensate from the turbine side', 'it carried feedwater, one step from the reactor', 'it carried water that only passed near the controlled loops'],
        ],
        'sma' => [
            'short' => 'SMA', 'label' => '`^SMA`0', 'reading' => 'clearly above background', 'advice' => 'Contaminated: every pipe and tube end must be taped shut before it goes in the box.',
            'box' => 'SMA box (tape the ends shut)',
            'carried' => ['it carried water from the cleanup system', 'it carried reactor water on its way to the cleanup filters', 'it drained the controlled area'],
        ],
        'mla' => [
            'short' => 'MLA', 'label' => '`$MLA`0', 'reading' => 'far above background', 'advice' => 'Very contaminated: extra PPE before anyone touches it.',
            'box' => 'MLA box (extra PPE on)',
            'carried' => ['it carried reactor water', 'it was part of the primary loop, straight from the core', 'it carried water from the reactor pool'],
        ],
    ];
}

/** Pipes and tubes need their ends taped shut in SMA. */
function okgplant_is_pipe(string $name, string $weapon): bool
{
    return (bool) preg_match('/pipe|tube|line|duct|elbow|valve|snubber|separator|housing|strainer/i', $name . ' ' . $weapon);
}

/** Sorting a piece: right box, a sign-off and a bonus; wrong box, the Waste department sends it back. */
function okgplant_run(): void
{
    global $session;
    $op = (string) httpget('op');
    page_header('Waste sorting');
    $piece = json_decode((string) get_module_pref('piece'), true);
    set_module_pref('piece', '');
    if ($op !== 'sort' || !is_array($piece)) {
        output("`7There is nothing left to sort.`0`n");
        \Lotgd\Forest::forest(true);
        page_footer();
        return;
    }
    $classes = okgplant_classes();
    $order = array_keys($classes);
    $box = (string) httpget('box');
    if (!isset($classes[$box])) {
        $box = 'free';
    }
    $real = (string) $piece['class'];
    $name = (string) $piece['name'];
    $diff = array_search($box, $order, true) - array_search($real, $order, true);
    $gold = max(1, (int) round(max(10, (int) $piece['gold']) * 0.5));
    $exp = max(5, (int) $piece['level'] * 5);
    $job = (string) ($session['user']['race'] ?? '');
    if ($job === 'Waste') {
        // The Waste department's own: sorting right pays double.
        $gold *= 2;
        $exp *= 2;
    }

    output("`7You put the pieces of `&%s`7 in: `&%s`7.`n`n", $name, $classes[$box]['box']);
    if ($diff === 0) {
        $lines = [
            'free' => "The Waste department measures the box at the gate: background only. It goes to the steel recycling.",
            'dfa' => "The pieces go to decontamination, are blasted clean, and come back as free class. Recycled.",
            'sma' => ($piece['pipe'] ? "You tape every pipe and tube end shut, twice, so nothing can get out. " : "") . "The SMA box is sealed, labelled and sent to the repository for short-lived waste.",
            'mla' => "You put on the extra PPE before you touch it: double coverall, full-face mask, two pairs of gloves. The MLA box is sealed and goes into the rock for good.",
        ];
        output("`@%s`0`n`n", $lines[$box]);
        output("`@The Waste department signs off your box.`0 You earn `^%s gold`0 and `#%s experience`0.`n", $gold, $exp);
        $session['user']['gold'] += $gold;
        $session['user']['experience'] += $exp;
        set_module_pref('sortedright', (int) get_module_pref('sortedright') + 1);
        debuglog("sorted $name ($real) right: +$gold gold, +$exp exp");
    } elseif ($diff > 0) {
        // Too careful: a cleaner piece in a dirtier box costs money and repository space.
        $cost = min((int) $session['user']['gold'], (int) round($gold * 0.5 * $diff));
        output("`^The Waste department measures it again: it is %s, not %s. Space in the repository costs far more than recycling, so they make you sort it again.`0`n", $classes[$real]['short'], $classes[$box]['short']);
        if ($cost > 0) {
            output("`^The extra handling costs you `\$%s gold`^.`0`n", $cost);
            $session['user']['gold'] -= $cost;
        }
        set_module_pref('sortedwrong', (int) get_module_pref('sortedwrong') + 1);
        debuglog("sorted $name ($real) into $box: -$cost gold");
    } else {
        // Not careful enough: contamination where it must not be.
        $hp = (int) round((int) $session['user']['maxhitpoints'] * 0.08 * -$diff);
        if ($job === 'Radiation Protection') {
            $hp = (int) round($hp / 2); // you knew to keep your distance
        }
        $lost = (int) round((int) $session['user']['experience'] * 0.02 * -$diff);
        output("`\$The Waste department's measurement at the gate fails: there is %s material in the %s box. The whole box comes back, and radiation protection (red helmet) wants a word with you.`0`n",
            $classes[$real]['short'], $classes[$box]['short']);
        if ($real === 'sma' && $piece['pipe']) {
            output("`\$Nobody taped the pipe ends shut, either.`0`n");
        }
        if ($real === 'mla') {
            output("`\$And you handled MLA without the extra PPE.`0`n");
        }
        output("`\$You lose `^%s experience`\$ and take `^%s`\$ in dose (hit points).`0`n", $lost, $hp);
        $session['user']['experience'] = max(0, (int) $session['user']['experience'] - $lost);
        $session['user']['hitpoints'] = max(1, (int) $session['user']['hitpoints'] - $hp);
        set_module_pref('sortedwrong', (int) get_module_pref('sortedwrong') + 1);
        debuglog("sorted $name ($real) into $box: -$lost exp, -$hp hp");
    }
    output("`n`7Boxes sorted right: `@%s`7, sent back: `\$%s`7.`0`n", (int) get_module_pref('sortedright'), (int) get_module_pref('sortedwrong'));
    // Straight back to work: O1's own links (Hunt, Heal, ...), so the dock
    // shows them again without a detour through "Back to O1".
    \Lotgd\Forest::forest(true);
    page_footer();
}

/** The other towns' own texts (the race modules' fantasy texts are replaced). */
function okgplant_town(array $args, string $where): array
{
    $towns = [
        'Oskarshamn' => [
            'title' => ['%s, the Town', $where],
            'text' => ["`&`c`b%s, the Town`b`c`n`7Oskarshamn is the town up the coast from the plant, where most of the crews live. There is the harbour with the Gotland ferry, a square with a statue nobody looks at, the old shipyard, and a supermarket where you always run into someone from work. Everybody here knows someone at OKG, and most of them have an opinion about it.`n", $where],
            'clock' => "`n`7The clock on the church tower reads `&%s`7.`n",
            'gatenav' => 'The Harbour', 'fightnav' => 'The Main Road', 'marketnav' => 'Förråd', 'tavernnav' => 'Matrum',
            'stablename' => 'The Bike Shed',
        ],
        'Figeholm' => [
            'title' => ['%s, the Village down the Road', $where],
            'text' => ["`^`c`b%s, the Village down the Road`b`c`n`6Figeholm is the village down the road from the plant: a small harbour full of sailing boats, red boathouses, an ice cream kiosk that is open three weeks a year, and a lot of retired plant people who still know exactly how things should be done.`n", $where],
            'clock' => "`n`6The clock on the old harbour office says `^%s`6.`n",
            'gatenav' => 'The Harbour', 'fightnav' => 'The Main Road', 'marketnav' => 'Förråd', 'tavernnav' => 'Matrum',
        ],
        'Äspö' => [
            'title' => ['%s, 450 Metres Down', $where],
            'text' => ["`#`c`b%s, 450 Metres Down`b`c`n`3A tunnel spirals down from the island of Äspö into the bedrock, all the way to 450 metres below the sea. This is the hard rock laboratory, where researchers test how to keep spent fuel safe in the rock for a hundred thousand years. Water drips from the ceiling, the lights hum, and everyone down here talks about copper canisters and bentonite clay the way other people talk about the weather.`n", $where],
            'clock' => "`n`3A screen by the lift says that up on the surface it is `#%s`3.`n",
            'gatenav' => 'The Lift', 'fightnav' => 'The Test Tunnels', 'marketnav' => 'Förråd', 'tavernnav' => 'Matrum',
        ],
    ];
    if (!isset($towns[$where])) {
        return $args;
    }
    foreach ($towns[$where] as $key => $value) {
        $args[$key] = $value;
        if (isset($args['schemas']) && is_array($args['schemas'])) {
            $args['schemas'][$key] = 'module-okgplant';
        }
    }
    return $args;
}

function okgplant_install(): bool
{
    module_addhook('forest-desc');
    module_addhook('creatureencounter');
    module_addhook('weaponstext');
    module_addhook('battle-victory');
    module_addhook_priority('villagetext', 100); // after the race modules, which set their towns' texts
    module_addhook('armortext');
    module_addhook('village');
    $table = Database::prefix('creatures');
    foreach (okgplant_components() as $level => $list) {
        foreach ($list as [$name, $weapon, $lose, $win]) {
            $exists = Database::fetchAssoc(Database::query("SELECT creatureid FROM $table WHERE creaturename='" . Database::escape($name) . "' LIMIT 1"));
            if ($exists) {
                continue;
            }
            [$hp, $att, $def, $exp, $gold] = okgplant_stats($level);
            Database::query("INSERT INTO $table (creaturename, creaturecategory, creaturelevel, creatureweapon, creaturelose, creaturewin,"
                . " creaturegold, creatureexp, oldcreatureexp, creaturehealth, creatureattack, creaturedefense, creatureaiscript, createdby, forest, graveyard) VALUES ("
                . "'" . Database::escape($name) . "', '" . OKGPLANT_CATEGORY . "', $level, '" . Database::escape($weapon) . "', '"
                . Database::escape($lose) . "', '" . Database::escape($win) . "', $gold, $exp, $exp, $hp, $att, $def, '', '" . OKGPLANT_AUTHOR . "', 1, 0)");
        }
    }
    okgplant_plantonly((bool) get_module_setting('plantonly', 'okgplant') || get_module_setting('plantonly', 'okgplant') === null);
    okgplant_gear(true);
    okgplant_towns();
    return true;
}

function okgplant_uninstall(): bool
{
    okgplant_plantonly(false);
    okgplant_gear(false);
    Database::query("DELETE FROM " . Database::prefix('creatures') . " WHERE createdby='" . OKGPLANT_AUTHOR . "'");
    return true;
}

/**
 * Takes the fantasy creatures out of the plant (and remembers which), or
 * puts them back. Plant, nuclear and "Any level" creatures are never touched.
 */
function okgplant_plantonly(bool $on): void
{
    $table = Database::prefix('creatures');
    $ours = "'" . OKGPLANT_CATEGORY . "','Nuclear','Any level'";
    if ($on) {
        Database::query("UPDATE $table SET forest = 0, createdby = CONCAT(COALESCE(createdby, ''), ' [okg-out]')"
            . " WHERE forest = 1 AND (creaturecategory IS NULL OR creaturecategory NOT IN ($ours)) AND COALESCE(createdby, '') NOT LIKE '%[okg-out]'");
    } else {
        Database::query("UPDATE $table SET forest = 1, createdby = REPLACE(createdby, ' [okg-out]', '') WHERE createdby LIKE '%[okg-out]'");
    }
}

function okgplant_dohook(string $hookname, array $args): array
{
    global $session;
    switch ($hookname) {
        case 'forest-desc':
            $level = max(1, min(16, (int) $session['user']['level']));
            [$room, $desc] = okgplant_rooms()[$level];
            output("`n`^Today you and your crew, dark blue helmets on, are working in %s.`0 `7%s`0`n", $room, $desc);
            break;

        case 'villagetext':
            if (($args['weaponshop'] ?? '') === "MightyE's Weaponry") {
                $args['weaponshop'] = 'Biltema (tool store)';
            }
            if (($args['armorshop'] ?? '') === 'Pegasus Armor') {
                $args['armorshop'] = 'The PPE Room';
            }
            $args = okgplant_town($args, (string) $session['user']['location']);
            break;

        case 'village':
            // Places not yet reworked for OKG: their links are left out.
            foreach (preg_split('/[\s,]+/', (string) get_module_setting('closed', 'okgplant'), -1, PREG_SPLIT_NO_EMPTY) as $page) {
                blocknav($page);
            }
            break;

        case 'armortext':
            // The PPE room, by the changing rooms.
            $args['title'] = 'The PPE Room';
            $args['desc'] = [
                "`5The PPE room is a long, bright room next to the changing rooms, shelved from floor to ceiling: gloves in every size, coveralls in plastic bags, boxes of masks and charcoal filters.",
                "`#Lena`5 runs it. She can tell your glove size from across the room and your shoe size from the way you walk.`n`n",
            ];
            $args['tradein'] = [
                "`5You look along the shelves and wonder which of these you are actually allowed to take.",
                ["`#Lena`5 glances at your `&%s`5 and says she'll give you `^%s`5 for it, once it has been through the laundry.`0`n`n", $args['tradein'][1][1] ?? '', $args['tradein'][1][2] ?? 0],
            ];
            $args['nosuchweapon'] = "`#Lena`5 looks at the empty shelf you are pointing at. \"`#That size has been out since Tuesday. Pick something else.`5\"";
            $args['tryagain'] = 'Pick something else';
            $args['notenoughgold'] = "`5You try to slip the `%%s`5 under your jacket while `#Lena`5 is counting filters. She doesn't look up. \"`#Sign for it first. And that one is over your budget.`5\" You put it back on the shelf.";
            $args['payarmor'] = "`#Lena`5 takes your gold and your old `%%s`5, which goes straight into the laundry bag.`n`nIn return she hands you a brand new `%%s`5, still in its plastic.`n`n\"`@Do I really have to wear the `&%s`@ all the time?`5\" you ask. \"`#Everyone does,`5\" she says. \"`#That's the point.`5\"";
            break;

        case 'weaponstext':
            // The tool store at the plant, which everyone calls Biltema.
            $args['title'] = 'Biltema';
            $args['desc'] = [
                "`7The tool store sits at the end of the corridor behind a steel cage door. It has a proper name on a sign nobody reads; everyone calls it `^Biltema`7, because it has a bit of everything and you always leave with one more thing than you came for.`n`n",
                "`!Janne`7 runs the counter. He has handed out tools since O1 still made power, and he knows exactly who never brings anything back. A thermos of coffee and half a hot dog sit next to the sign-out book.`n`n",
                "`!Janne`7 looks up from the book and pushes his glasses up his nose.",
            ];
            $args['tradein'] = [
                "`7You lean on the counter and look at the shelves as if you knew what half of these do.",
                ["`!Janne`7 says, \"`#I'll give you `^%s`# for your `5%s`#. Pick what you want from the shelf and sign the book.`7\"`n`n", $args['tradein'][1][1] ?? 0, $args['tradein'][1][2] ?? ''],
            ];
            $args['nosuchweapon'] = "`!Janne`7 looks at you, then at the empty hook you are pointing at. \"`#That one's out on a job in the drywell. Pick something that's actually here.`7\"";
            $args['tryagain'] = 'Pick another tool';
            $args['notenoughgold'] = "You reach for the `5%s`7 while `!Janne`7 is busy with the coffee. You get as far as the cage door before it clicks shut in front of you. `!Janne`7 doesn't even look up. \"`#Sign the book first. And you can't afford that one.`7\" You put it back and leave, ears burning.";
            $args['payweapon'] = "`!Janne`7 takes your `5%s`7, checks it for contamination tape, and hangs it back on the wall.`n`nIn return he slides a `5%s`7 across the counter. You sign the book. \"`#Bring it back in one piece,`7\" he says, the way he says it to everyone.";
            break;

        case 'creatureencounter':
            if (ScriptName::current() !== 'forest' || isset($args['okg_contamination'])) {
                break;
            }
            // Deeper rooms run hotter. Free class and DFA everywhere; SMA from the
            // turbine hall on; MLA from the feedwater system on.
            $level = max(1, min(16, (int) ($args['creaturelevel'] ?? $session['user']['level'])));
            $mla = max(0, ($level - 4) * 4);                   // 4% at level 5 .. 40% at 14
            $sma = $level <= 2 ? 0 : min(35, 8 + $level * 2); // 14% at 3 .. 35%
            $dfa = 20;
            $roll = mt_rand(1, 100);
            $c = $roll <= $mla ? 'mla' : ($roll <= $mla + $sma ? 'sma' : ($roll <= $mla + $sma + $dfa ? 'dfa' : 'free'));
            $bonus = $c === 'free' ? 0 : (int) get_module_setting($c);
            $info = okgplant_classes()[$c];
            // MLA needs extra PPE: below a protective coverall, it hurts you more.
            $underdressed = $c === 'mla' && (int) $session['user']['armordef'] < 11;
            if ($underdressed) {
                $bonus += 15;
            }
            if ($bonus > 0) {
                $f = 1 + $bonus / 100;
                foreach (['creaturehealth', 'creatureattack', 'creaturedefense', 'creatureexp', 'creaturegold'] as $k) {
                    if (isset($args[$k])) {
                        $args[$k] = (int) round((float) $args[$k] * $f);
                    }
                }
            }
            $args['okg_contamination'] = $c;
            // The VDI (black helmet) knows what each system carried; plant systems only, and not in the admin building or workshops.
            if (($args['creaturecategory'] ?? '') === OKGPLANT_CATEGORY && $level >= 3) {
                output("`7Your VDI, black helmet on, checks the system drawings: `&%s`7.`0`n", $info['carried'][array_rand($info['carried'])]);
            }
            output("`7You survey `&%s`7 before cutting: the readings are %s. Waste class: %s. `7%s`0`n",
                (string) ($args['creaturename'] ?? 'it'), $info['reading'], $info['label'], $info['advice']);
            if ($underdressed) {
                output("`\$Your %s is not enough for MLA work. Without a protective coverall or better, this one will hurt.`0`n", $session['user']['armor']);
            }
            output_notl('`n');
            break;

        case 'battle-victory':
            // After a win in O1, the piece has to be sorted for the Waste department.
            if (ScriptName::current() !== 'forest' || empty($args['okg_contamination'])) {
                break;
            }
            $piece = [
                'name' => (string) ($args['creaturename'] ?? 'the piece'),
                'class' => (string) $args['okg_contamination'],
                'pipe' => okgplant_is_pipe((string) ($args['creaturename'] ?? ''), (string) ($args['creatureweapon'] ?? '')),
                'gold' => (int) ($args['creaturegold'] ?? 0),
                'level' => (int) ($args['creaturelevel'] ?? $session['user']['level']),
            ];
            set_module_pref('piece', json_encode($piece));
            output("`n`7You cut `&%s`7 into box-sized pieces. Now they have to be sorted into the right boxes, the way the Waste department wants it.`0`n", $piece['name']);
            addnav('Sort for the Waste department');
            $waste = ($session['user']['race'] ?? '') === 'Waste';
            if ($waste) {
                output("`2You work in Waste: one look and you know where it goes.`0`n");
            }
            foreach (okgplant_classes() as $key => $box) {
                $label = $box['box'] . ($waste && $key === $piece['class'] ? ' `2(right box)`0' : '');
                addnav($label, 'runmodule.php?module=okgplant&op=sort&box=' . $key);
            }
            break;
    }
    return $args;
}
