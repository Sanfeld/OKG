<?php

declare(strict_types=1);

/**
 * OKG event "The packed penetration": a pipe through a wall with old packing
 * around it that might be asbestos.
 *
 *  - Build a tent and wear extra PPE: costs turns (one for Asbestos
 *    Abatement, two for everyone else), always safe, a reward and a good
 *    word in the news.
 *  - Risk it: pull the packing out without a tent. More reward when it goes
 *    well (Asbestos Abatement 85%, Radiation Protection 60%, others 50%).
 *    When it does not, O1 is SEALED for everyone:
 *      - nobody can work in O1; anyone there is walked out;
 *      - "Join the asbestos cleanup" at the Plant Gate: every turn spent
 *        there fills a shared bar (Asbestos Abatement and Cleaners count
 *        double) and pays
 *        a little; when the bar is full, an air measurement reopens O1;
 *      - how much cleanup is needed is a setting: a fixed number of turns
 *        (30 by default) or turns per active player; changes count at once;
 *      - safety net: O1 reopens by itself after 12 hours (a setting);
 *      - the player who caused it must pass the HSE course "Asbestos
 *        awareness" before working in O1 again (one try per game day).
 *  - Walk away and report it.
 *
 * Staff can reopen O1 at once: untick "O1 sealed" in this module's settings.
 * It counts towards the daily limit of the nuclear events (HSE courses).
 */

require_once __DIR__ . '/nuclear/engine.php';

use Lotgd\MySQL\Database;
use Lotgd\Redirect;
use Lotgd\Util\ScriptName;

function okgasbestos_getmoduleinfo(): array
{
    return [
        'name' => 'The packed penetration (asbestos)',
        'version' => '1.0',
        'author' => 'Sanfeld',
        'category' => 'Forest Specials',
        'download' => '',
        'settings' => [
            'The packed penetration,title',
            'times' => 'Times it has come up (all players),viewonly|0',
            'lastby' => 'Last came up for,viewonly|',
            'chance' => 'Chance (as the other O1 events),range,0,100,5|40',
            'minlevel' => 'Lowest level to get it,range,1,15,1|3',
            'Asbestos cleanup (changes count at once / also for a sealed O1),title',
            'targetmode' => 'How much cleanup is needed,enum,fixed,A fixed number of turns,perplayer,Turns per player active in the last day|fixed',
            'fixedturns' => 'Fixed: turns of cleanup needed in total,range,5,200,5|30',
            'perplayer' => 'Per player: turns of cleanup per active player,range,1,50,1|6',
            'safetyhours' => 'Safety net: O1 reopens by itself after this many hours,range,1,72,1|12',
            'O1 sealed (untick to reopen O1 at once),title',
            'sealed' => 'O1 sealed with asbestos?,bool|0',
            'sealedat' => 'Sealed at (unix time),int|0',
            'sealedby' => 'Sealed by,viewonly|',
            'progress' => 'Cleanup done (turns),int|0',
            'active' => 'Players active when it was sealed,viewonly|0',
        ],
        'prefs' => [
            'The packed penetration,title',
            'seen' => 'Had it today,bool|0',
            'course' => 'Must pass the asbestos HSE course before O1,bool|0',
            'coursefailed' => 'Failed the course today,bool|0',
            'courseq' => 'Course questions (internal),viewonly|',
            'helped' => 'Cleanup turns in this sealing,int|0',
        ],
    ];
}

function okgasbestos_install(): bool
{
    module_addeventhook('forest', 'require_once("modules/okgasbestos.php"); return okgasbestos_chance();');
    module_addhook('newday');
    module_addhook('everyhit');
    module_addhook('village');
    return true;
}

function okgasbestos_uninstall(): bool
{
    return true;
}

function okgasbestos_chance(): int
{
    return okgasbestos_sealed() ? 0 : nuclear_chance('okgasbestos');
}

/** Is O1 sealed? Reopens by itself once the safety net time has passed. */
function okgasbestos_sealed(): bool
{
    if (!get_module_setting('sealed', 'okgasbestos')) {
        return false;
    }
    if ((int) get_module_setting('progress', 'okgasbestos') >= okgasbestos_target()) {
        // The target was lowered below the work already done.
        okgasbestos_reopen('The cleanup was enough after all: the air measurements came back clean, and O1 was reopened.');
        return false;
    }
    if (okgasbestos_secondsleft() <= 0) {
        okgasbestos_reopen('The air measurements came back clean on their own, and O1 was reopened.');
        return false;
    }
    return true;
}

/** Seconds until the safety net reopens O1 by itself. */
function okgasbestos_secondsleft(): int
{
    $hours = max(1, (int) get_module_setting('safetyhours', 'okgasbestos'));
    return (int) get_module_setting('sealedat', 'okgasbestos') + $hours * 3600 - time();
}

/** Turns of cleanup needed, from the settings as they are now. */
function okgasbestos_target(): int
{
    if ((string) get_module_setting('targetmode', 'okgasbestos') === 'perplayer') {
        $active = max(1, (int) get_module_setting('active', 'okgasbestos'));
        return max(1, $active * max(1, (int) get_module_setting('perplayer', 'okgasbestos')));
    }
    return max(1, (int) get_module_setting('fixedturns', 'okgasbestos'));
}

function okgasbestos_reopen(string $why): void
{
    set_module_setting('sealed', 0, 'okgasbestos');
    set_module_setting('progress', 0, 'okgasbestos');
    Database::query('DELETE FROM ' . Database::prefix('module_userprefs') . " WHERE modulename = 'okgasbestos' AND setting = 'helped'");
    addnews('`@O1 IS OPEN AGAIN.`0 `7%s', $why);
}

function okgasbestos_seal(): void
{
    global $session;
    $acc = Database::prefix('accounts');
    $row = Database::fetchAssoc(Database::query("SELECT COUNT(*) AS n FROM $acc WHERE laston > '" . date('Y-m-d H:i:s', time() - 86400) . "'"));
    $active = max(1, (int) ($row['n'] ?? 1));
    set_module_setting('sealed', 1, 'okgasbestos');
    set_module_setting('sealedat', time(), 'okgasbestos');
    set_module_setting('sealedby', (string) $session['user']['name'], 'okgasbestos');
    set_module_setting('progress', 0, 'okgasbestos');
    set_module_setting('active', $active, 'okgasbestos');
    Database::query('DELETE FROM ' . Database::prefix('module_userprefs') . " WHERE modulename = 'okgasbestos' AND setting = 'helped'");
    set_module_pref('course', 1, 'okgasbestos');
    addnews('`$ASBESTOS IN O1.`0 %s`7 pulled out old packing without a tent. O1 is sealed until it is cleaned up.', $session['user']['name']);
    debuglog('okgasbestos: sealed O1');
}

function okgasbestos_dohook(string $hookname, array $args): array
{
    global $session;

    switch ($hookname) {
        case 'newday':
            set_module_pref('seen', 0);
            set_module_pref('coursefailed', 0);
            break;

        case 'everyhit':
            // O1 sealed, or HSE first: nobody works in O1. Anyone there is walked out.
            if (empty($session['user']['loggedin']) || ScriptName::current() !== 'forest'
                || ($session['user']['specialinc'] ?? '') === 'module:okgasbestos') {
                break;
            }
            if (okgasbestos_sealed()) {
                $session['user']['specialinc'] = '';
                Redirect::redirect('runmodule.php?module=okgasbestos&op=sealed');
            }
            if (get_module_pref('course')) {
                Redirect::redirect('runmodule.php?module=okgasbestos&op=course');
            }
            break;

        case 'village':
            $sealed = okgasbestos_sealed();
            if ($sealed || get_module_pref('course')) {
                blocknav('forest.php');
                tlschema($args['schemas']['fightnav']);
                addnav($args['fightnav']);
                tlschema();
                if ($sealed) {
                    addnav('`$O1 SEALED: asbestos cleanup`0', 'runmodule.php?module=okgasbestos&op=sealed');
                }
                if (get_module_pref('course')) {
                    addnav('`@HSE: Asbestos awareness course`0', 'runmodule.php?module=okgasbestos&op=course');
                }
            }
            break;
    }
    return $args;
}

/** Chance (out of 100) that pulling the packing out without a tent goes well. */
function okgasbestos_odds(string $job): int
{
    return match ($job) {
        'Asbestos Abatement' => 85,
        'Radiation Protection' => 60,
        default => 50,
    };
}

function okgasbestos_runevent(string $type, string $link = ''): void
{
    global $session;
    $from = $link !== '' ? $link : 'forest.php?';
    $session['user']['specialinc'] = 'module:okgasbestos';
    $job = (string) $session['user']['race'];
    $abatement = $job === 'Asbestos Abatement';
    $tent = $abatement ? 1 : 2;
    $level = max(1, (int) $session['user']['level']);
    $op = (string) httpget('op');

    if ($op !== '' && $op !== 'search') {
        debuglog("okgasbestos: chose $op");
    }
    switch ($op) {
        case '':
        case 'search':
            set_module_pref('seen', 1);
            // Counted and logged every time, whatever the player picks: walking away leaves no other trace.
            increment_module_setting('times', 1, 'okgasbestos');
            set_module_setting('lastby', \Lotgd\Sanitize::sanitize((string) $session['user']['name']) . ', ' . date('Y-m-d H:i'), 'okgasbestos');
            debuglog('okgasbestos: found the packed penetration');
            output("`7Behind a pipe in %s you find a penetration through the wall. Around the pipe, packed into the gap, is something grey-white and fibrous, crumbling at the edges.`n`n"
                . "`7Old insulation. From the seventies. It could be asbestos.`0`n", nuclear_room());
            if ($abatement) {
                output("`#You have seen a hundred of these. You know exactly what it is, and exactly how to take it out.`0`n");
            }
            addnav('The packed penetration');
            addnav(sprintf('Build a tent, extra PPE (%d %s)', $tent, $tent === 1 ? 'turn' : 'turns'), $from . 'op=tent');
            addnav('Risk it: pull it out without a tent', $from . 'op=risk');
            addnav('Walk away and report it', $from . 'op=report');
            break;

        case 'report':
            $session['user']['specialinc'] = '';
            output("`7You tape off the area, hang a warning sign and call it in. Somebody with the right PPE will deal with it. Not today's hero, but not today's problem either.`0`n");
            $session['user']['experience'] += $level * 5;
            output("`^You gain %s experience.`0`n", $level * 5);
            addnav('Back to O1', 'forest.php');
            break;

        case 'tent':
            $session['user']['specialinc'] = '';
            if ((int) $session['user']['turns'] < $tent) {
                output("`7You have no time left for a tent today. You tape it off and report it instead.`0`n");
                addnav('Back to O1', 'forest.php');
                break;
            }
            $session['user']['turns'] -= $tent;
            $exp = (int) round($level * 20 * ($abatement ? 1.5 : 1));
            $gold = (int) round($level * 40 * ($abatement ? 1.5 : 1));
            $session['user']['experience'] += $exp;
            $session['user']['gold'] += $gold;
            output("`7You build a tent of plastic sheeting around the penetration, start the negative-pressure unit and check it holds. Full PPE, mask on. "
                . "You wet the packing, take it out by hand, double-bag it and vacuum with the H-class vacuum. The tent comes down only after the air measurement.`n`n"
                . "`^Slow, boring and exactly right. You gain %s experience and %s gold.`0`n", $exp, $gold);
            addnews('%s`7 found asbestos in O1 and did it right: tent, PPE and air measurement.', $session['user']['name']);
            addnav('Back to O1', 'forest.php');
            break;

        case 'risk':
            $session['user']['specialinc'] = '';
            if (mt_rand(1, 100) <= okgasbestos_odds($job)) {
                $exp = $level * 30;
                $gold = $level * 80;
                $session['user']['experience'] += $exp;
                $session['user']['gold'] += $gold;
                output("`7You hold your breath, ease the packing out in one piece and bag it before it can crumble. Nothing on the floor. Nothing in the air, as far as you can tell.`n`n"
                    . "`^You got away with it. You gain %s experience and %s gold.`0 `7Don't make a habit of it.`0`n", $exp, $gold);
                addnav('Back to O1', 'forest.php');
                break;
            }
            okgasbestos_seal();
            output("`7You pull. The packing comes apart in your hands. A cloud of grey dust rolls out of the penetration and hangs in the light.`n`n"
                . "`\$Somebody shouts. The alarm goes. Everyone in O1 is walked out, and the doors are taped shut behind them.`n`n"
                . "`\$`bO1 IS SEALED.`b`0 `7Nobody works there until it is cleaned up and the air measurements are clean.`n`n"
                . "`7And you have an appointment with HSE: the course `@Asbestos awareness`7. You can't work in O1 again until you pass it.`0`n");
            $session['user']['turns'] = 0;
            addnav('Out of O1');
            addnav('To the HSE course', 'runmodule.php?module=okgasbestos&op=course');
            addnav('Back to Simpevarp', 'village.php');
            break;

        default:
            $session['user']['specialinc'] = '';
            addnav('Back to O1', 'forest.php');
            break;
    }
}

/** The course: [question, right answer, wrong, wrong, wrong]. */
function okgasbestos_questions(): array
{
    return [
        ['You find old, crumbling packing around a pipe penetration. What do you do first?',
            'Stop, tape off the area, report it and have a sample taken', 'Pull a little out to see what it is', 'Wet it down and carry on cutting', 'Cover it with tape and move on'],
        ['Why is asbestos so dangerous?',
            'Its fibres are breathed deep into the lungs and stay there; illness comes 20 to 40 years later', 'It is radioactive', 'It catches fire easily', 'It is only dangerous if you touch it'],
        ['Which cancer is almost only caused by asbestos?',
            'Mesothelioma, cancer of the lining of the lungs', 'Skin cancer', 'Leukaemia', 'Bone cancer'],
        ['What makes an asbestos tent work?',
            'Negative pressure: a fan with a HEPA filter draws air in, so fibres cannot get out', 'Positive pressure, which keeps the fibres inside', 'An open door for ventilation', 'Plastic thick enough to stop fibres'],
        ['How do you keep the dust down while you remove it?',
            'Wet it, take it out by hand and vacuum with an H-class vacuum', 'Blow it clean with compressed air', 'Sweep it up carefully', 'Cut it out fast with an angle grinder'],
        ['Where does the removed asbestos go?',
            'Double-bagged or in sealed, labelled packaging, as hazardous waste', 'In the free-class box', 'In an ordinary bin bag', 'In the DFA box, with the rest'],
        ['When can the tent come down?',
            'After cleaning, when an air measurement shows the fibre level is below the limit', 'When it looks clean', 'After an hour', 'At the end of the shift'],
    ];
}

function okgasbestos_run(): void
{
    global $session;
    $op = (string) httpget('op');
    $job = (string) $session['user']['race'];
    $level = max(1, (int) $session['user']['level']);

    switch ($op) {
        case 'sealed':
        case 'cleanup':
            page_header('O1 sealed');
            if (!okgasbestos_sealed()) {
                output("`@O1 is open. The tape is gone and the air is clean.`0`n");
                addnav('Navigation');
                addnav('To O1', 'forest.php');
                villagenav();
                break;
            }
            $progress = (int) get_module_setting('progress');
            $target = okgasbestos_target();
            $work = (int) httpget('work');
            if ($op === 'cleanup' && $work > 0) {
                $work = min($work, (int) $session['user']['turns']);
                if ($work < 1) {
                    output("`7You have no turns left today. The cleanup crew will be here tomorrow too.`0`n`n");
                } else {
                    $weight = in_array($job, ['Asbestos Abatement', 'Cleaner'], true) ? 2 : 1;
                    $session['user']['turns'] -= $work;
                    $exp = $level * 8 * $work;
                    $gold = $level * 15 * $work;
                    $session['user']['experience'] += $exp;
                    $session['user']['gold'] += $gold;
                    set_module_pref('helped', (int) get_module_pref('helped') + $work * $weight);
                    $progress += $work * $weight;
                    set_module_setting('progress', $progress);
                    output("`7You suit up, mask on, and work %s %s inside the tent: wetting, bagging, vacuuming.%s`n`^You gain %s experience and %s gold.`0`n`n",
                        $work, $work === 1 ? 'turn' : 'turns', $weight > 1 ? ' `#You know this job: your work counts double.`7' : '', $exp, $gold);
                    if ($progress >= $target) {
                        output("`@The last bag is out. The air measurement comes back clean: below the limit in every room. The tape comes down.`n`n`bO1 IS OPEN AGAIN.`b`0`n");
                        okgasbestos_reopen(sprintf('The cleanup crew finished the job; %s carried out the last bag.', (string) $session['user']['name']));
                        addnav('Navigation');
                        addnav('To O1', 'forest.php');
                        villagenav();
                        break;
                    }
                }
            }
            output("`\$`bO1 IS SEALED.`b`0 `7%s`7 pulled out asbestos packing without a tent. The doors are taped shut, and a warning sign hangs on every one of them.`n`n", (string) get_module_setting('sealedby'));
            $pct = (int) floor(min(100, $progress * 100 / $target));
            rawoutput("<div class='okgasbestos-bar' role='progressbar' aria-valuenow='$pct' aria-valuemin='0' aria-valuemax='100' style='border:1px solid #ff7f6e;height:18px;margin:6px 0 4px'><div style='width:$pct%;height:100%;background:#ff7f6e'></div></div>");
            output("`7Cleanup: `&%s of %s`7 turns of work done (%s%%).`n", $progress, $target, $pct);
            $left = okgasbestos_secondsleft();
            output("`7If nobody finishes it, the air measurements will reopen O1 by themselves in about %s hours.`n`n", max(1, (int) ceil($left / 3600)));
            output("`7Every turn you put in pays a little, and brings O1 closer to opening.%s`0`n", in_array($job, ['Asbestos Abatement', 'Cleaner'], true) ? ' `#In your job, your turns count double.' : '');
            if ((int) get_module_pref('helped') > 0) {
                output("`7You have put in %s so far.`0`n", (int) get_module_pref('helped'));
            }
            addnav('Asbestos cleanup');
            addnav('Work 1 turn in the tent', 'runmodule.php?module=okgasbestos&op=cleanup&work=1');
            addnav('Work 5 turns in the tent', 'runmodule.php?module=okgasbestos&op=cleanup&work=5');
            if (get_module_pref('course')) {
                addnav('HSE');
                addnav('Asbestos awareness course', 'runmodule.php?module=okgasbestos&op=course');
            }
            addnav('Navigation');
            villagenav();
            break;

        case 'course':
            page_header('HSE: Asbestos awareness');
            okgasbestos_course();
            break;

        default:
            page_header('O1');
            addnav('Navigation');
            villagenav();
            break;
    }
    page_footer();
}

/** The HSE course, one question per page: five of seven, four right to pass. */
function okgasbestos_course(): void
{
    global $session;
    $url = 'runmodule.php?module=okgasbestos&op=course';
    if (!get_module_pref('course')) {
        output("`7The HSE room is empty. You have no course booked.`0`n");
        addnav('Navigation');
        villagenav();
        return;
    }
    if (get_module_pref('coursefailed')) {
        output("`7The instructor has gone home, and so should you. You can sit the course again tomorrow.`0`n");
        addnav('Navigation');
        villagenav();
        return;
    }
    $all = okgasbestos_questions();
    $state = json_decode((string) get_module_pref('courseq'), true);
    $start = (string) httpget('start') !== '';
    if (!is_array($state) || $start) {
        if (!$start) {
            output("`7The green helmets are waiting. The laminated sign on the door says: `@Asbestos awareness.`n`n"
                . "`&\"You are here because O1 is taped shut and that is on you. Five questions. Four right and you go back to work. Fewer and you go home and read the material.\"`0`n");
            addnav('HSE course');
            addnav('Sit down and start', $url . '&start=1');
            addnav('Navigation');
            villagenav();
            return;
        }
        $ids = array_keys($all);
        shuffle($ids);
        $state = ['q' => array_slice($ids, 0, 5), 'n' => 0, 'right' => 0, 'order' => []];
    }
    $answer = (string) httpget('a');
    if ($answer !== '' && (int) httpget('n') === (int) $state['n'] && isset($state['q'][$state['n']], $state['order'][(int) $answer])) {
        $q = $all[$state['q'][$state['n']]];
        // The link says which button was pressed, not whether it was right.
        if ((int) $state['order'][(int) $answer] === 1) {
            $state['right']++;
            output("`@Right.`0 `7%s`0`n`n", $q[1]);
        } else {
            output("`\$Wrong.`0 `7The answer: %s`0`n`n", $q[1]);
        }
        $state['n']++;
    }
    if ($state['n'] >= count($state['q'])) {
        set_module_pref('courseq', '');
        if ($state['right'] >= 4) {
            set_module_pref('course', 0);
            $session['user']['experience'] += max(1, (int) $session['user']['level']) * 10;
            output("`@`bCourse passed`b`0 `7(%s of %s). The instructor signs your card: `&\"Tent, PPE, air measurement. Every time.\"`n`n`7You may work in O1 again.`0`n", $state['right'], count($state['q']));
            addnews('%s`7 passed the HSE course "Asbestos awareness".', $session['user']['name']);
        } else {
            set_module_pref('coursefailed', 1);
            $session['user']['turns'] = 0;
            output("`\$`bCourse failed`b`0 `7(%s of %s). HSE keeps your access badge until tomorrow. Read the material tonight and try again.`0`n", $state['right'], count($state['q']));
            addnews('%s`7 failed the HSE course "Asbestos awareness" and was sent home for the day.', $session['user']['name']);
        }
        addnav('Navigation');
        villagenav();
        return;
    }
    $q = $all[$state['q'][$state['n']]];
    $state['order'] = [1, 2, 3, 4];
    shuffle($state['order']);
    set_module_pref('courseq', json_encode($state));
    output("`7Question %s of %s:`n`n`&%s`0`n", $state['n'] + 1, count($state['q']), $q[0]);
    addnav('Your answer');
    foreach ($state['order'] as $pos => $i) {
        addnav($q[$i], $url . '&a=' . $pos . '&n=' . $state['n']);
    }
}
