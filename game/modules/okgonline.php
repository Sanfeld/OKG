<?php

declare(strict_types=1);

/**
 * OKG: who is on shift now. A short list in the stats panel of the players
 * online, and where they are: in O1, in Simpevarp or down in Clab.
 */

use Lotgd\MySQL\Database;

function okgonline_getmoduleinfo(): array
{
    return [
        'name' => 'On shift now (players online)',
        'author' => 'Sanfeld',
        'version' => '1.0',
        'category' => 'Stat Display',
        'download' => '',
        'settings' => [
            'On shift now,title',
            'minutes' => 'Counts as online when active in the last this many minutes,range,1,60,1|15',
            'max' => 'Show at most this many names (the rest as a number),range,1,30,1|10',
            'where' => 'Show where each player is (O1, Simpevarp, Clab)?,bool|1',
            'self' => 'Include yourself in the stats panel list?,bool|0',
            'panel' => 'Show the list in the stats panel?,bool|1',
            'menu' => 'Show an On shift now entry in the menus of Simpevarp, O1 and Clab?,bool|1',
        ],
    ];
}

function okgonline_install(): bool
{
    module_addhook('charstats');
    foreach (['village', 'forest', 'shades'] as $hook) {
        module_addhook($hook);
    }
    return true;
}

function okgonline_uninstall(): bool
{
    return true;
}

/** Where a player is, from the page they are on. */
function okgonline_where(array $row): string
{
    if (!(int) $row['alive']) {
        return translate_inline('Clab');
    }
    $page = (string) $row['restorepage'];
    if (str_starts_with($page, 'forest.php') || str_starts_with($page, 'healer.php') || str_starts_with($page, 'dragon.php')
        || (str_starts_with($page, 'runmodule.php') && preg_match('/module=(okgplant|okgscanner)/', $page))) {
        return 'O1';
    }
    return translate_inline('Simpevarp');
}

/** The players online now, most recently active first. */
function okgonline_rows(): array
{
    $since = date('Y-m-d H:i:s', strtotime('-' . (int) get_module_setting('minutes') . ' minutes'));
    $accounts = Database::prefix('accounts');
    return Database::getDoctrineConnection()->fetchAllAssociative(
        "SELECT acctid, name, level, race, alive, restorepage, laston FROM $accounts WHERE locked = 0 AND loggedin = 1 AND laston > ? ORDER BY laston DESC",
        [$since]
    );
}

function okgonline_dohook(string $hookname, array $args): array
{
    global $session;
    if (in_array($hookname, ['village', 'forest', 'shades'], true)) {
        if (get_module_setting('menu')) {
            $from = ['village' => 'village.php', 'forest' => 'forest.php', 'shades' => 'shades.php'][$hookname];
            addnav($hookname === 'village' ? ($args['infonav'] ?? 'Info') : 'Other');
            addnav(['On shift now (%s)', count(okgonline_rows())], 'runmodule.php?module=okgonline&op=list&from=' . rawurlencode($from));
        }
        return $args;
    }
    if ($hookname !== 'charstats' || empty($session['user']['loggedin']) || !get_module_setting('panel')) {
        return $args;
    }
    $rows = okgonline_rows();
    if (!get_module_setting('self')) {
        $rows = array_values(array_filter($rows, static fn($r) => (int) $r['acctid'] !== (int) $session['user']['acctid']));
    }
    $max = max(1, (int) get_module_setting('max'));
    $where = (bool) get_module_setting('where');
    addcharstat(sprintf(translate_inline('On shift now (%s)'), count($rows)));
    if (!$rows) {
        addcharstat(translate_inline('Nobody else'), translate_inline('right now'));
    }
    foreach (array_slice($rows, 0, $max) as $row) {
        // Names can carry colour codes; the stat block keeps them.
        addcharstat(\Lotgd\Security\Escape::gameText((string) $row['name']) . '`0', $where ? okgonline_where($row) : '');
    }
    if (count($rows) > $max) {
        addcharstat(translate_inline('And more'), sprintf(translate_inline('%s others'), count($rows) - $max));
    }
    return $args;
}

/** The full list, for anyone who opens it from the menu. */
function okgonline_run(): void
{
    global $session;
    $from = (string) httpget('from');
    if (!in_array($from, ['village.php', 'forest.php', 'shades.php'], true)) {
        $from = 'village.php';
    }
    page_header('On shift now');
    $rows = okgonline_rows();
    output('`c`b`&On shift now`0`b`c`n');
    if (!$rows) {
        output('`7Nobody is on shift right now. The coffee machine hums to itself.`0`n');
    } else {
        output('`7%s on shift right now, the most recently busy first:`0`n`n', count($rows));
        rawoutput("<table class='okgonline'><tr><th>" . translate_inline('Name') . '</th><th>' . translate_inline('Job') . '</th><th>'
            . translate_inline('Level') . '</th><th>' . translate_inline('Where') . '</th><th>' . translate_inline('Last seen') . '</th></tr>');
        foreach ($rows as $row) {
            $ago = max(0, time() - strtotime((string) $row['laston']));
            $seen = $ago < 60 ? translate_inline('just now') : sprintf(translate_inline('%s min ago'), intdiv($ago, 60));
            rawoutput('<tr><td>');
            output_notl('%s`0', \Lotgd\Security\Escape::gameText((string) $row['name']));
            rawoutput('</td><td>' . htmlspecialchars((string) $row['race']) . '</td><td>' . (int) $row['level'] . '</td><td>'
                . htmlspecialchars(okgonline_where($row)) . '</td><td>' . htmlspecialchars($seen) . '</td></tr>');
        }
        rawoutput('</table>');
    }
    addnav('Back');
    $back = ['village.php' => 'Back to Simpevarp', 'forest.php' => 'Back to O1', 'shades.php' => 'Back to Clab'][$from];
    addnav($back, $from);
    page_footer();
}
