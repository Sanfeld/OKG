<?php

declare(strict_types=1);

/**
 * Revenge: a player killed in their sleep (in the fields or at the inn) gets
 * one chance to strike back at the killer for a while afterwards: wherever
 * the killer sleeps, whatever their level, and the killer's guard is down.
 *
 * The fight itself is the game's own PvP fight (pvp.php), so it costs one of
 * the day's player fights and the killer must not be online right now.
 */

use Lotgd\AddNews;
use Lotgd\MySQL\Database;

function revenge_getmoduleinfo(): array
{
    return [
        'name' => 'Revenge',
        'version' => '1.0',
        'author' => 'Sanfeld',
        'category' => 'PVP',
        'download' => '',
        // The Revenge button in the "You were killed" mail opens the fight
        // from outside the page's links; op=strike checks everything itself.
        'override_forced_nav' => true,
        'settings' => [
            'Revenge,title',
            'hours' => 'How long the chance for revenge lasts (real hours),range,1,168,1|48',
            'fury' => 'The killer\'s defence is lowered this much in the revenge fight (percent),range,0,50,5|15',
            'bonus' => 'Extra experience for a revenge win (per level of the killer),range,0,100,5|20',
        ],
        'prefs' => [
            'Revenge,title',
            'killer' => 'Account id of the last player who killed you in your sleep,int|0',
            'killername' => 'Their name,text|',
            'killedat' => 'When it happened (unix time),int|0',
            'pending' => 'Revenge fight under way against this account id,int|0',
        ],
    ];
}

function revenge_install(): bool
{
    module_addhook('pvpwin');
    module_addhook('pvploss');
    module_addhook('pvpadjust');
    module_addhook('village');
    module_addhook('mailread');
    return true;
}

function revenge_uninstall(): bool
{
    return true;
}

/** The killer this player may still take revenge on, or 0. */
function revenge_target(): int
{
    $killer = (int) get_module_pref('killer');
    if ($killer <= 0) {
        return 0;
    }
    $hours = max(1, (int) get_module_setting('hours'));
    if ((int) get_module_pref('killedat') + $hours * 3600 < time()) {
        revenge_clear();
        return 0;
    }
    return $killer;
}

function revenge_clear(): void
{
    set_module_pref('killer', 0);
    set_module_pref('killername', '');
    set_module_pref('killedat', 0);
    set_module_pref('pending', 0);
}

function revenge_dohook(string $hookname, array $args): array
{
    global $session;

    switch ($hookname) {
        case 'pvpwin':
            $victim = (int) ($args['badguy']['acctid'] ?? 0);
            $pending = (int) get_module_pref('pending');
            if ($victim > 0 && $pending === $victim) {
                // Revenge taken. The score is settled: no revenge back for it.
                $bonus = (int) get_module_setting('bonus') * max(1, (int) ($args['badguy']['creaturelevel'] ?? 1));
                if ($bonus > 0) {
                    $session['user']['experience'] += $bonus;
                    output("`n`^Revenge is sweet: you gain `&%s`^ extra experience.`0`n", $bonus);
                }
                AddNews::add(
                    "`%%s`3 took revenge on `^%s`3 for being killed in their sleep!",
                    $session['user']['name'],
                    (string) ($args['badguy']['creaturename'] ?? '')
                );
                $args['handled'] = true;
                revenge_clear();
                break;
            }
            if ($victim > 0) {
                // The victim may strike back at this player.
                set_module_pref('killer', (int) $session['user']['acctid'], 'revenge', $victim);
                set_module_pref('killername', (string) $session['user']['name'], 'revenge', $victim);
                set_module_pref('killedat', time(), 'revenge', $victim);
                set_module_pref('pending', 0, 'revenge', $victim);
            }
            break;

        case 'pvpadjust':
            // The revenge fight: the killer fights at a disadvantage.
            if ((int) ($args['acctid'] ?? 0) > 0 && (int) get_module_pref('pending') === (int) $args['acctid']) {
                $fury = max(0, min(50, (int) get_module_setting('fury')));
                $args['creaturedefense'] = max(1, (int) round((int) $args['creaturedefense'] * (100 - $fury) / 100));
                output("`\$Revenge drives your hand: %s`\$ will not find it easy to stop you.`0`n", $args['creaturename']);
            }
            break;

        case 'pvploss':
            $victim = (int) ($args['badguy']['acctid'] ?? 0);
            if ($victim > 0 && (int) get_module_pref('pending') === $victim) {
                output("`n`\$Your revenge failed. Let it go -- this time.`0`n");
                revenge_clear();
            }
            break;

        case 'mailread':
            // A Revenge button under the "You were killed" system mail.
            $message = $args['message'] ?? [];
            if ((int) ($message['msgfrom'] ?? -1) !== 0 || strpos((string) ($args['rawsubject'] ?? ''), 'You were killed') === false) {
                break;
            }
            if (!$session['user']['alive'] && revenge_target() > 0) {
                $args['html'] .= "<p class='revenge-note'>" . appoencode(translate_inline('`7Back on your feet after the next new day, you can take your revenge.`0')) . '</p>';
                break;
            }
            $killer = revenge_target();
            $name = full_sanitize((string) get_module_pref('killername'));
            if ($killer === 0 || $name === '' || strpos(full_sanitize((string) ($message['body'] ?? '')), $name) === false) {
                break;
            }
            $href = 'runmodule.php?module=revenge&op=strike';
            $label = htmlspecialchars(sprintf(translate_inline('Revenge on %s'), $name), ENT_QUOTES);
            // Mail opens in its own window: send the game window there and close this one.
            $args['html'] .= "<a class='button revenge-btn' href='$href' target='_top'"
                . " onclick=\"if (window.opener && !window.opener.closed) { window.opener.location.href = this.href; window.close(); return false; }\">"
                . $label . '</a>';
            break;

        case 'village':
            if (!$session['user']['alive'] || revenge_target() === 0) {
                break;
            }
            tlschema($args['schemas']['fightnav']);
            addnav($args['fightnav']);
            tlschema();
            addnav(
                ['`$Revenge on %s`0', sanitize((string) get_module_pref('killername'))],
                'runmodule.php?module=revenge&op=strike'
            );
            break;
    }

    return $args;
}

function revenge_run(): void
{
    global $session;

    page_header('Revenge');
    // In the middle of a fight (the button can be pressed from the mail at
    // any time)? The page the player is on says so: a fight page. (The last
    // monster stays stored after every fight, so that alone says nothing.)
    $restore = (string) ($session['user']['restorepage'] ?? '');
    if (preg_match('/[?&]op=(fight|run)(&|$)/', $restore)) {
        output("`7You are in the middle of a fight. Finish it first -- revenge will keep.`0`n");
        addnav('Navigation');
        addnav('Back to the fight', $restore);
        page_footer();
        return;
    }
    $killer = revenge_target();
    $row = null;
    if ($killer > 0) {
        $result = Database::query(
            'SELECT acctid, name, alive FROM ' . Database::prefix('accounts') . ' WHERE acctid = ' . $killer
        );
        $row = Database::fetchAssoc($result) ?: null;
    }

    if ($row === null) {
        revenge_clear();
        output("`7Whoever it was, they are gone. There is nobody left to take revenge on.`0`n");
    } elseif (!$session['user']['alive']) {
        output("`7You are in no state to take revenge on anybody right now.`0`n");
    } elseif (!(int) $row['alive']) {
        output("`7%s`7 is already dead. Revenge will have to wait until they are back on their feet.`0`n", $row['name']);
    } elseif ((int) $session['user']['playerfights'] < 1) {
        output("`7You are too tired to fight another player today. Your revenge will keep until tomorrow, if it does not wait too long.`0`n");
    } else {
        set_module_pref('pending', $killer);
        redirect('pvp.php?act=attack&name=' . $killer);
    }

    addnav('Navigation');
    villagenav();
    page_footer();
}
