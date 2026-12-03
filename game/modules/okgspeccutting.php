<?php

declare(strict_types=1);

/**
 * OKG specialty: Cutting. The attack specialty: cutting things apart until they fit in the box.
 *
 * Works like the game's own specialties: skill levels earn use points, and
 * the points are spent in fights on four moves costing 1, 2, 3 and 5 points.
 * Installing it switches the fantasy specialties off (Dark Arts, Thieving
 * Skills, Mystical Powers, Chicken Mage); players without an OKG specialty
 * choose one on their next new day.
 */

use Lotgd\MySQL\Database;

function okgspeccutting_getmoduleinfo(): array
{
    return [
        'name' => 'Specialty - Cutting (OKG)',
        'author' => 'Sanfeld',
        'version' => '1.0',
        'download' => '',
        'category' => 'Specialties',
        'prefs' => [
            'Specialty - Cutting User Prefs,title',
            'skill' => 'Skill points in Cutting,int|0',
            'uses' => 'Uses of Cutting allowed,int|0',
        ],
    ];
}

function okgspeccutting_install(): bool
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

function okgspeccutting_uninstall(): bool
{
    Database::query('UPDATE ' . Database::prefix('accounts') . " SET specialty = '' WHERE specialty = 'CU'");
    return true;
}

/** level => [name, buff] */
function okgspeccutting_moves(): array
{
    global $session;
    $level = (int) $session['user']['level'];
    $attack = (int) $session['user']['attack'];
    $schema = 'module-okgspeccutting';
    return [
        1 => ['Mark Out the Cut', [
            'startmsg' => '`^You measure twice and mark the line on {badguy}.',
            'name' => '`^Marked Out',
            'rounds' => 5,
            'atkmod' => 1.3,
            'roundmsg' => 'Your cuts follow the marked line.',
            'wearoff' => 'The marking has worn off.',
            'schema' => $schema,
        ]],
        2 => ['Band Saw', [
            'startmsg' => '`^You set up the band saw against {badguy}.',
            'name' => '`^Band Saw',
            'rounds' => 5,
            'minioncount' => 1,
            'minbadguydamage' => max(1, (int) round($level / 2)),
            'maxbadguydamage' => $level + 2,
            'effectmsg' => '`)The band saw bites into {badguy}`) for `^{damage}`) damage.',
            'effectnodmgmsg' => '`)The band saw skips on {badguy}`)!',
            'wearoff' => 'The band saw blade is worn out.',
            'schema' => $schema,
        ]],
        3 => ['Plasma Arc', [
            'startmsg' => '`^You strike the plasma arc and drive it through {badguy}.',
            'rounds' => 1,
            'minioncount' => 1,
            'minbadguydamage' => (int) round($attack * 1.5),
            'maxbadguydamage' => $attack * 3,
            'effectmsg' => 'The plasma arc cuts {badguy} for `^{damage}`) damage!',
            'schema' => $schema,
        ]],
        5 => ['Diamond Wire Saw', [
            'startmsg' => '`^You loop the diamond wire around {badguy} and start the saw.',
            'name' => '`^Diamond Wire Saw',
            'rounds' => 8,
            'minioncount' => 1,
            'minbadguydamage' => $level,
            'maxbadguydamage' => $level * 2 + 2,
            'effectmsg' => '`)The diamond wire cuts through {badguy}`) for `^{damage}`) damage.',
            'effectnodmgmsg' => '`)The wire slips on {badguy}`)!',
            'wearoff' => 'The wire saw has cut all the way through.',
            'schema' => $schema,
        ]],
    ];
}

function okgspeccutting_dohook(string $hookname, array $args): array
{
    global $session, $resline;
    $spec = 'CU';
    $name = 'Cutting';
    $ccode = '`^';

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
                output('Taking things apart until they fit in the box (%s)', "$ccode$name`0");
                rawoutput('</a><br>');
                addnav('', $link);
            }
            break;

        case 'set-specialty':
            if ($session['user']['specialty'] == $spec) {
                page_header($name);
                output('`^You have always taken things apart: clocks, bikes, the neighbour\'s moped. At OKG they pay you to do it, with real tools, and nobody asks you to put anything back together.');
            }
            break;

        case 'specialtycolor':
            $args[$spec] = $ccode;
            break;

        case 'specialtynames':
            $args[$spec] = translate_inline($name);
            break;

        case 'specialtymodules':
            $args[$spec] = 'okgspeccutting';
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
            foreach (okgspeccutting_moves() as $l => [$move]) {
                if ($uses >= $l) {
                    addnav(["$ccode • $move`7 (%s)`0", $l], $script . "op=fight&skill=$spec&l=$l", true);
                }
            }
            break;

        case 'apply-specialties':
            if (httpget('skill') == $spec) {
                $l = (int) httpget('l');
                $moves = okgspeccutting_moves();
                if (isset($moves[$l]) && (int) get_module_pref('uses') >= $l) {
                    apply_buff('cu' . $l, $moves[$l][1]);
                    set_module_pref('uses', (int) get_module_pref('uses') - $l);
                } else {
                    apply_buff('cu0', [
                        'startmsg' => 'Out of points, you try to cut {badguy} with a pocket knife. It does not go well.',
                        'rounds' => 1,
                        'schema' => 'module-okgspeccutting',
                    ]);
                }
            }
            break;
    }
    return $args;
}

function okgspeccutting_run(): void
{
}
