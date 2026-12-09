<?php

declare(strict_types=1);

/**
 * Shared engine for the nuclear-history forest events (Chernobyl, Three Mile
 * Island, Forsmark, Barsebäck, Fukushima, the Dragon's Tail).
 *
 * Each event module describes itself as data (nuclear_<module>_event()) and
 * calls the engine for its chance, hooks, forest steps and debrief.
 *
 * How an event plays:
 *  - a forest hook (follow / walk away), then an entry scene;
 *  - stages: each option adds danger (0 safe, 1 half-measure, 2+ risky);
 *    an option may end the event at once ('end' => 'saved');
 *  - the gate: below the danger threshold the plant is saved, otherwise the
 *    disaster happens, whatever is pressed then. The gate may offer a few
 *    last buttons (AZ-5...), each worth some honour;
 *  - optional aftermath stages add honour, which sets the penalty and news;
 *  - a debrief page compares each choice with what really happened.
 *
 * How many of these a player can have per game day is set in the
 * "Nuclear events: daily limit" module (nuclearevents.php; 1 if it isn't
 * active). Each event happens at most once a day. A new event must be added
 * to NUCLEAR_EVENTS so it counts towards the limit.
 */

use Lotgd\Random;

const NUCLEAR_EVENTS = ['chernobyl', 'threemile', 'forsmark', 'barseback', 'fukushima', 'dragonstail', 'okgconcrete', 'okgasbestos'];

/** Module info shared by all the events. */
function nuclear_moduleinfo(string $name, array $defaults): array
{
    $d = $defaults + ['chance' => 40, 'minlevel' => 3, 'danger' => 4, 'hp' => 1];
    return [
        'name' => $name,
        'version' => '1.0',
        'author' => 'Sanfeld',
        'category' => 'Forest Specials',
        'download' => '',
        'settings' => [
            $name . ',title',
            'chance' => 'How likely compared with other forest events (100 = as likely as most),range,0,500,10|' . $d['chance'],
            'minlevel' => 'Lowest level that can find it,range,1,15,1|' . $d['minlevel'],
            'danger' => 'Risk points that cause the disaster (a risky choice is 2),range,1,12,1|' . $d['danger'],
            'hp' => 'Permanent max hit points for preventing it (double for a perfect run),range,0,5,1|' . $d['hp'],
            'carrydk' => 'Do those max hit points carry across dragon kills?,bool|1',
        ],
        'prefs' => [
            $name . ',title',
            'seen' => 'Found it today?,bool|0',
            'danger' => 'Risk points in the current run,int|0',
            'run' => 'Choices in the current run (JSON),viewonly|',
            'saves' => 'Times prevented,int|0',
            'meltdowns' => 'Times it went wrong,int|0',
            'extrahps' => 'Max hit points gained here,int|0',
        ],
    ];
}

function nuclear_install(string $module): bool
{
    module_addeventhook('forest', 'require_once("modules/nuclear/engine.php"); return nuclear_chance("' . $module . '");');
    module_addhook('newday');
    module_addhook('hprecalc');
    return true;
}

/** How many nuclear events a player may have per game day. */
function nuclear_perday(): int
{
    if (!is_module_active('nuclearevents')) {
        return 1;
    }
    return max(0, (int) get_module_setting('perday', 'nuclearevents'));
}

/** OKG: the events are HSE refresher courses (setting in Nuclear events, on by default). */
function nuclear_hse(): bool
{
    if (!is_module_active('nuclearevents')) {
        return true;
    }
    $v = get_module_setting('hse', 'nuclearevents');
    return $v === null || $v === '' ? true : (bool) $v;
}

/** The course title: the event module's own name. */
function nuclear_title(array $ev): string
{
    $f = $ev['module'] . '_getmoduleinfo';
    return function_exists($f) ? (string) ($f()['name'] ?? $ev['module']) : $ev['module'];
}

/** Where the player is working in O1 today. */
function nuclear_room(): string
{
    global $session;
    if (!function_exists('okgplant_rooms') && is_module_active('okgplant')) {
        injectmodule('okgplant');
    }
    if (function_exists('okgplant_rooms')) {
        $rooms = okgplant_rooms();
        return $rooms[max(1, min(16, (int) $session['user']['level']))][0] ?? 'the plant';
    }
    return 'the plant';
}

/** 0 if this event was seen today, the daily limit is reached or the player is too low; else the chance. */
function nuclear_chance(string $module): int
{
    global $session;
    if ((int) get_module_pref('seen', $module) === 1) {
        return 0;
    }
    $today = 0;
    foreach (NUCLEAR_EVENTS as $m) {
        if (is_module_active($m) && (int) get_module_pref('seen', $m) === 1) {
            $today++;
        }
    }
    if ($today >= nuclear_perday()) {
        return 0;
    }
    if ((int) $session['user']['level'] < (int) get_module_setting('minlevel', $module)) {
        return 0;
    }
    return (int) get_module_setting('chance', $module);
}

function nuclear_dohook(string $hookname, array $args): array
{
    switch ($hookname) {
        case 'newday':
            set_module_pref('seen', 0);
            break;
        case 'hprecalc':
            $args['total'] -= (int) get_module_pref('extrahps');
            if (!get_module_setting('carrydk')) {
                $args['extra'] -= (int) get_module_pref('extrahps');
                set_module_pref('extrahps', 0);
            }
            break;
    }
    return $args;
}

/* ------------------------------------------------------------------------ */

function nuclear_runlog(): array
{
    $log = json_decode((string) get_module_pref('run'), true);
    return is_array($log) ? $log : [];
}

function nuclear_log(string $key, array $entry): void
{
    $log = nuclear_runlog();
    $log[$key] = $entry;
    set_module_pref('run', (string) json_encode($log));
}

/** Replaces %weapon% and %name% in event text. */
function nuclear_text(string $text): string
{
    global $session;
    return strtr($text, [
        '%weapon%' => (string) $session['user']['weapon'] . '`7',
        '%name%' => (string) $session['user']['name'] . '`7',
    ]);
}

function nuclear_say(string $text): void
{
    output_notl('%s', nuclear_text($text));
}

/** Adds the options of a stage as nav links, in random order. */
function nuclear_options(string $from, string $op, array $options, string $extra = ''): void
{
    $order = array_keys($options);
    shuffle($order);
    addnav('Decide');
    foreach ($order as $i) {
        addnav($options[$i][0], $from . 'op=' . $op . $extra . '&pick=' . $i);
    }
}

function nuclear_stage(array $ev, string $from, int $n): void
{
    $s = $ev['stages'][$n];
    nuclear_say("`c`b`7{$s['time']}`b`c`n");
    nuclear_say("`7{$s['scene']}`n`n`^What do you do?`0");
    nuclear_options($from, 'stage', $s['options'], '&n=' . $n);
}

function nuclear_after(array $ev, string $from, int $n, int $honour): void
{
    $a = $ev['after'][$n];
    nuclear_say("`n`n`7{$a['scene']}`n`n`^What do you do?`0");
    nuclear_options($from, 'after', $a['options'], '&n=' . $n . '&h=' . $honour);
}

/** The forest steps of an event. */
function nuclear_runevent(array $ev, string $from): void
{
    global $session;
    $from = $from !== '' ? $from : 'forest.php?';
    $session['user']['specialinc'] = 'module:' . $ev['module'];
    $op = (string) httpget('op');
    $pick = (int) httpget('pick');
    $stages = $ev['stages'];
    $last = max(array_keys($stages));

    switch ($op) {
        case '':
        case 'search':
            set_module_pref('seen', 1);
            if (nuclear_hse()) {
                nuclear_say(sprintf("`7You are on your way into %s when someone in a green HSE helmet steps out of a side door, taps your dark blue helmet and checks your badge against a clipboard.`n`n"
                    . "`&\"Your refresher course is overdue. In here, please. You can't go on until it's done.\"`n`n"
                    . "`7The side room has a projector, a jug of coffee that has seen better days and a laminated sign on the door: `^Today's course: %s.`7 "
                    . "Pass it and you go back to work. Fail it and HSE keeps your access badge until tomorrow.", nuclear_room(), nuclear_title($ev)));
                addnav('HSE course');
                addnav('Sit down and start the course', $from . 'op=enter');
                break;
            }
            nuclear_say("`7{$ev['hook']['text']}");
            addnav('Something is wrong');
            addnav($ev['hook']['follow'], $from . 'op=enter');
            addnav($ev['hook']['leave'], $from . 'op=flee');
            break;

        case 'flee':
            $session['user']['specialinc'] = '';
            nuclear_say("`7{$ev['hook']['fled']}");
            break;

        case 'enter':
            set_module_pref('danger', 0);
            set_module_pref('run', '[]');
            if (nuclear_hse()) {
                nuclear_say("`7The lights go down and the instructor clicks to the first slide: `&\"This happened. You are on shift that day. Every choice you make, make it as if it were real.\"`n`n");
            }
            nuclear_say("`7{$ev['enter']}`n`n");
            nuclear_stage($ev, $from, min(array_keys($stages)));
            break;

        case 'stage':
            $n = (int) httpget('n');
            if (!isset($stages[$n]['options'][$pick])) {
                nuclear_stage($ev, $from, min(array_keys($stages)));
                break;
            }
            $o = $stages[$n]['options'][$pick];
            nuclear_log((string) $n, ['label' => $o[0], 'danger' => $o[1], 'real' => !empty($o[2])]);
            set_module_pref('danger', (int) get_module_pref('danger') + (int) $o[1]);
            nuclear_say("`c`b`7{$stages[$n]['time']}`b`c`n`7{$o[3]}`n`n");
            if (($o[4] ?? '') === 'saved') {
                nuclear_saved($ev, 'stage ' . $n);
                break;
            }
            addnav('Carry on');
            if ($n < $last) {
                addnav($stages[$n]['next'] ?? 'Next', $from . 'op=next&n=' . ($n + 1));
            } else {
                addnav($ev['gate']['label'], $from . 'op=gate');
            }
            break;

        case 'next':
            $n = (int) httpget('n');
            nuclear_stage($ev, $from, isset($stages[$n]) ? $n : min(array_keys($stages)));
            break;

        case 'gate':
            $g = $ev['gate'];
            nuclear_say("`c`b`7{$g['time']}`b`c`n`7{$g['text']}`n`n");
            if ((int) get_module_pref('danger') < (int) get_module_setting('danger')) {
                nuclear_say("`7{$g['safe']}`n`n");
                nuclear_saved($ev, 'gate');
                break;
            }
            nuclear_say("`7{$g['fail']}");
            if (!empty($g['buttons'])) {
                addnav('Now');
                foreach ($g['buttons'] as $i => $b) {
                    addnav($b[0], $from . 'op=disaster&pick=' . $i);
                }
            } else {
                addnav('Carry on');
                addnav($g['onward'] ?? 'And then...', $from . 'op=disaster&pick=-1');
            }
            break;

        case 'disaster':
            if ((int) get_module_pref('danger') < (int) get_module_setting('danger')) {
                $session['user']['specialinc'] = '';
                break;
            }
            $d = $ev['disaster'];
            $honour = 0;
            $b = $ev['gate']['buttons'][$pick] ?? null;
            nuclear_say("`c`b`\${$d['time']}`b`c`n");
            if ($b !== null) {
                nuclear_say("`7{$b[1]}`n`n");
                $honour = (int) ($b[2] ?? 0);
                nuclear_log('gate', ['label' => $b[0], 'danger' => $honour ? 0 : 2, 'real' => !empty($b[3])]);
            }
            nuclear_say("{$d['text']}");
            nuclear_log('disaster', ['label' => '', 'danger' => 2]);
            set_module_pref('meltdowns', (int) get_module_pref('meltdowns') + 1);
            set_module_pref('danger', 0);
            if (!empty($ev['after'])) {
                nuclear_say("`n`n`7There are decisions left.");
                nuclear_after($ev, $from, 1, $honour);
            } else {
                nuclear_lost($ev, $honour);
            }
            break;

        case 'after':
            $n = (int) httpget('n');
            $honour = max(0, (int) httpget('h'));
            if (!isset($ev['after'][$n]['options'][$pick])) {
                nuclear_after($ev, $from, 1, 0);
                break;
            }
            $o = $ev['after'][$n]['options'][$pick];
            $honour += (int) $o[1];
            nuclear_log('a' . $n, ['label' => $o[0], 'danger' => $o[1] ? 0 : 2, 'real' => !empty($o[2])]);
            nuclear_say("`7{$o[3]}`n`n");
            if (isset($ev['after'][$n + 1])) {
                addnav('Carry on');
                addnav('Next', $from . 'op=afternext&n=' . ($n + 1) . '&h=' . $honour);
            } else {
                nuclear_lost($ev, $honour);
            }
            break;

        case 'afternext':
            $n = (int) httpget('n');
            nuclear_after($ev, $from, isset($ev['after'][$n]) ? $n : 1, max(0, (int) httpget('h')));
            break;

        default:
            $session['user']['specialinc'] = '';
            nuclear_say("`7The place shimmers and is gone. Only the trees, and a faint metallic taste.");
            break;
    }
}

/** The highest honour a player can earn in this event. */
function nuclear_maxhonour(array $ev): int
{
    $max = 0;
    foreach ($ev['gate']['buttons'] ?? [] as $b) {
        $max = max($max, (int) ($b[2] ?? 0));
    }
    foreach ($ev['after'] ?? [] as $a) {
        $max += max(array_map(fn($o) => (int) $o[1], $a['options']));
    }
    return $max;
}

/** Prevented: big rewards. */
function nuclear_saved(array $ev, string $how): void
{
    global $session;
    $w = $ev['win'];
    $size = (float) ($w['size'] ?? 1.0);
    $perfect = (int) get_module_pref('danger') === 0;
    $level = (int) $session['user']['level'];
    $hp = (int) get_module_setting('hp') * ($perfect ? 2 : 1);
    $gems = (int) round((Random::eRand(4, 6) + ($perfect ? 2 : 0)) * $size);
    $gold = (int) round((150 * $level + Random::eRand(0, 100)) * $size);
    $exp = 0;
    if (function_exists('exp_for_next_level')) {
        $need = exp_for_next_level($level, (int) $session['user']['dragonkills']) - (int) $session['user']['experience'];
        $exp = (int) round(0.25 * max(0, $need) * $size);
    }
    $exp = max($exp, (int) round(50 * $level * $size));

    $session['user']['maxhitpoints'] += $hp;
    $session['user']['hitpoints'] += $hp;
    $session['user']['gems'] += $gems;
    $session['user']['gold'] += $gold;
    $session['user']['experience'] += $exp;
    set_module_pref('extrahps', (int) get_module_pref('extrahps') + $hp);
    set_module_pref('saves', (int) get_module_pref('saves') + 1);
    debuglog("prevented {$ev['module']} ($how): +$hp max hp, +$gems gems, +$gold gold, +$exp exp");

    nuclear_say("`n`@`b{$w['banner']}`b`0`n`n`7{$w['text']}`n`n");
    if ($perfect) {
        output("`^A perfect run: not one risky decision.`n");
    }
    if ($hp > 0) {
        output("`^Your maximum hit points rise permanently by %s.`n", $hp);
    }
    nuclear_say(sprintf("`^%s`n", sprintf($w['loot'], "`5{$gems} gems`^", "`^{$gold} gold`^")));
    output("`^You gain `#%s experience`^.`0`n", $exp);
    if (nuclear_hse()) {
        output("`n`@HSE signs your training record: `bcourse passed`b%s. You get your badge back and return to work.`0`n", $perfect ? ', with full marks' : '');
        set_module_pref('hsepassed', (int) get_module_pref('hsepassed') + 1);
        addnews('%s passed the HSE course "' . nuclear_title($ev) . '"' . ($perfect ? ' with full marks.' : '.'), $session['user']['name']);
    } else {
        addnews($perfect ? $w['news'][1] : $w['news'][0], $session['user']['name']);
    }

    addnav('Afterwards');
    addnav('What really happened?', 'runmodule.php?module=' . $ev['module'] . '&op=debrief');
    addnav('Back to the forest', 'forest.php');
    $session['user']['specialinc'] = '';
}

/** It went wrong. Honour (out of the maximum) sets the price and the news. */
function nuclear_lost(array $ev, int $honour): void
{
    global $session;
    $l = $ev['lose'];
    $max = nuclear_maxhonour($ev);
    $grade = $max > 0 ? ($honour >= $max ? 2 : ($honour > 0 ? 1 : 0)) : 0;
    $lost_gold = (int) $session['user']['gold'];
    $lost_exp = (int) round((int) $session['user']['experience'] * [0 => 0.15, 1 => 0.10, 2 => 0.05][$grade]);
    $lost_gems = 0;
    if ($grade === 2) {
        $lost_gold = 0;
    } elseif ($grade === 0) {
        $lost_gems = min(2, (int) $session['user']['gems']);
    }

    if (nuclear_hse()) {
        // OKG: nobody dies on a course. HSE keeps your badge until tomorrow.
        $lost_exp = (int) round((int) $session['user']['experience'] * [0 => 0.06, 1 => 0.04, 2 => 0.02][$grade]);
        $text = str_replace('`bYOU ARE DEAD.`b', '`bIN THE SCENARIO, YOU DID NOT SURVIVE.`b', $l['text']);
        nuclear_say("`n`n`7The screen goes red.`n`n{$text}`n`n`7{$l['grade'][$grade]}`n");
        output("`n`\$`bCourse failed.`b`0 `7The instructor turns the lights back on and holds out a hand for your access badge. `&\"You can have it back tomorrow. Read the material tonight.\"`7 You go home for the day.`0`n");
        set_module_pref('hsefailed', (int) get_module_pref('hsefailed') + 1);
        addnews('%s failed the HSE course "' . nuclear_title($ev) . '" and was sent home for the day.', $session['user']['name']);
        $session['user']['experience'] = max(0, (int) $session['user']['experience'] - $lost_exp);
        $session['user']['turns'] = 0;
        debuglog("failed HSE course {$ev['module']} (honour $honour/$max): -$lost_exp exp, sent home");
        output("`n`\$You lose %s experience and all your work in O1 for today.`0", $lost_exp);
        addnav('Afterwards');
        addnav('What really happened?', 'runmodule.php?module=' . $ev['module'] . '&op=debrief');
        addnav('Go home', 'village.php');
        $session['user']['specialinc'] = '';
        return;
    }
    nuclear_say("`n`n{$l['text']}`n`n`7{$l['grade'][$grade]}`n");
    addnews($l['news'][$grade], $session['user']['name']);

    $session['user']['gold'] -= $lost_gold;
    $session['user']['gems'] -= $lost_gems;
    $session['user']['experience'] = max(0, (int) $session['user']['experience'] - $lost_exp);
    $extra = '';
    if (($l['type'] ?? 'death') === 'death') {
        $session['user']['hitpoints'] = 0;
        $session['user']['alive'] = false;
    } else {
        $session['user']['turns'] = 0;
        $extra = ' and all your forest fights for today';
    }
    debuglog("lost {$ev['module']} (honour $honour/$max): -$lost_gold gold, -$lost_gems gems, -$lost_exp exp");

    $parts = [sprintf('%d gold', $lost_gold), sprintf('%d experience', $lost_exp)];
    if ($lost_gems) {
        $parts[] = sprintf('%d gems', $lost_gems);
    }
    output("`n`\$You lose %s%s.`0", implode(', ', $parts), $extra);
    addnav('Afterwards');
    addnav('What really happened?', 'runmodule.php?module=' . $ev['module'] . '&op=debrief');
    if ($session['user']['alive']) {
        addnav('Back to the forest', 'forest.php');
    } else {
        addnav('Daily News', 'news.php');
    }
    $session['user']['specialinc'] = '';
}

/** The debrief page: your choices next to history. */
function nuclear_debrief(array $ev): void
{
    global $session;
    page_header('What really happened');
    $log = nuclear_runlog();
    $mark = fn(array $e) => ((int) $e['danger'] === 0 ? '`@' : ((int) $e['danger'] === 1 ? '`^' : '`$'))
        . $e['label'] . '`7' . (!empty($e['real']) ? ' `&(this is what they did)`7' : '');

    nuclear_say("`c`b`&What really happened`b`c`n`7{$ev['debrief']['intro']}`n`n");
    foreach ($ev['stages'] as $n => $s) {
        if (!isset($log[(string) $n])) {
            continue;
        }
        nuclear_say("`b`7{$s['time']}`b`n`7You: " . $mark($log[(string) $n]) . "`n`7Really: `&{$s['history']}`7`n`n");
    }
    if (isset($log['disaster'])) {
        nuclear_say("`b`7{$ev['disaster']['time']}`b`n");
        if (isset($log['gate'])) {
            nuclear_say("`7You: " . $mark($log['gate']) . "`n");
        }
        nuclear_say("`7Really: `&{$ev['debrief']['disaster']}`7`n`n");
        foreach ($ev['after'] ?? [] as $n => $a) {
            if (isset($log['a' . $n])) {
                nuclear_say("`7You: " . $mark($log['a' . $n]) . "`n`7Really: `&{$a['history']}`7`n`n");
            }
        }
    }
    nuclear_say("`7{$ev['debrief']['closing']}`0");
    set_module_pref('run', '[]');

    if ($session['user']['alive']) {
        addnav('Return');
        addnav('Back to the forest', 'forest.php');
    } else {
        addnav('Daily News', 'news.php');
    }
    page_footer();
}
