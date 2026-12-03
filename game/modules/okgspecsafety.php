<?php

declare(strict_types=1);

/**
 * OKG specialty: Safety. The defence and healing specialty: the one who says stop.
 *
 * Works like the game's own specialties: skill levels earn use points, and
 * the points are spent in fights on four moves costing 1, 2, 3 and 5 points.
 * Installing it switches the fantasy specialties off (Dark Arts, Thieving
 * Skills, Mystical Powers, Chicken Mage); players without an OKG specialty
 * choose one on their next new day.
 */

use Lotgd\MySQL\Database;

function okgspecsafety_getmoduleinfo(): array
{
    return [
        'name' => 'Specialty - Safety (OKG)',
        'author' => 'Sanfeld',
        'version' => '1.0',
        'download' => '',
        'category' => 'Specialties',
        'prefs' => [
            'Specialty - Safety User Prefs,title',
            'skill' => 'Skill points in Safety,int|0',
            'uses' => 'Uses of Safety allowed,int|0',
        ],
    ];
}

function okgspecsafety_install(): bool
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

function okgspecsafety_uninstall(): bool
{
    Database::query('UPDATE ' . Database::prefix('accounts') . " SET specialty = '' WHERE specialty = 'SF'");
    return true;
}

/** level => [name, buff] */
function okgspecsafety_moves(): array
{
    global $session;
    $level = (int) $session['user']['level'];
    $attack = (int) $session['user']['attack'];
    $schema = 'module-okgspecsafety';
    return [
        1 => ['STARK', [
            'startmsg' => '`@STARK: Stop. Think. Act. React. Communicate.',
            'name' => '`@STARK',
            'rounds' => 2,
            'badguyatkmod' => 0,
            'roundmsg' => 'You stop and think before you move: {badguy} gets no chance to hurt you.',
            'wearoff' => 'You are back in the work.',
            'schema' => $schema,
        ]],
        2 => ['Toolbox Talk', [
            'startmsg' => '`@You call a quick toolbox talk and the crew sorts out the risks.',
            'name' => '`@Toolbox Talk',
            'rounds' => 5,
            'regen' => $level,
            'effectmsg' => 'You recover `^{damage}`) health.',
            'effectnodmgmsg' => 'You have no injuries to look after.',
            'wearoff' => 'The toolbox talk is over.',
            'schema' => $schema,
        ]],
        3 => ['Lockout / Tagout', [
            'startmsg' => '`@You isolate every energy source and hang your padlock and tag.',
            'name' => '`@Lockout / Tagout',
            'rounds' => 5,
            'badguydmgmod' => 0.5,
            'roundmsg' => 'With the energy isolated, {badguy} only does half damage.',
            'wearoff' => 'The lockout is lifted.',
            'schema' => $schema,
        ]],
        5 => ['Stop Work', [
            'startmsg' => '`@You call STOP WORK. Everything stops.',
            'name' => '`@Stop Work',
            'rounds' => 5,
            'badguyatkmod' => 0,
            'roundmsg' => 'Work is stopped: {badguy} cannot attack.',
            'wearoff' => 'Work starts again.',
            'schema' => $schema,
        ]],
    ];
}

function okgspecsafety_dohook(string $hookname, array $args): array
{
    global $session, $resline;
    $spec = 'SF';
    $name = 'Safety';
    $ccode = '`@';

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
                output('Always the first to ask "is this safe?" (%s)', "$ccode$name`0");
                rawoutput('</a><br>');
                addnav('', $link);
            }
            break;

        case 'set-specialty':
            if ($session['user']['specialty'] == $spec) {
                page_header($name);
                output('`@Every crew needs one: the one who reads the work permit, checks the PPE and says stop when something is wrong. That is you. People roll their eyes, and then they go home with all their fingers.');
            }
            break;

        case 'specialtycolor':
            $args[$spec] = $ccode;
            break;

        case 'specialtynames':
            $args[$spec] = translate_inline($name);
            break;

        case 'specialtymodules':
            $args[$spec] = 'okgspecsafety';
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
            foreach (okgspecsafety_moves() as $l => [$move]) {
                if ($uses >= $l) {
                    addnav(["$ccode • $move`7 (%s)`0", $l], $script . "op=fight&skill=$spec&l=$l", true);
                }
            }
            break;

        case 'apply-specialties':
            if (httpget('skill') == $spec) {
                $l = (int) httpget('l');
                $moves = okgspecsafety_moves();
                if (isset($moves[$l]) && (int) get_module_pref('uses') >= $l) {
                    apply_buff('sf' . $l, $moves[$l][1]);
                    set_module_pref('uses', (int) get_module_pref('uses') - $l);
                } else {
                    apply_buff('sf0', [
                        'startmsg' => 'Out of points, you shout "careful!" at {badguy}. It is not impressed.',
                        'rounds' => 1,
                        'schema' => 'module-okgspecsafety',
                    ]);
                }
            }
            break;
    }
    return $args;
}

function okgspecsafety_run(): void
{
}
