<?php

declare(strict_types=1);

/**
 * OKG event "Through the wall": a work order to core-drill or saw an opening
 * in a concrete wall of O1.
 *
 *  - Check the drawings and scan first: costs a turn (free for a Concrete
 *    Cutter, who has the rebar detector), always a clean cut, small reward.
 *  - Just cut: a bigger reward, or
 *      a live cable: a shock (half your hit points), two turns lost while the
 *      Electricians sort it out, and O1 runs on emergency lighting for
 *      everyone for a while (fights there are harder), or
 *      a water pipe: a flood, three turns lost mopping up and a soaked tool
 *      (weaker until the next day).
 *    Concrete Cutters cut cleanest; Electricians find the cables.
 *
 * It counts towards the daily limit of the nuclear events (HSE courses).
 */

require_once __DIR__ . '/nuclear/engine.php';

use Lotgd\Util\ScriptName;

function okgconcrete_getmoduleinfo(): array
{
    return [
        'name' => 'Through the wall (concrete cutting)',
        'version' => '1.0',
        'author' => 'Sanfeld',
        'category' => 'Forest Specials',
        'download' => '',
        'settings' => [
            'Through the wall,title',
            'times' => 'Times it has come up (all players),viewonly|0',
            'lastby' => 'Last came up for,viewonly|',
            'chance' => 'Chance (as the other O1 events),range,0,100,5|40',
            'minlevel' => 'Lowest level to get it,range,1,15,1|3',
            'blackoutminutes' => 'A cut cable: O1 on emergency lighting for (minutes),range,0,240,5|30',
            'blackoutharder' => 'Fights in O1 during a blackout are harder by %,range,0,50,5|15',
            'blackoutuntil' => 'O1 on emergency lighting until (unix time; 0 = power on),int|0',
            'blackoutby' => 'Who cut the cable,viewonly|',
        ],
        'prefs' => [
            'Through the wall,title',
            'seen' => 'Had it today,bool|0',
        ],
    ];
}

function okgconcrete_install(): bool
{
    module_addeventhook('forest', 'require_once("modules/nuclear/engine.php"); return nuclear_chance("okgconcrete");');
    module_addhook('newday');
    module_addhook('creatureencounter');
    module_addhook('forest-desc');
    return true;
}

function okgconcrete_uninstall(): bool
{
    return true;
}

/** Seconds left of the blackout in O1, 0 when the power is on. */
function okgconcrete_blackout(): int
{
    return max(0, (int) get_module_setting('blackoutuntil', 'okgconcrete') - time());
}

function okgconcrete_dohook(string $hookname, array $args): array
{
    switch ($hookname) {
        case 'newday':
            set_module_pref('seen', 0);
            break;

        case 'forest-desc':
            if (okgconcrete_blackout() > 0) {
                output("`n`^O1 runs on emergency lighting: %s`^ cut a live cable. Power is back in about %s minutes. Everything is harder to see.`0`n",
                    (string) get_module_setting('blackoutby'), (int) ceil(okgconcrete_blackout() / 60));
            }
            break;

        case 'creatureencounter':
            if (ScriptName::current() === 'forest' && okgconcrete_blackout() > 0) {
                $f = 1 + (int) get_module_setting('blackoutharder') / 100;
                $args['creatureattack'] = (int) round((float) $args['creatureattack'] * $f);
                output("`^Emergency lighting only: you can hardly see what you are cutting.`0`n");
            }
            break;
    }
    return $args;
}

/** [clean, cable] out of 100; the rest is a water pipe. */
function okgconcrete_odds(string $job): array
{
    return match ($job) {
        'Concrete Cutter' => [80, 10],
        'Electrician' => [60, 10],
        default => [50, 25],
    };
}

function okgconcrete_runevent(string $type, string $link = ''): void
{
    global $session;
    $from = $link !== '' ? $link : 'forest.php?';
    $session['user']['specialinc'] = 'module:okgconcrete';
    $job = (string) $session['user']['race'];
    $cutter = $job === 'Concrete Cutter';
    $level = max(1, (int) $session['user']['level']);
    $op = (string) httpget('op');

    if ($op !== '' && $op !== 'search') {
        debuglog("okgconcrete: chose $op");
    }
    switch ($op) {
        case '':
        case 'search':
            set_module_pref('seen', 1);
            // Counted and logged every time, whatever the player picks: walking away leaves no other trace.
            increment_module_setting('times', 1, 'okgconcrete');
            set_module_setting('lastby', \Lotgd\Sanitize::sanitize((string) $session['user']['name']) . ', ' . date('Y-m-d H:i'), 'okgconcrete');
            debuglog('okgconcrete: got the work order to cut through the wall');
            output("`7A work order is taped to the wall of %s: `&\"Open a penetration here for the new cable route. 300 mm core drill. Today.\"`n`n"
                . "`7The concrete is old, grey and forty years thick with secrets. Somewhere behind it run cables and pipes, and the drawings are from 1971.`0`n", nuclear_room());
            addnav('Through the wall');
            if ($cutter) {
                addnav('Scan with the rebar detector first', $from . 'op=scan');
            } else {
                addnav('Check the drawings and scan first (1 turn)', $from . 'op=scan');
            }
            addnav('Just cut', $from . 'op=cut');
            addnav('Leave it for the next shift', $from . 'op=leave');
            break;

        case 'leave':
            $session['user']['specialinc'] = '';
            output("`7You fold the work order and put it back. The next shift can have it.`0`n");
            addnav('Back to O1', 'forest.php');
            break;

        case 'scan':
            $session['user']['specialinc'] = '';
            if (!$cutter) {
                if ((int) $session['user']['turns'] < 1) {
                    output("`7You are out of time for today. The work order will wait.`0`n");
                    addnav('Back to O1', 'forest.php');
                    break;
                }
                $session['user']['turns']--;
            }
            $exp = $level * 10;
            $gold = $level * 25;
            $session['user']['experience'] += $exp;
            $session['user']['gold'] += $gold;
            output($cutter
                ? "`7Your rebar detector beeps along the wall: a cable bundle here, a drain pipe there. You mark them, set the core drill between them and cut a perfect hole.`n`n"
                : "`7You spend a while with the drawings and a borrowed scanner, mark a cable and a drain pipe on the wall, and cut between them. A perfect hole.`n`n");
            output("`^You gain %s experience and %s gold.`0`n", $exp, $gold);
            addnav('Back to O1', 'forest.php');
            break;

        case 'cut':
            $session['user']['specialinc'] = '';
            [$clean, $cable] = okgconcrete_odds($job);
            $roll = mt_rand(1, 100);
            if ($roll <= $clean) {
                $exp = $level * 25;
                $gold = $level * 60;
                $session['user']['experience'] += $exp;
                $session['user']['gold'] += $gold;
                output("`7The core drill bites, grinds and drops through. A clean core slides out onto the floor. Nothing behind it but more concrete.`n`n`^You gain %s experience and %s gold.`0`n", $exp, $gold);
            } elseif ($roll <= $clean + $cable) {
                $session['user']['hitpoints'] = max(1, (int) floor((int) $session['user']['hitpoints'] / 2));
                $session['user']['turns'] = max(0, (int) $session['user']['turns'] - 2);
                $minutes = (int) get_module_setting('blackoutminutes');
                if ($minutes > 0) {
                    set_module_setting('blackoutuntil', time() + $minutes * 60);
                    set_module_setting('blackoutby', (string) $session['user']['name']);
                }
                output("`\$BANG.`7 A blue flash, a smell of burnt insulation, and every light in %s goes out. The drill found a live cable.`n`n"
                    . "`7You sit on the floor until your hands stop shaking. The Electricians arrive, swearing, with torches.`n`n"
                    . "`\$You lose half your hit points and two turns.`0", nuclear_room());
                if ($minutes > 0) {
                    output("`\$ O1 runs on emergency lighting for everyone for the next %s minutes.`0", $minutes);
                }
                output_notl("`n");
                addnews('%s`7 drilled into a live cable. O1 is on emergency lighting.', $session['user']['name']);
                debuglog('okgconcrete: cut a live cable');
            } else {
                $session['user']['turns'] = max(0, (int) $session['user']['turns'] - 3);
                apply_buff('okgconcrete_wet', [
                    'name' => '`!Soaked tool',
                    'rounds' => -1,
                    'atkmod' => 0.9,
                    'roundmsg' => 'Your tool is still dripping.',
                    'schema' => 'module-okgconcrete',
                ]);
                output("`7The drill goes through, and so does the water: a pipe nobody drew sprays across the room. By the time it is valved off, the floor is a lake.`n`n"
                    . "`\$You lose three turns mopping up, and your %s`\$ is soaked until tomorrow.`0`n", $session['user']['weapon']);
                addnews('%s`7 drilled into a water pipe and flooded part of O1.', $session['user']['name']);
                debuglog('okgconcrete: cut a water pipe');
            }
            addnav('Back to O1', 'forest.php');
            break;

        default:
            $session['user']['specialinc'] = '';
            addnav('Back to O1', 'forest.php');
            break;
    }
}

function okgconcrete_run(): void
{
}
