<?php

declare(strict_types=1);

/**
 * Player List: a staff page in the Superuser Grotto (Editors) listing every
 * account: when it was created, when it was last online, and its character
 * (level, dragon kills, race, specialty, gold, gems, location, clan...).
 * The list can be searched and sorted; on a phone each player is a card.
 */

use Lotgd\Forms;
use Lotgd\MySQL\Database;
use Lotgd\Nav\SuperuserNav;
use Lotgd\SuAccess;

function playerlist_getmoduleinfo(): array
{
    return [
        'name' => 'Player List',
        'version' => '1.0',
        'author' => 'Sanfeld',
        'category' => 'Administrative',
        'download' => '',
    ];
}

function playerlist_install(): bool
{
    module_addhook('superuser');
    return true;
}

function playerlist_uninstall(): bool
{
    return true;
}

function playerlist_dohook(string $hookname, array $args): array
{
    global $session;
    if ($hookname === 'superuser' && ($session['user']['superuser'] & SU_EDIT_USERS)) {
        addnav('Editors');
        addnav('Player List', 'runmodule.php?module=playerlist');
    }
    return $args;
}

/** "3 hours ago", "2 days ago", "never". */
function playerlist_ago(?string $when): string
{
    $t = $when ? strtotime($when) : false;
    if (!$t || $t < 86400 * 365) {
        return translate_inline('never');
    }
    $s = time() - $t;
    if ($s < 60) {
        return translate_inline('just now');
    }
    foreach ([[86400 * 365, 'year'], [86400 * 30, 'month'], [86400 * 7, 'week'], [86400, 'day'], [3600, 'hour'], [60, 'minute']] as [$len, $unit]) {
        if ($s >= $len) {
            $n = (int) floor($s / $len);
            return sprintf(translate_inline('%s %s ago'), $n, translate_inline($n === 1 ? $unit : $unit . 's'));
        }
    }
    return translate_inline('just now');
}

function playerlist_run(): void
{
    SuAccess::check(SU_EDIT_USERS);
    page_header('Player List');
    SuperuserNav::render();
    addnav('Player List');
    addnav('Refresh', 'runmodule.php?module=playerlist');

    $acc = Database::prefix('accounts');
    $clans = Database::prefix('clans');
    $timeout = (int) getsetting('LOGINTIMEOUT', 900);
    $res = Database::query("SELECT a.acctid, a.login, a.name, a.regdate, a.laston, a.loggedin, a.level, a.dragonkills, a.race, a.specialty,
            a.gold, a.goldinbank, a.gems, a.location, a.alive, a.superuser, a.locked, a.age, a.experience, a.weapon, a.armor,
            a.loggedin = 1 AND a.laston > DATE_SUB(NOW(), INTERVAL $timeout SECOND) AS online, c.clanname
        FROM $acc a LEFT JOIN $clans c ON c.clanid = a.clanid
        ORDER BY a.laston DESC");
    $rows = [];
    while ($row = Database::fetchAssoc($res)) {
        $rows[] = $row;
    }
    $specialties = modulehook('specialtynames', []);

    $total = count($rows);
    $online = count(array_filter($rows, fn ($r) => (int) $r['online'] === 1));
    $week = strtotime('-7 days');
    $newWeek = count(array_filter($rows, fn ($r) => strtotime((string) $r['regdate']) >= $week));
    $activeWeek = count(array_filter($rows, fn ($r) => strtotime((string) $r['laston']) >= $week));
    output('`bPlayers:`b %s · `@online now:`0 %s · `^new this week:`0 %s · `#active this week:`0 %s`n`n', $total, $online, $newWeek, $activeWeek);

    $attrs = Forms::dataTableAttributes([
        'order' => [[3, 'desc']],
        'pageLength' => 25,
        'language' => [
            'search' => translate_inline('Search'),
            'searchPlaceholder' => translate_inline('Name, place, race...'),
            'emptyTable' => translate_inline('No players.'),
            'zeroRecords' => translate_inline('No matching players.'),
            'info' => translate_inline('Showing _START_ to _END_ of _TOTAL_ players'),
            'infoEmpty' => translate_inline('No players'),
            'lengthMenu' => translate_inline('Show _MENU_ players'),
        ],
    ]);
    $h = fn (string $s) => htmlspecialchars(translate_inline($s), ENT_QUOTES);
    rawoutput("<div class='playerlist'><table class='table table-striped table-hover nd-cardtable playerlist__table'$attrs><thead><tr>"
        . '<th>' . $h('Character') . '</th><th>' . $h('Login') . '</th><th>' . $h('Created') . '</th><th>' . $h('Last on') . '</th>'
        . '<th>' . $h('Level') . '</th><th>' . $h('Dragon kills') . '</th><th>' . $h('Race') . '</th><th>' . $h('Specialty') . '</th>'
        . '<th>' . $h('Gold') . '</th><th>' . $h('Gems') . '</th><th>' . $h('Location') . '</th><th>' . $h('Clan') . '</th>'
        . '</tr></thead><tbody>');

    foreach ($rows as $r) {
        $id = (int) $r['acctid'];
        $edit = "user.php?op=edit&userid=$id";
        addnav('', $edit);
        $status = [];
        if ((int) $r['online'] === 1) {
            $status[] = "<span class='playerlist__tag playerlist__tag--online'>" . $h('online') . '</span>';
        }
        if (!(int) $r['alive']) {
            $status[] = "<span class='playerlist__tag playerlist__tag--dead'>" . $h('dead') . '</span>';
        }
        if ((int) $r['superuser'] > 0) {
            $status[] = "<span class='playerlist__tag playerlist__tag--staff'>" . $h('staff') . '</span>';
        }
        if ((int) $r['locked']) {
            $status[] = "<span class='playerlist__tag playerlist__tag--locked'>" . $h('locked') . '</span>';
        }
        $created = strtotime((string) $r['regdate']);
        $last = strtotime((string) $r['laston']);
        $spec = (string) $r['specialty'];
        $specName = $spec !== '' && isset($specialties[$spec]) ? $specialties[$spec] : ($spec !== '' ? $spec : '–');
        $label = fn (string $s) => " data-label='" . $h($s) . "'";

        rawoutput("<tr><td" . $label('Character') . "><a href='" . htmlspecialchars($edit, ENT_QUOTES) . "'>");
        output_notl('%s', $r['name']);
        rawoutput('</a> ' . implode(' ', $status) . '</td>');
        rawoutput("<td" . $label('Login') . ">" . htmlspecialchars((string) $r['login'], ENT_QUOTES) . '</td>');
        rawoutput("<td" . $label('Created') . " data-order='" . (int) $created . "'>" . ($created ? date('Y-m-d', $created) : '–')
            . " <span class='playerlist__ago'>" . htmlspecialchars(playerlist_ago((string) $r['regdate']), ENT_QUOTES) . '</span></td>');
        rawoutput("<td" . $label('Last on') . " data-order='" . (int) $last . "'>" . ($last ? date('Y-m-d H:i', $last) : '–')
            . " <span class='playerlist__ago'>" . htmlspecialchars(playerlist_ago((string) $r['laston']), ENT_QUOTES) . '</span></td>');
        rawoutput("<td" . $label('Level') . ">" . (int) $r['level'] . '</td>');
        rawoutput("<td" . $label('Dragon kills') . ">" . (int) $r['dragonkills'] . '</td>');
        rawoutput("<td" . $label('Race') . ">" . htmlspecialchars((string) ($r['race'] !== '' ? translate_inline((string) $r['race']) : '–'), ENT_QUOTES) . '</td>');
        rawoutput("<td" . $label('Specialty') . ">");
        output_notl('%s', $specName);
        rawoutput('</td>');
        rawoutput("<td" . $label('Gold') . " data-order='" . ((int) $r['gold'] + (int) $r['goldinbank']) . "'>" . number_format((int) $r['gold'])
            . " <span class='playerlist__ago'>+ " . number_format((int) $r['goldinbank']) . ' ' . $h('in the bank') . '</span></td>');
        rawoutput("<td" . $label('Gems') . ">" . (int) $r['gems'] . '</td>');
        rawoutput("<td" . $label('Location') . ">" . htmlspecialchars((string) $r['location'], ENT_QUOTES) . '</td>');
        rawoutput("<td" . $label('Clan') . ">");
        output_notl('%s', $r['clanname'] ?? '–');
        rawoutput('</td></tr>');
    }
    rawoutput('</tbody></table></div>');
    output('`n`7Tap a name to open the player in the User Editor.`0`n');
    page_footer();
}
