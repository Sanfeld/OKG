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
 *  - Demolition: heavy cutting all day; two extra fights in O1 every day.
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
        ],
    ];
}

/** job => [short name, what the job does, what it is good at] */
function okgjobs_list(): array
{
    return [
        'Electrician' => ['`^Electrician`0', 'You know every cable in O1, and you never cut anything before the power is isolated and verified dead.', 'Plant systems defend less against you: the power is already off.'],
        'Radiation Protection' => ['`$Radiation Protection`0', 'The red helmet. You measure before anyone else touches anything, and you can read a dose rate the way others read a clock.', 'SMA and MLA pieces hit you less hard, and a wrong sort costs you half the dose.'],
        'Logistics' => ['`@Logistics`0', 'Boxes, lifts, trucks and transport papers. Nothing leaves O1 without passing through your hands.', 'You earn more gold from every fight: you know what everything is worth.'],
        'Waste' => ['`2Waste`0', "The Waste department's own. Free class, DFA, SMA or MLA: you can tell at a glance.", 'After each win you are shown the right box, and sorting right pays double.'],
        'Demolition' => ['`&Demolition`0', 'Saws, torches and hydraulic shears from morning to night. Concrete is just stone that has not met you yet.', 'You get extra fights in O1 every day.'],
    ];
}

function okgjobs_install(): bool
{
    foreach (['chooserace', 'setrace', 'newday', 'charstats', 'racenames'] as $hook) {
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
                output('`7%s `^%s`0', $desc, $good);
                rawoutput('</p>');
                addnav($label, $link);
            }
            break;

        case 'setrace':
            if (isset($jobs[$job])) {
                [$label, , $good] = $jobs[$job];
                output("`7You sign the contract: you work in %s`7 at OKG.`n`^%s`0`n", $label, $good);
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
            if ($job === 'Demolition') {
                $extra = (int) get_module_setting('demolition');
                if ($extra > 0) {
                    $session['user']['turns'] += $extra;
                    $args['turnstoday'] .= ", Job (Demolition): $extra";
                    output("`n`&Demolition starts early: you get `^%s extra`& fights in O1 today.`n`0", $extra);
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
            } elseif ($job === 'Logistics') {
                $f = 1 + (int) get_module_setting('logistics') / 100;
                $args['creaturegold'] = (int) round((float) ($args['creaturegold'] ?? 0) * $f);
            }
            break;
    }
    return $args;
}
