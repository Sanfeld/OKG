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
            'self' => 'Include yourself in the list?,bool|0',
        ],
    ];
}

function okgonline_install(): bool
{
    module_addhook('charstats');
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

function okgonline_dohook(string $hookname, array $args): array
{
    global $session;
    if ($hookname !== 'charstats' || empty($session['user']['loggedin'])) {
        return $args;
    }
    $since = date('Y-m-d H:i:s', strtotime('-' . (int) get_module_setting('minutes') . ' minutes'));
    $accounts = Database::prefix('accounts');
    $rows = Database::getDoctrineConnection()->fetchAllAssociative(
        "SELECT acctid, name, alive, restorepage FROM $accounts WHERE locked = 0 AND loggedin = 1 AND laston > ? ORDER BY laston DESC",
        [$since]
    );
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
