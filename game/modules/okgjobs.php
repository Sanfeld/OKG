<?php

declare(strict_types=1);

/**
 * OKG jobs: instead of fantasy races, every player has a job at the plant.
 * Each job is good at a different part of the work:
 *
 *  - Electrician: isolates the power before the cut; plant systems in O1
 *    defend less.
 *  - Radiation Protection (red helmet): knows the readings; SMA and MLA
 *    pieces hit less hard, and a wrong sort costs half the dose.
 *  - Logistics: knows where everything goes and what it is worth; more gold
 *    from every fight.
 *  - Waste: the Waste department's own; the right box is pointed out after
 *    each win, and sorting right pays double.
 *  - Demolition: pipes, steel, floors and grating; two extra fights in O1
 *    every day, and metal pieces defend less.
 *  - Concrete Cutter: wire saw, core drill and wall saw; concrete pieces
 *    defend less, and the best odds in "Through the wall" (okgconcrete).
 *  - Cleaner: from vacuuming to decontaminating tools and rooms; a lower
 *    risk at the O1 scanner (okgscanner), free re-washes in its shower, and
 *    double cleanup work when O1 is sealed with asbestos (okgasbestos).
 *  - Asbestos Abatement: tents, negative pressure and full PPE; PPE protects
 *    better, and the best odds and double cleanup work with asbestos
 *    (okgasbestos).
 *
 * Every player may change job once (a link in Simpevarp's Info section).
 *
 * The jobs work through the game's race slots (chooserace, setrace, ...), so
 * installing this switches the fantasy race modules off and asks everyone
 * without a job to pick one on their next new day.
 */

use Lotgd\MySQL\Database;
use Lotgd\Util\ScriptName;

function okgjobs_getmoduleinfo(): array
{
    return [
        'name' => 'OKG jobs (instead of races)',
        'version' => '1.0',
        'author' => 'Sanfeld',
        'category' => 'Races',
        'download' => '',
        'settings' => [
            'OKG jobs,title',
            'electrician' => 'Electrician: plant systems defend less by %,range,0,50,5|20',
            'rp' => 'Radiation Protection: SMA and MLA pieces hit less hard by %,range,0,50,5|20',
            'logistics' => 'Logistics: more gold from every fight in %,range,0,100,5|25',
            'demolition' => 'Demolition: extra fights in O1 every day,range,0,5,1|2',
            'metal' => 'Demolition: metal pieces (pipes / steel / floors / grating) defend less by %,range,0,50,5|20',
            'concrete' => 'Concrete Cutter: concrete pieces defend less by %,range,0,50,5|20',
            'abatement' => 'Asbestos Abatement: PPE protects better by %,range,0,50,5|15',
            'switch' => 'Every player may change job once?,bool|1',
        ],
        'prefs' => [
            'OKG jobs,title',
            'switched' => 'Has used the one job change,bool|0',
            'kept' => 'Answered HR: keeps the job (no more asking),bool|0',
        ],
    ];
}

/** job => [short name, what the job does, what it is good at, vague funny hint [plus, minus]] */
function okgjobs_list(): array
{
    return [
        'Electrician' => ['`^Electrician`0', 'You know every cable in O1, and you never cut anything before the power is isolated and verified dead.', 'Plant systems defend less against you: the power is already off.', ['Things go much quieter once you have switched them off.', 'Everyone brings you their broken phone charger.']],
        'Radiation Protection' => ['`$Radiation Protection`0', 'The red helmet. You measure before anyone else touches anything, and you can read a dose rate the way others read a clock.', 'SMA and MLA pieces hit you less hard, and a wrong sort costs you half the dose.', ['The nasty boxes bite softer when you are around.', 'Nobody sits with you at lunch: you keep measuring their sandwich.']],
        'Logistics' => ['`@Logistics`0', 'Boxes, lifts, trucks and transport papers. Nothing leaves O1 without passing through your hands.', 'You earn more gold from every fight: you know what everything is worth.', ['Money has a way of sticking to your paperwork.', 'The paperwork never, ever ends.']],
        'Waste' => ['`2Waste`0', "The Waste department's own. Free class, DFA, SMA or MLA: you can tell at a glance.", 'After each win you are shown the right box, and sorting right pays double.', ['You always know which box it goes in.', 'You always know which box it goes in, and you tell everyone.']],
        'Demolition' => ['`&Demolition`0', 'Plasma cutters, torches and shears from morning to night. Pipe, beam, floor or grating: if it is metal, it comes out.', 'You get extra fights in O1 every day, and metal pieces defend less against you.', ['You start early and metal is afraid of you.', 'Your ears are still ringing in the shower.']],
        'Concrete Cutter' => ['`7Concrete Cutter`0', 'Wire saw, core drill and wall saw. Walls, slabs and shielding come out in tidy blocks.', 'Concrete pieces defend less against you, and you scan before you cut: the best odds when a wall has to be opened.', ['Walls open up for you like butter.', 'Grey dust in places you did not know you had.']],
        'Cleaner' => ['`3Cleaner`0', 'Vacuum cleaners, decontamination baths and buckets: from the lunch-room floor to the most contaminated tools and rooms in O1, you make it clean.', 'You are rarely contaminated at the scanner, you know where to scrub, and your cleanup counts double when O1 is sealed.', ['The scanner at the door rather likes you.', 'Everyone walks across your wet floor anyway.']],
        'Asbestos Abatement' => ['`#Asbestos Abatement`0', 'Tents, negative pressure and full PPE. When something old and fibrous turns up, you are the one they call.', 'Your PPE protects you better, you build a tent in half the time, and your asbestos cleanup counts double.', ['Your PPE is better dressed than you are.', 'A whole day in a sweaty tent, and nobody comes to visit.']],
    ];
}

/** On the pick screens: what the job is, and a vague hint instead of the exact perk. */
function okgjobs_hint(array $job): void
{
    [, $desc, , $hint] = $job;
    output('`7%s`n`@+ %s`n`$- %s`0', $desc, $hint[0], $hint[1]);
}

/**
 * OKG titles for getting through the O3 outage: a career at the plant instead
 * of knights and gods. dk => [old male, old female, new male, new female].
 * Only titles still as the game shipped them are changed, so titles edited in
 * the Title Editor are kept.
 */
function okgjobs_titles(): void
{
    $titles = [
        1 => ['Page', 'Page', 'Apprentice', 'Apprentice'],
        2 => ['Squire', 'Squire', 'Helper', 'Helper'],
        3 => ['Gladiator', 'Gladiatrix', 'Fitter', 'Fitter'],
        4 => ['Legionnaire', 'Legioness', 'Journeyman', 'Journeywoman'],
        5 => ['Centurion', 'Centurioness', 'Technician', 'Technician'],
        6 => ['Sir', 'Madam', 'Senior Technician', 'Senior Technician'],
        7 => ['Reeve', 'Reeve', 'Foreman', 'Forewoman'],
        8 => ['Steward', 'Steward', 'Team Leader', 'Team Leader'],
        9 => ['Mayor', 'Mayoress', 'Shift Supervisor', 'Shift Supervisor'],
        10 => ['Baron', 'Baroness', 'Supervisor', 'Supervisor'],
        11 => ['Count', 'Countess', 'Senior Supervisor', 'Senior Supervisor'],
        12 => ['Viscount', 'Viscountess', 'Section Manager', 'Section Manager'],
        13 => ['Marquis', 'Marchioness', 'Project Manager', 'Project Manager'],
        14 => ['Chancellor', 'Chancelloress', 'Outage Manager', 'Outage Manager'],
        15 => ['Prince', 'Princess', 'Department Head', 'Department Head'],
        16 => ['King', 'Queen', 'Plant Manager', 'Plant Manager'],
        17 => ['Emperor', 'Empress', 'Site Director', 'Site Director'],
        18 => ['Angel', 'Angel', 'CEO', 'CEO'],
        19 => ['Archangel', 'Archangel', 'Board Member', 'Board Member'],
        20 => ['Principality', 'Principality', 'Chairman of the Board', 'Chairwoman of the Board'],
        21 => ['Power', 'Power', 'Minister of Energy', 'Minister of Energy'],
        22 => ['Virtue', 'Virtue', 'Legend of Simpevarp', 'Legend of Simpevarp'],
        23 => ['Dominion', 'Dominion', 'Living Procedure', 'Living Procedure'],
        24 => ['Throne', 'Throne', 'Walking Work Permit', 'Walking Work Permit'],
        25 => ['Cherub', 'Cherub', 'Half-life', 'Half-life'],
        26 => ['Seraph', 'Seraph', 'Isotope', 'Isotope'],
        27 => ['Demigod', 'Demigoddess', 'Fission', 'Fission'],
        28 => ['Titan', 'Titaness', 'Critical Mass', 'Critical Mass'],
        29 => ['Archtitan', 'Archtitaness', 'Chain Reaction', 'Chain Reaction'],
        30 => ['Undergod', 'Undergoddess', 'Meltdown Survivor', 'Meltdown Survivor'],
        31 => ['God', 'Goddess', 'The Core', 'The Core'],
    ];
    $db = Database::getDoctrineConnection();
    $t = Database::prefix('titles');
    $a = Database::prefix('accounts');
    foreach ($titles as $dk => [$oldm, $oldf, $newm, $newf]) {
        $db->executeStatement("UPDATE $t SET male = ?, female = ? WHERE dk = ? AND male = ? AND female = ?", [$newm, $newf, $dk, $oldm, $oldf]);
        // Players who already carry the old title (and no custom title) get the new one, in their name too.
        foreach ([[$oldm, $newm, 0], [$oldf, $newf, 1]] as [$old, $new, $sex]) {
            $db->executeStatement(
                "UPDATE $a SET title = ?, name = CONCAT(?, SUBSTRING(name, ?)) WHERE title = ? AND sex = ? AND ctitle = '' AND name LIKE ?",
                [$new, $new, strlen($old) + 1, $old, $sex, $old . ' %']
            );
        }
    }
}

function okgjobs_install(): bool
{
    okgjobs_titles();
    foreach (['chooserace', 'setrace', 'newday', 'charstats', 'racenames', 'village'] as $hook) {
        module_addhook($hook);
    }
    // After the plant module, which sets the waste class on each piece.
    module_addhook_priority('creatureencounter', 60);

    // Jobs replace the fantasy races: switch them off, and let everyone without a job choose one.
    $mods = Database::prefix('modules');
    $res = Database::query("SELECT modulename FROM $mods WHERE category = 'Races' AND active = 1 AND modulename <> 'okgjobs'");
    while ($row = Database::fetchAssoc($res)) {
        deactivate_module($row['modulename']);
    }
    $jobs = implode(',', array_map(fn ($j) => "'" . Database::escape($j) . "'", array_keys(okgjobs_list())));
    Database::query('UPDATE ' . Database::prefix('accounts') . " SET race = '' WHERE race NOT IN ($jobs)");
    // New characters start as new hires (the first title).
    Database::query('UPDATE ' . Database::prefix('titles') . " SET male = 'New Hire', female = 'New Hire' WHERE dk = 0 AND male = 'Farmboy'");
    return true;
}

function okgjobs_uninstall(): bool
{
    return true;
}

function okgjobs_dohook(string $hookname, array $args): array
{
    global $session, $resline;
    $jobs = okgjobs_list();
    $job = (string) ($session['user']['race'] ?? '');

    switch ($hookname) {
        case 'racenames':
            foreach (array_keys($jobs) as $j) {
                $args[$j] = $j;
            }
            break;

        case 'chooserace':
            foreach ($jobs as $j => [$label, $desc, $good]) {
                $link = 'newday.php?setrace=' . rawurlencode($j) . $resline;
                rawoutput("<p class='okgjobs-choice'><a href='" . htmlspecialchars($link, ENT_QUOTES) . "'>");
                output_notl('`b%s`b', $label);
                rawoutput('</a><br>');
                okgjobs_hint($jobs[$j]);
                rawoutput('</p>');
                addnav($label, $link);
            }
            break;

        case 'setrace':
            if (isset($jobs[$job])) {
                [$label, , $good] = $jobs[$job];
                output("`7You sign the contract: you work in %s`7 at OKG.`n`^%s`0`n", $label, $good);
                if ($job === 'Asbestos Abatement') {
                    okgjobs_ppebuff();
                } else {
                    strip_buff('okgjobs_ppe');
                }
                $session['user']['location'] = (string) getsetting('villagename', 'Simpevarp');
            }
            break;

        case 'charstats':
            if (isset($jobs[$job])) {
                addcharstat('Vital Info');
                addcharstat('Job', $jobs[$job][0]);
            }
            break;

        case 'newday':
            if ($job === 'Asbestos Abatement') {
                okgjobs_ppebuff();
            }
            if ($job === 'Demolition') {
                $extra = (int) get_module_setting('demolition');
                if ($extra > 0) {
                    $session['user']['turns'] += $extra;
                    $args['turnstoday'] .= ", Job (Demolition): $extra";
                    output("`n`&Demolition starts early: you get `^%s extra`& fights in O1 today.`n`0", $extra);
                }
            }
            break;

        case 'village':
            if (isset($jobs[$job]) && get_module_setting('switch') && !get_module_pref('switched')) {
                tlschema($args['schemas']['infonav']);
                addnav($args['infonav']);
                tlschema();
                addnav('Change job (once)', 'runmodule.php?module=okgjobs&op=switch');
                if (!get_module_pref('kept')) {
                    // HR asks, at the top of the village, until the player answers.
                    $ask = 'runmodule.php?module=okgjobs&op=switch&from=ask';
                    $keep = 'runmodule.php?module=okgjobs&op=keep';
                    addnav('', $ask);
                    addnav('', $keep);
                    rawoutput("<div class='okgjobs-ask'>");
                    output("`&HR has left a note on the board: `7\"New jobs at OKG! You are a %s`7, but you may change job `^once`7. Want to?\"`0`n", $jobs[$job][0]);
                    rawoutput("<a class='okgjobs-ask__btn' href='" . htmlspecialchars($ask, ENT_QUOTES) . "'>");
                    output_notl('`^Change job`0');
                    rawoutput("</a> <a class='okgjobs-ask__btn okgjobs-ask__btn--quiet' href='" . htmlspecialchars($keep, ENT_QUOTES) . "'>");
                    output('`7Keep my job`0');
                    rawoutput('</a></div>');
                }
            }
            break;

        case 'creatureencounter':
            if (ScriptName::current() !== 'forest' || !isset($jobs[$job])) {
                break;
            }
            $plant = ($args['creaturecategory'] ?? '') === 'O1 system';
            $class = (string) ($args['okg_contamination'] ?? '');
            if ($job === 'Electrician' && $plant) {
                $f = 1 - (int) get_module_setting('electrician') / 100;
                $args['creaturedefense'] = (int) max(1, round((float) $args['creaturedefense'] * $f));
                output("`^You isolate the power and verify it dead before you start. It goes easier that way.`0`n");
            } elseif ($job === 'Radiation Protection' && in_array($class, ['sma', 'mla'], true)) {
                $f = 1 - (int) get_module_setting('rp') / 100;
                $args['creatureattack'] = (int) max(1, round((float) $args['creatureattack'] * $f));
                output("`\$You know these readings by heart and keep your distance where it counts.`0`n");
            } elseif (in_array($job, ['Demolition', 'Concrete Cutter'], true) && $plant && function_exists('okgplant_material')) {
                $material = okgplant_material((string) ($args['creaturename'] ?? ''));
                $want = $job === 'Demolition' ? 'metal' : 'concrete';
                if ($material === $want) {
                    $f = 1 - (int) get_module_setting($want) / 100;
                    $args['creaturedefense'] = (int) max(1, round((float) $args['creaturedefense'] * $f));
                    output($want === 'metal'
                        ? "`&Metal. Your kind of job: you know exactly where to cut.`0`n"
                        : "`7Concrete. You set up the saw, check the rebar and cut it in clean blocks.`0`n");
                }
            } elseif ($job === 'Logistics') {
                $f = 1 + (int) get_module_setting('logistics') / 100;
                $args['creaturegold'] = (int) round((float) ($args['creaturegold'] ?? 0) * $f);
            }
            break;
    }
    return $args;
}

/** Asbestos Abatement: full PPE discipline, all day. */
function okgjobs_ppebuff(): void
{
    apply_buff('okgjobs_ppe', [
        'name' => '`#PPE discipline',
        'rounds' => -1,
        'defmod' => 1 + (int) get_module_setting('abatement', 'okgjobs') / 100,
        'allowinpvp' => 1,
        'allowintrain' => 1,
        'schema' => 'module-okgjobs',
    ]);
}

/** The one job change: pick a new job; the old perk goes, the new one comes. */
function okgjobs_run(): void
{
    global $session;
    $jobs = okgjobs_list();
    $job = (string) ($session['user']['race'] ?? '');
    if ((string) httpget('op') === 'keep') {
        set_module_pref('kept', 1);
        page_header('Change job');
        output("`7HR nods and takes the note off the board. `&\"Fine. If you change your mind, the form is under Info in the village.\"`0`n");
        addnav('Navigation');
        villagenav();
        page_footer();
        return;
    }
    page_header('Change job');
    if (!get_module_setting('switch') || get_module_pref('switched') || !isset($jobs[$job])) {
        output("`7HR shakes their head: `&\"You have already changed job once. You are a %s`& now.\"`0`n", $jobs[$job][0] ?? $job);
    } elseif ((string) httpget('to') !== '' && isset($jobs[(string) httpget('to')]) && (string) httpget('to') !== $job) {
        $to = (string) httpget('to');
        $session['user']['race'] = $to;
        set_module_pref('switched', 1);
        if ($to === 'Asbestos Abatement') {
            okgjobs_ppebuff();
        } else {
            strip_buff('okgjobs_ppe');
        }
        debuglog("changed job from $job to $to");
        output("`7HR stamps the form. From today you work in %s`7.`n`^%s`0`n", $jobs[$to][0], $jobs[$to][2]);
    } else {
        output("`7HR slides a form across the desk: `&\"One change, and then that is your job. Think it over.\"`n`n`7You work in %s`7 now.`n`n", $jobs[$job][0]);
        addnav('New job');
        foreach ($jobs as $j => [$label, $desc, $good]) {
            if ($j === $job) {
                continue;
            }
            $link = 'runmodule.php?module=okgjobs&op=switch&to=' . rawurlencode($j);
            rawoutput("<p class='okgjobs-choice'><a href='" . htmlspecialchars($link, ENT_QUOTES) . "'>");
            output_notl('`b%s`b', $label);
            rawoutput('</a><br>');
            okgjobs_hint($jobs[$j]);
            rawoutput('</p>');
            addnav($label, $link);
        }
    }
    addnav('Navigation');
    villagenav();
    page_footer();
}
