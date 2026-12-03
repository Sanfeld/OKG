<?php

declare(strict_types=1);

/**
 * OKG specialty: Rigging. The helpers specialty: lifting, moving and setting things down where they belong.
 *
 * Works like the game's own specialties: skill levels earn use points, and
 * the points are spent in fights on four moves costing 1, 2, 3 and 5 points.
 * Installing it switches the fantasy specialties off (Dark Arts, Thieving
 * Skills, Mystical Powers, Chicken Mage); players without an OKG specialty
 * choose one on their next new day.
 */

use Lotgd\MySQL\Database;

function okgspecrigging_getmoduleinfo(): array
{
    return [
        'name' => 'Specialty - Rigging (OKG)',
        'author' => 'Sanfeld',
        'version' => '1.0',
        'download' => '',
        'category' => 'Specialties',
        'prefs' => [
            'Specialty - Rigging User Prefs,title',
            'skill' => 'Skill points in Rigging,int|0',
            'uses' => 'Uses of Rigging allowed,int|0',
        ],
    ];
}

function okgspecrigging_install(): bool
{
    foreach (['choose-specialty', 'set-specialty', 'fightnav-specialties', 'apply-specialties', 'newday', 'incrementspecialty', 'specialtynames', 'specialtymodules', 'specialtycolor', 'dragonkill'] as $hook) {
        module_addhook($hook);
    }
    // The OKG specialties replace the fantasy ones.
    foreach (['specialtydarkarts', 'specialtythiefskills', 'specialtymysticpower', 'specialtychickenmage'] as $old) {
        if (is_module_active($old)) {
            deactivate_module($old);
        }
    }
    Database::query('UPDATE ' . Database::prefix('accounts') . " SET specialty = '' WHERE specialty NOT IN ('', 'CU', 'SF', 'RG')");
    return true;
}

function okgspecrigging_uninstall(): bool
{
    Database::query('UPDATE ' . Database::prefix('accounts') . " SET specialty = '' WHERE specialty = 'RG'");
    return true;
}

/** level => [name, buff] */
function okgspecrigging_moves(): array
{
    global $session;
    $level = (int) $session['user']['level'];
    $attack = (int) $session['user']['attack'];
    $schema = 'module-okgspecrigging';
    return [
        1 => ['Chain Hoist', [
            'startmsg' => '`#You rig a chain hoist and lift {badguy} away from you.',
            'name' => '`#Chain Hoist',
            'rounds' => 5,
            'defmod' => 1.3,
            'roundmsg' => 'The hoisted load keeps {badguy} at a safe distance.',
            'wearoff' => 'The hoist is lowered.',
            'schema' => $schema,
        ]],
        2 => ['Call the Crane Operator', [
            'startmsg' => '`#You radio the crane operator, and the hook comes down for {badguy}.',
            'name' => '`#Crane Operator',
            'rounds' => 5,
            'minioncount' => 1,
            'minbadguydamage' => 1,
            'maxbadguydamage' => $level + 2,
            'effectmsg' => '`)The crane swings into {badguy}`) for `^{damage}`) damage.',
            'effectnodmgmsg' => '`)The crane hook misses {badguy}`)!',
            'wearoff' => 'The crane operator goes on break.',
            'schema' => $schema,
        ]],
        3 => ['Bring the Whole Crew', [
            'startmsg' => '`#You whistle, and the whole crew turns up with slings and shackles.',
            'name' => '`#The Whole Crew',
            'rounds' => 5,
            'minioncount' => (int) round($level / 3) + 2,
            'maxbadguydamage' => (int) round($level / 2) + 1,
            'effectmsg' => '`)A crew member hits {badguy}`) for `^{damage}`) damage.',
            'effectnodmgmsg' => '`)A crew member tries to hit {badguy}`) but `$MISSES`)!',
            'wearoff' => 'The crew goes back to their own jobs.',
            'schema' => $schema,
        ]],
        5 => ['Heavy Lift', [
            'startmsg' => '`#You lift {badguy} high on the big crane, and set it down. Hard.',
            'rounds' => 1,
            'minioncount' => 1,
            'minbadguydamage' => $attack * 3,
            'maxbadguydamage' => $attack * 5,
            'effectmsg' => 'The heavy lift lands on {badguy} for `^{damage}`) damage!',
            'schema' => $schema,
        ]],
    ];
}

function okgspecrigging_dohook(string $hookname, array $args): array
{
    global $session, $resline;
    $spec = 'RG';
    $name = 'Rigging';
    $ccode = '`#';

    switch ($hookname) {
        case 'dragonkill':
            set_module_pref('uses', 0);
            set_module_pref('skill', 0);
            break;

        case 'choose-specialty':
            if ($session['user']['specialty'] == '' || $session['user']['specialty'] == '0') {
                $link = "newday.php?setspecialty=$spec$resline";
                addnav("$ccode$name`0", $link);
                rawoutput("<a href='$link'>");
                output('Lifting, moving and setting things down where they belong (%s)', "$ccode$name`0");
                rawoutput('</a><br>');
                addnav('', $link);
            }
            break;

        case 'set-specialty':
            if ($session['user']['specialty'] == $spec) {
                page_header($name);
                output('`#Slings, shackles and chain hoists. You can tell a load\'s weight just by looking at it, you always know where the centre of gravity is, and you never, ever stand under a load.');
            }
            break;

        case 'specialtycolor':
            $args[$spec] = $ccode;
            break;

        case 'specialtynames':
            $args[$spec] = translate_inline($name);
            break;

        case 'specialtymodules':
            $args[$spec] = 'okgspecrigging';
            break;

        case 'incrementspecialty':
            if ($session['user']['specialty'] == $spec) {
                $new = (int) get_module_pref('skill') + 1;
                set_module_pref('skill', $new);
                $c = $args['color'];
                output('`n%sYou gain a level in `&%s%s to `#%s%s!', $c, $name, $c, $new, $c);
                $x = $new % 3;
                if ($x == 0) {
                    output('`n`^You gain an extra use point!`n');
                    set_module_pref('uses', (int) get_module_pref('uses') + 1);
                } elseif (3 - $x == 1) {
                    output('`n`^Only 1 more skill level until you gain an extra use point!`n');
                } else {
                    output('`n`^Only %s more skill levels until you gain an extra use point!`n', 3 - $x);
                }
                output_notl('`0');
            }
            break;

        case 'newday':
            $bonus = (int) getsetting('specialtybonus', 1);
            if ($session['user']['specialty'] == $spec) {
                output('`n`2For working in %s%s`2, you get `^%s`2 extra `&%s%s`2 use(s) today.`n', $ccode, $name, $bonus, $ccode, $name);
            }
            $amt = (int) ((int) get_module_pref('skill') / 3);
            if ($session['user']['specialty'] == $spec) {
                $amt += $bonus;
            }
            set_module_pref('uses', $amt);
            break;

        case 'fightnav-specialties':
            $uses = (int) get_module_pref('uses');
            $script = $args['script'];
            if ($uses > 0) {
                addnav(["$ccode$name (%s points)`0", $uses], '');
            }
            foreach (okgspecrigging_moves() as $l => [$move]) {
                if ($uses >= $l) {
                    addnav(["$ccode • $move`7 (%s)`0", $l], $script . "op=fight&skill=$spec&l=$l", true);
                }
            }
            break;

        case 'apply-specialties':
            if (httpget('skill') == $spec) {
                $l = (int) httpget('l');
                $moves = okgspecrigging_moves();
                if (isset($moves[$l]) && (int) get_module_pref('uses') >= $l) {
                    apply_buff('rg' . $l, $moves[$l][1]);
                    set_module_pref('uses', (int) get_module_pref('uses') - $l);
                } else {
                    apply_buff('rg0', [
                        'startmsg' => 'Out of points, you try to lift {badguy} by hand. Your back files a complaint.',
                        'rounds' => 1,
                        'schema' => 'module-okgspecrigging',
                    ]);
                }
            }
            break;
    }
    return $args;
}

function okgspecrigging_run(): void
{
}
