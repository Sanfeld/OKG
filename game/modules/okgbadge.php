<?php

declare(strict_types=1);

/**
 * OKG: coloured name badges at the Coffee Machine.
 *
 * Name Colorization (Eric Stevens' core namecolor module), paid in blades
 * (gold) instead of donation points, and printed on the label maker next to
 * the Coffee Machine instead of sold in the Lodge.
 */

use Lotgd\AddNews;
use Lotgd\Names;
use Lotgd\Sanitize;

function okgbadge_getmoduleinfo(): array
{
    return [
        'name' => 'Coloured name badges (Coffee Machine)',
        'author' => 'Sanfeld, after Eric Stevens',
        'version' => '1.0',
        'category' => 'Village',
        'download' => '',
        'settings' => [
            'Coloured name badges,title',
            'firstcost' => 'The first badge costs this many blades,range,0,20000,100|2000',
            'nextcost' => 'Every badge after that costs this many blades,range,0,20000,50|250',
            'maxcolors' => 'Most colour changes in a name,range,1,30,1|10',
            'bold' => 'Allow bold?,bool|1',
            'italics' => 'Allow italics?,bool|1',
            'news' => 'A new badge makes the news?,bool|1',
        ],
        'prefs' => [
            'Coloured name badges,title',
            'bought' => 'Has printed a badge before,bool|0',
        ],
    ];
}

function okgbadge_install(): bool
{
    module_addhook('gypsy');
    return true;
}

function okgbadge_uninstall(): bool
{
    return true;
}

function okgbadge_cost(): int
{
    return (int) get_module_setting(get_module_pref('bought') ? 'nextcost' : 'firstcost');
}

function okgbadge_dohook(string $hookname, array $args): array
{
    if ($hookname === 'gypsy') {
        addnav('The label maker');
        addnav(['Print a coloured name badge (%s gold)', okgbadge_cost()], 'runmodule.php?module=okgbadge&op=start');
    }
    return $args;
}

/** The new name as typed, with what is not allowed taken out. */
function okgbadge_clean(string $name): string
{
    $name = str_replace('`0', '', $name);
    if (!get_module_setting('bold')) {
        $name = str_replace('`b', '', $name);
    }
    if (!get_module_setting('italics')) {
        $name = str_replace('`i', '', $name);
    }
    return (string) preg_replace('/`[cHwn]/', '', $name);
}

/** Why the name cannot be printed, or '' when it can. */
function okgbadge_problem(string $name): string
{
    $current = Names::getPlayerBasename();
    if (strtolower(Sanitize::sanitize($current)) !== strtolower(Sanitize::sanitize($name))) {
        return translate_inline('The label maker only prints your own name: the same letters in the same order. You can add or remove colours and change capitals, nothing else.');
    }
    if (strlen($name) > 30) {
        return translate_inline('That is too long for the label tape: 30 characters at most, colour codes included.');
    }
    if (substr_count($name, '`') > (int) get_module_setting('maxcolors')) {
        return sprintf(translate_inline('Too many colours: the ribbon runs out after %s.'), get_module_setting('maxcolors'));
    }
    return '';
}

function okgbadge_form(string $value): void
{
    $current = Names::getPlayerBasename();
    output('`7Your badge says %s`7 right now (typed as: ', $current);
    rawoutput(htmlspecialchars($current, ENT_QUOTES));
    output('`7).`n`nType your name with colour codes, then look at it first:`n');
    rawoutput("<form action='runmodule.php?module=okgbadge&op=preview' method='POST'><input name='newname' maxlength='60' value=\""
        . htmlspecialchars($value, ENT_COMPAT) . "\"> <input type='submit' class='button' value='" . translate_inline('Preview') . "'></form>");
    addnav('', 'runmodule.php?module=okgbadge&op=preview');
}

function okgbadge_run(): void
{
    global $session;
    $op = (string) httpget('op');
    $cost = okgbadge_cost();
    page_header('The Coffee Machine');
    output('`3`bThe label maker`b`0`n`n');

    if ($op === 'start') {
        output('`7Next to the Coffee Machine sits a label maker that somebody "borrowed" from the tool crib years ago.');
        output('A handwritten note is taped to it: `&"Coloured name badges. Blades in the slot. `^%s`& per badge, no refunds, no swear words."`7`n`n', $cost);
        if (!get_module_pref('bought')) {
            output('`7Under it, in smaller writing: `&"After your first one: `^%s`& blades."`7`n`n', get_module_setting('nextcost'));
        }
        if ($session['user']['gold'] < $cost) {
            output('`7You count your blades. `^%s`7. The label maker does not do credit.`n', $session['user']['gold']);
        } else {
            okgbadge_form(Names::getPlayerBasename());
        }
    } elseif ($op === 'preview') {
        $name = okgbadge_clean((string) httppost('newname'));
        $problem = okgbadge_problem($name);
        if ($problem !== '') {
            output('`$%s`0`n`n', $problem);
            okgbadge_form($name);
        } else {
            output('`7The label maker whirs and shows you a preview:`n`n`c%s`0`c`n`7Print it for `^%s`7 blades?`n', $name, $cost);
            $link = 'runmodule.php?module=okgbadge&op=print&name=' . rawurlencode($name);
            addnav('Print it?');
            addnav('Yes, print it', $link);
            addnav('No, try again', 'runmodule.php?module=okgbadge&op=start');
        }
    } elseif ($op === 'print') {
        $name = okgbadge_clean(rawurldecode((string) httpget('name')));
        $problem = okgbadge_problem($name);
        if ($problem !== '') {
            output('`$%s`0`n', $problem);
        } elseif ($session['user']['gold'] < $cost) {
            output('`7You are short of blades. The label maker does not do credit.`n');
        } else {
            $session['user']['gold'] -= $cost;
            debuglog("spent $cost gold on a coloured name badge");
            set_module_pref('bought', 1);
            $from = $session['user']['name'];
            $session['user']['playername'] = $name;
            $session['user']['name'] = Names::changePlayerName($name);
            if (get_module_setting('news')) {
                AddNews::add('%s`^ printed a new name badge and is now known as %s`^.', $from, $session['user']['name']);
            }
            output('`7The label maker chews on your blades, thinks about it, and spits out a shiny new badge:`n`n`c%s`0`c`n', $session['user']['name']);
            output('`7You stick it on your helmet. It is crooked. Nobody will mention it.`n');
            modulehook('namechange', []);
        }
    }
    addnav('Back');
    addnav('Back to the Coffee Machine', 'gypsy.php');
    villagenav();
    page_footer();
}
