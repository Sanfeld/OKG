<?php

declare(strict_types=1);

/**
 * OKG: the contamination scanner at the exit of O1.
 *
 * Inside (O1) and outside (Simpevarp: the lunch room, Health, the shops...)
 * are two zones. Whoever goes from inside to outside steps into the scanner
 * first. The chance of being contaminated builds up during a shift:
 *
 *   a starting risk, plus every box sent back by the Waste department, every
 *   piece left unsorted, every SMA and every MLA piece handled since the last
 *   scan; better PPE (from the PPE Room), Radiation Protection's know-how and
 *   a Cleaner's clean habits lower it; it never goes over a cap.
 *
 * The scanner then finds one of four things:
 *   clean            -- through; a clean streak, with a bonus every so often;
 *   clothes          -- off with the coverall: new work clothes cost gold
 *                       (or a turn without the gold), then through;
 *   skin             -- the display says where (hands, feet, hair, face):
 *                       wash the right place and you are through; every
 *                       wrong guess costs a turn and the scanner beeps again;
 *   over the limit   -- quarantine at Radiation Protection: the day's turns
 *                       are gone and O1 is closed to you until the next day.
 *
 * Every number is a setting. The scanner's own page has one big button per
 * step, so on phones the dock shows them.
 */

use Lotgd\Redirect;
use Lotgd\Util\ScriptName;

function okgscanner_getmoduleinfo(): array
{
    return [
        'name' => 'O1 exit scanner (contamination)',
        'version' => '1.0',
        'author' => 'Sanfeld',
        'category' => 'Forest',
        'download' => '',
        'settings' => [
            'O1 exit scanner,title',
            'exits' => 'Pages that are outside (going there from O1 means the scanner),text|village healer inn bank weapons armor train gypsy stables lodge gardens rock clan pvp hof list',
            'healinside' => 'The healer from O1 is a first aid kit inside O1 (no scanner; leaving from there still means the scanner),bool|1',
            'showrisk' => 'Show the contamination risk in the stats while in O1?,bool|1',
            'scanchance' => 'Chance that leaving O1 means the scanner (percent; the rest are waved through),range,0,100,5|35',
            'scansday' => 'At most this many scans per player per game day; after that everyone is waved through until the next day (0 = no limit),range,0,20,1|4',
            'Risk (percent; it builds up between scans),title',
            'base' => 'Starting risk at every scan,range,0,20,1|2',
            'wrong' => 'Per box sent back by the Waste department,range,0,50,1|10',
            'unsorted' => 'Per piece left unsorted,range,0,50,1|5',
            'sma' => 'Per SMA piece handled,range,0,20,1|2',
            'mla' => 'Per MLA piece handled,range,0,20,1|4',
            'ppemax' => 'Best PPE takes this much off the risk (percent of it),range,0,90,5|40',
            'ppefull' => 'PPE defence that counts as best PPE,range,1,50,1|15',
            'rp' => 'Radiation Protection takes this much off the risk (percent of it),range,0,90,5|50',
            'cleaner' => 'A Cleaner takes this much off the risk (percent of it),range,0,90,5|40',
            'cap' => 'The risk never goes above,range,10,100,5|75',
            'What the scanner finds (when it beeps),title',
            'skinshare' => 'Share of contaminations on the skin (the rest on the clothes),range,0,100,5|35',
            'quarantinemin' => 'Quarantine is only possible from this risk,range,0,100,5|30',
            'quarantineshare' => 'Share of contaminations that are over the limit (quarantine),range,0,100,1|10',
            'Costs,title',
            'clothesgold' => 'New work clothes cost this much gold per level,range,0,200,5|20',
            'clothesturns' => 'Without the gold: new clothes cost this many turns,range,0,5,1|1',
            'showerturns' => 'Every wrong wash costs this many turns,range,0,5,1|1',
            'showerhp' => 'Without turns: every wrong wash costs this much of your hit points (percent),range,0,50,5|10',
            'quarantineturns' => 'Quarantine takes all of the day\'s turns?,bool|1',
            'quarantineday' => 'Quarantine closes O1 to the player until the next day?,bool|1',
            'quarantinenews' => 'Quarantine makes the news?,bool|1',
            'Clean streak,title',
            'streakevery' => 'A bonus every this many clean scans in a row (0 = none),range,0,50,1|10',
            'streakgold' => 'Bonus gold per level,range,0,500,10|50',
            'streakexp' => 'Bonus experience per level,range,0,500,10|20',
        ],
        'prefs' => [
            'O1 exit scanner,title',
            'inside' => 'In O1 (has to pass the scanner to get out),bool|0',
            'risk' => 'Risk built up from SMA / MLA / unsorted pieces since the last scan,int|0',
            'wrongat' => 'Boxes sent back at the last scan (internal),int|0',
            'lastpiece' => 'Last unsorted piece counted (internal),viewonly|',
            'stage' => 'Where the player is in the scanner (internal),viewonly|',
            'spot' => 'Where the skin contamination is (internal),viewonly|',
            'dest' => 'Where the player was going (internal),viewonly|',
            'quarantined' => 'In quarantine until the next day,bool|0',
            'scanstoday' => 'Scans this game day,int|0',
            'cleanpasses' => 'Clean scans,int|0',
            'streak' => 'Clean scans in a row,int|0',
            'beststreak' => 'Longest clean streak,int|0',
            'contaminations' => 'Times contaminated,int|0',
            'quarantines' => 'Times quarantined,int|0',
        ],
    ];
}

function okgscanner_install(): bool
{
    module_addhook('everyhit');
    module_addhook('newday');
    module_addhook('charstats');
    module_addhook('creatureencounter');
    module_addhook_priority('battle-victory', 100); // after okgplant has stored the piece
    return true;
}

function okgscanner_uninstall(): bool
{
    return true;
}

/** Wrong boxes since the last scan, from okgplant's own count. */
function okgscanner_wrong(): int
{
    return max(0, (int) get_module_pref('sortedwrong', 'okgplant') - (int) get_module_pref('wrongat', 'okgscanner'));
}

/** A piece waiting for its box that has not been counted yet: counts as unsorted. */
function okgscanner_countunsorted(): void
{
    $piece = (string) get_module_pref('piece', 'okgplant');
    if ($piece !== '' && $piece !== (string) get_module_pref('lastpiece', 'okgscanner')) {
        set_module_pref('lastpiece', $piece, 'okgscanner');
        set_module_pref('risk', (int) get_module_pref('risk', 'okgscanner') + (int) get_module_setting('unsorted', 'okgscanner'), 'okgscanner');
    }
}

/** The risk of being contaminated right now, in percent. */
function okgscanner_risk(): int
{
    global $session;
    $risk = (int) get_module_setting('base', 'okgscanner')
        + okgscanner_wrong() * (int) get_module_setting('wrong', 'okgscanner')
        + (int) get_module_pref('risk', 'okgscanner');
    $ppe = min(1.0, max(0, (int) ($session['user']['armordef'] ?? 0)) / max(1, (int) get_module_setting('ppefull', 'okgscanner')));
    $risk *= 1 - $ppe * (int) get_module_setting('ppemax', 'okgscanner') / 100;
    if (($session['user']['race'] ?? '') === 'Radiation Protection') {
        $risk *= 1 - (int) get_module_setting('rp', 'okgscanner') / 100;
    }
    if (($session['user']['race'] ?? '') === 'Cleaner') {
        $risk *= 1 - (int) get_module_setting('cleaner', 'okgscanner') / 100;
    }
    return (int) max(0, min((int) get_module_setting('cap', 'okgscanner'), round($risk)));
}

/** A fresh start for the next shift in O1. */
function okgscanner_reset(): void
{
    set_module_pref('inside', 0, 'okgscanner');
    set_module_pref('risk', 0, 'okgscanner');
    set_module_pref('wrongat', (int) get_module_pref('sortedwrong', 'okgplant'), 'okgscanner');
    set_module_pref('stage', '', 'okgscanner');
    set_module_pref('spot', '', 'okgscanner');
    // Leaving O1 leaves any unsorted piece behind.
    set_module_pref('piece', '', 'okgplant');
    set_module_pref('lastpiece', '', 'okgscanner');
}

function okgscanner_dohook(string $hookname, array $args): array
{
    global $session;

    switch ($hookname) {
        case 'everyhit':
            if (empty($session['user']['loggedin']) || empty($session['user']['alive'])) {
                break;
            }
            $script = ScriptName::current();
            if ($script === 'forest') {
                if (get_module_pref('quarantined')) {
                    Redirect::redirect('runmodule.php?module=okgscanner&op=quarantine');
                }
                if (!get_module_pref('inside')) {
                    set_module_pref('inside', 1);
                    set_module_pref('wrongat', (int) get_module_pref('sortedwrong', 'okgplant'));
                }
                break;
            }
            if (!get_module_pref('inside')) {
                break;
            }
            if ($script === 'healer' && get_module_setting('healinside')) {
                // The first aid kit inside O1: heal and go back in; leaving from there still means the scanner.
                $kit = dirname(__DIR__) . '/config/okg-firstaid.php';
                if (is_file($kit)) {
                    \Lotgd\Translator::okgOverride((array) require $kit);
                }
                break;
            }
            $exits = preg_split('/[\s,]+/', strtolower((string) get_module_setting('exits')), -1, PREG_SPLIT_NO_EMPTY);
            if (in_array($script, $exits, true)) {
                if ((string) get_module_pref('stage') === '') {
                    // Not every exit is scanned: a random share of them, and at most so many a game day.
                    $limit = (int) get_module_setting('scansday');
                    $full = $limit > 0 && (int) get_module_pref('scanstoday') >= $limit;
                    if ($full || mt_rand(1, 100) > (int) get_module_setting('scanchance')) {
                        okgscanner_reset(); // waved through, straight to where the player was going
                        break;
                    }
                }
                $dest = basename((string) ($_SERVER['REQUEST_URI'] ?? 'village.php'));
                // Without the page-revision stamp (c=...), which would be stale by then.
                $dest = preg_replace('/([?&])c=[^&]*/', '$1', $dest);
                $dest = rtrim(str_replace(['?&', '&&'], ['?', '&'], $dest), '?&');
                set_module_pref('dest', $dest);
                Redirect::redirect('runmodule.php?module=okgscanner&op=gate');
            }
            break;

        case 'creatureencounter':
            // A new fight while the last piece still waits for its box: that one was left unsorted.
            if (ScriptName::current() === 'forest') {
                okgscanner_countunsorted();
            }
            break;

        case 'battle-victory':
            if (ScriptName::current() !== 'forest') {
                break;
            }
            $class = (string) ($args['okg_contamination'] ?? '');
            $add = $class === 'mla' ? (int) get_module_setting('mla') : ($class === 'sma' ? (int) get_module_setting('sma') : 0);
            if ($add > 0) {
                set_module_pref('risk', (int) get_module_pref('risk') + $add);
            }
            break;

        case 'newday':
            // A new day is a new shift: whatever happened yesterday, you start outside.
            okgscanner_reset();
            set_module_pref('quarantined', 0);
            set_module_pref('scanstoday', 0);
            break;

        case 'charstats':
            if (get_module_pref('inside') && get_module_setting('showrisk')) {
                setcharstat('Vital Info', 'Contamination risk', okgscanner_risk() . '%');
            }
            break;
    }
    return $args;
}

/** Skin spots: key => [what the display says, what you wash]. */
function okgscanner_spots(): array
{
    return [
        'hands' => ['Left hand: %s× background', 'Wash your hands'],
        'feet' => ['Right foot: %s× background', 'Wash your feet'],
        'hair' => ['Head: %s× background', 'Wash your hair'],
        'face' => ['Face: %s× background', 'Wash your face'],
    ];
}

/** Through the scanner: on to where the player was going. */
function okgscanner_through(): void
{
    $dest = (string) get_module_pref('dest');
    okgscanner_reset();
    addnav('Out of O1');
    if ($dest !== '' && !str_starts_with($dest, 'runmodule.php?module=okgscanner')) {
        addnav('Continue', $dest);
    }
    villagenav();
}

function okgscanner_run(): void
{
    global $session;
    $op = (string) httpget('op');
    $level = max(1, (int) $session['user']['level']);
    $url = 'runmodule.php?module=okgscanner';
    page_header('The scanner');

    switch ($op) {
        case 'gate':
            okgscanner_countunsorted();
            if ((string) get_module_pref('stage') !== '') {
                // Already beeped: back to where you were in the scanner.
                okgscanner_stage();
                break;
            }
            output("`7The exit of O1. A row of grey full-body scanners, a yellow line on the floor and a sign: `&\"Inside -> Outside. Every time.\"`n`n");
            output("`7You step up to the line. Your shift since the last scan: `&%s`7 %s sent back by the Waste department.", okgscanner_wrong(), okgscanner_wrong() === 1 ? 'box' : 'boxes');
            if (get_module_setting('showrisk')) {
                output(" `7Contamination risk: `^%s%%`7.", okgscanner_risk());
            }
            output_notl('`n');
            addnav('The scanner');
            addnav('Step into the scanner', $url . '&op=scan');
            break;

        case 'scan':
            if (!get_module_pref('inside')) {
                output("`7You are already through.`0`n");
                okgscanner_through();
                break;
            }
            set_module_pref('scanstoday', (int) get_module_pref('scanstoday') + 1);
            $risk = okgscanner_risk();
            if (mt_rand(1, 100) > $risk) {
                okgscanner_clean("`7You put your hands in the slots and stand still. Ten seconds. `@Green light.`7 The gate opens.`0`n");
                break;
            }
            set_module_pref('contaminations', (int) get_module_pref('contaminations') + 1);
            set_module_pref('streak', 0);
            $roll = mt_rand(1, 100);
            if ($risk >= (int) get_module_setting('quarantinemin') && $roll <= (int) get_module_setting('quarantineshare')) {
                okgscanner_quarantine();
                break;
            }
            if ($roll <= (int) get_module_setting('quarantineshare') + (int) get_module_setting('skinshare')) {
                $spots = array_keys(okgscanner_spots());
                set_module_pref('spot', $spots[array_rand($spots)]);
                set_module_pref('stage', 'skin');
            } else {
                set_module_pref('stage', 'clothes');
            }
            output("`\$BEEP.`7 The red light comes on and the gate stays shut.`n`n");
            okgscanner_stage();
            break;

        case 'clothes':
            $gold = $level * (int) get_module_setting('clothesgold');
            if ((int) $session['user']['gold'] >= $gold) {
                $session['user']['gold'] -= $gold;
                output("`7You peel off the coverall and gloves, bag them for the laundry and pull on a new set. `^%s gold`7 for the laundry.`n`n", $gold);
            } else {
                $turns = (int) get_module_setting('clothesturns');
                $session['user']['turns'] = max(0, (int) $session['user']['turns'] - $turns);
                output("`7You have no gold for the laundry, so you wait for the spare set to be fetched from the store%s.`n`n", $turns > 0 ? sprintf(' (%s %s)', $turns, $turns === 1 ? 'turn' : 'turns') : '');
            }
            okgscanner_clean("`7Back into the scanner in clean clothes. `@Green light.`0`n");
            break;

        case 'wash':
            $spots = okgscanner_spots();
            $spot = (string) get_module_pref('spot');
            $washed = (string) httpget('spot');
            if ((string) get_module_pref('stage') !== 'skin' || !isset($spots[$washed])) {
                okgscanner_stage();
                break;
            }
            if ($washed === $spot) {
                okgscanner_clean("`7You scrub until the skin is pink and step back in. `@Green light.`7 Whatever it was went down the drain to the active drain tank, where it belongs.`0`n");
                break;
            }
            $turns = (int) get_module_setting('showerturns');
            if (($session['user']['race'] ?? '') === 'Cleaner') {
                // A Cleaner scrubs the next spot without missing a beat.
                output("`7You wash, step back in -- `\$BEEP.`7 Wrong place, but you know this shower: on to the next spot.`n`n");
                okgscanner_stage();
                break;
            }
            if ((int) $session['user']['turns'] >= $turns) {
                $session['user']['turns'] -= $turns;
                $cost = $turns > 0 ? sprintf('`7 (%s %s)', $turns, $turns === 1 ? 'turn' : 'turns') : '';
            } else {
                $hp = (int) ceil((int) $session['user']['maxhitpoints'] * (int) get_module_setting('showerhp') / 100);
                $session['user']['hitpoints'] = max(1, (int) $session['user']['hitpoints'] - $hp);
                $cost = sprintf('`7 (no turns left: the hard scrubbing costs %s hit points)', $hp);
            }
            output("`7You wash, step back in -- `\$BEEP.`7 Wrong place%s.`n`n", $cost);
            okgscanner_stage();
            break;

        case 'quarantine':
            output("`7Radiation Protection's office. The red helmets have your papers on the desk.`n`n`&\"You are in quarantine until tomorrow. No O1 for you today.\"`0`n");
            addnav('Navigation');
            villagenav();
            break;

        default:
            okgscanner_stage();
            break;
    }
    page_footer();
}

/** The scanner's current step: what it says, and the buttons. */
function okgscanner_stage(): void
{
    $url = 'runmodule.php?module=okgscanner';
    $stage = (string) get_module_pref('stage');
    if ($stage === 'clothes') {
        output("`7The display: `\$Clothing: contamination.`7 Hands, feet and head are clean. It is your coverall and gloves.`0`n");
        addnav('The scanner');
        addnav('Take off the coverall and gloves', $url . '&op=clothes');
        return;
    }
    if ($stage === 'skin') {
        $spots = okgscanner_spots();
        $spot = (string) get_module_pref('spot');
        output("`7The display: `\$" . sprintf($spots[$spot][0] ?? 'Skin: %s× background', mt_rand(3, 9)) . "`7.`n`7Off to the decontamination shower. Which do you wash?`0`n");
        addnav('Decontamination shower');
        foreach ($spots as $key => [$display, $action]) {
            addnav($action, $url . '&op=wash&spot=' . $key);
        }
        return;
    }
    if (get_module_pref('inside')) {
        addnav('The scanner');
        addnav('Step into the scanner', $url . '&op=scan');
        return;
    }
    output("`7You are outside O1.`0`n");
    addnav('Navigation');
    villagenav();
}

function okgscanner_clean(string $text): void
{
    global $session;
    output($text);
    $clean = (int) get_module_pref('cleanpasses') + 1;
    set_module_pref('cleanpasses', $clean);
    // A clean scan after a beep is not part of a streak.
    if ((string) get_module_pref('stage') === '') {
        $streak = (int) get_module_pref('streak') + 1;
        set_module_pref('streak', $streak);
        set_module_pref('beststreak', max($streak, (int) get_module_pref('beststreak')));
        $every = (int) get_module_setting('streakevery');
        if ($every > 0 && $streak % $every === 0) {
            $level = max(1, (int) $session['user']['level']);
            $gold = $level * (int) get_module_setting('streakgold');
            $exp = $level * (int) get_module_setting('streakexp');
            $session['user']['gold'] += $gold;
            $session['user']['experience'] += $exp;
            output("`n`@%s clean scans in a row!`7 Radiation Protection notices: `^%s gold`7 and `^%s experience`7 for careful work.`0`n", $streak, $gold, $exp);
            addnews('%s`7 has gone through the O1 scanner clean %s times in a row.', $session['user']['name'], $streak);
        } elseif ($streak > 1) {
            output("`7Clean scans in a row: `@%s`7.`0`n", $streak);
        }
    }
    okgscanner_through();
}

function okgscanner_quarantine(): void
{
    global $session;
    set_module_pref('quarantines', (int) get_module_pref('quarantines') + 1);
    okgscanner_reset();
    output("`\$BEEP. BEEP. BEEP.`7 Every light on the scanner is red. Two red helmets arrive within a minute.`n`n"
        . "`7Over the limit. They walk you to Radiation Protection's office for the whole-body counter, bag every piece of clothing and take samples.`n`n");
    if (get_module_setting('quarantineturns')) {
        $session['user']['turns'] = 0;
        output("`\$Quarantine: your work is over for today.");
    }
    if (get_module_setting('quarantineday')) {
        set_module_pref('quarantined', 1);
        output("`\$ O1 is closed to you until tomorrow.");
    }
    output_notl('`0`n');
    if (get_module_setting('quarantinenews')) {
        addnews('%s`7 was over the limit at the O1 scanner and spent the rest of the day in quarantine at Radiation Protection.', $session['user']['name']);
    }
    addnav('Navigation');
    villagenav();
}
