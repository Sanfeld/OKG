<?php

declare(strict_types=1);

/**
 * MCP connector: lets Claude (or another MCP client) look after the game.
 *
 * This is a Model Context Protocol server over "Streamable HTTP": every
 * request is one JSON-RPC message POSTed here, and every answer is plain
 * JSON. It is switched on, and its secret key made, on the "Claude
 * connector" page in the Superuser Grotto (module claudeconnector). The
 * connector address is https://<game>/mcp.php?key=<key>; the key can also
 * be sent as "Authorization: Bearer <key>".
 *
 * Tools: overview, creatures, settings, modules, players, logs, petitions,
 * read-only SQL, and (unless switched off) changes to creatures, settings
 * and modules. Every change is written to the game log (category "claude").
 */

use Lotgd\GameLog;
use Lotgd\MySQL\Database;

define('ALLOW_ANONYMOUS', true);
define('OVERRIDE_FORCED_NAV', true);

const MCP_PROTOCOLS = ['2025-06-18', '2025-03-26', '2024-11-05'];

const MCP_CREATURE_FIELDS = [
    'creaturename' => 's', 'creaturecategory' => 's', 'creaturelevel' => 'i', 'creatureweapon' => 's',
    'creaturelose' => 's', 'creaturewin' => 's', 'creaturegold' => 'i', 'creatureexp' => 'i',
    'creaturehealth' => 'i', 'creatureattack' => 'i', 'creaturedefense' => 'i', 'creatureaiscript' => 's',
    'createdby' => 's', 'forest' => 'i', 'graveyard' => 'i',
];

const MCP_PLAYER_FIELDS = 'acctid, login, name, level, dragonkills, experience, gold, goldinbank, gems, alive, hitpoints, maxhitpoints,'
    . ' location, laston, loggedin, superuser, locked, race, sex, age, turns, playerfights, charm, attack, defense, weapon, armor,'
    . ' clanid, regdate, lastip';

require_once __DIR__ . '/common.php';

while (ob_get_level() > 0) {
    ob_end_clean();
}
header_remove('Set-Cookie');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

function mcp_reply(int $status, ?array $body = null): never
{
    http_response_code($status);
    if ($body !== null) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
    exit;
}

// --- Is it switched on, and is the key right? --------------------------------
$enabled = function_exists('is_module_active') && is_module_active('claudeconnector')
    && (bool) get_module_setting('enabled', 'claudeconnector');
$key = (string) get_module_setting('key', 'claudeconnector');
if (!$enabled || strlen($key) < 32) {
    mcp_reply(404, ['error' => 'The connector is switched off. Switch it on in the Superuser Grotto: Claude connector.']);
}
$given = (string) ($_GET['key'] ?? '');
$auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if ($given === '' && preg_match('/^Bearer\s+(\S+)$/i', $auth, $m)) {
    $given = $m[1];
}
if (!hash_equals($key, $given)) {
    usleep(300000);
    mcp_reply(401, ['error' => 'Wrong or missing key.']);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    mcp_reply(405, ['error' => 'POST JSON-RPC messages here.']);
}

$raw = (string) file_get_contents('php://input');
$msg = json_decode($raw, true);
if (!is_array($msg)) {
    mcp_reply(400, ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'Parse error']]);
}

$batch = array_is_list($msg);
$answers = [];
foreach ($batch ? $msg : [$msg] as $one) {
    $answer = is_array($one) ? mcp_handle($one) : mcp_error(null, -32600, 'Invalid request');
    if ($answer !== null) {
        $answers[] = $answer;
    }
}
if ($answers === []) {
    mcp_reply(202);
}
mcp_reply(200, $batch ? $answers : $answers[0]);

// --- JSON-RPC ----------------------------------------------------------------

function mcp_error(mixed $id, int $code, string $message): array
{
    return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
}

function mcp_handle(array $m): ?array
{
    $id = $m['id'] ?? null;
    $method = (string) ($m['method'] ?? '');
    $params = is_array($m['params'] ?? null) ? $m['params'] : [];
    if (!array_key_exists('id', $m)) {
        return null; // a notification, e.g. notifications/initialized
    }
    switch ($method) {
        case 'initialize':
            $want = (string) ($params['protocolVersion'] ?? '');
            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => [
                'protocolVersion' => in_array($want, MCP_PROTOCOLS, true) ? $want : MCP_PROTOCOLS[0],
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => mcp_gamename() . ' game server', 'version' => mcp_version()],
                'instructions' => 'Tools for looking after the game ' . mcp_gamename() . ' (a Legend of the Green Dragon / NB-Core server). '
                    . 'Start with game_overview. Creatures are what players fight in the forest; levels run 1-16 (17-18 are dragon-tier). '
                    . 'Changes are logged in the game log under "claude". Players\' passwords are never shown.',
            ]];
        case 'ping':
            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => new stdClass()];
        case 'tools/list':
            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['tools' => array_values(array_map(
                fn ($name, $t) => ['name' => $name] + array_diff_key($t, ['run' => 1, 'write' => 1]),
                array_keys($f = array_filter(mcp_tools(), fn ($t) => !$t['write'] || mcp_writes())), $f
            ))]];
        case 'tools/call':
            $name = (string) ($params['name'] ?? '');
            $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
            $tools = mcp_tools();
            if (!isset($tools[$name])) {
                return mcp_error($id, -32602, "Unknown tool: $name");
            }
            if ($tools[$name]['write'] && !mcp_writes()) {
                return mcp_result($id, 'Changes are switched off on the Claude connector page in the Superuser Grotto.', true);
            }
            try {
                $out = ($tools[$name]['run'])($args);
                return mcp_result($id, $out, false);
            } catch (InvalidArgumentException $e) {
                return mcp_result($id, $e->getMessage(), true);
            } catch (Throwable $e) {
                return mcp_result($id, 'Error: ' . $e->getMessage(), true);
            }
        default:
            return mcp_error($id, -32601, "Method not found: $method");
    }
}

function mcp_result(mixed $id, mixed $out, bool $isError): array
{
    $text = is_string($out) ? $out : json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError]];
}

// --- Helpers -----------------------------------------------------------------

function mcp_writes(): bool
{
    return (bool) get_module_setting('allowwrites', 'claudeconnector');
}

function mcp_gamename(): string
{
    $n = (string) getsetting('gamename', '');
    return $n !== '' ? $n : (defined('OKG_GAME') ? 'OKG' : 'Legend of the Green Dragon');
}

function mcp_version(): string
{
    // The Sanfeld release (from the updater's status, or the VERSION file), else the engine's own version.
    $prepend = (string) ini_get('auto_prepend_file');
    $status = ($prepend !== '' ? dirname($prepend) : dirname(__DIR__) . '/data') . '/update/status.json';
    if (is_file($status)) {
        $st = json_decode((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($status)), true);
        if (!empty($st['current'])) {
            return (string) $st['current'];
        }
    }
    foreach ([dirname(__DIR__) . '/VERSION', __DIR__ . '/VERSION'] as $f) {
        if (is_file($f)) {
            return trim((string) file_get_contents($f));
        }
    }
    return defined('LOTGD_VERSION') ? (string) LOTGD_VERSION : 'unknown';
}

function mcp_rows(string $sql): array
{
    $res = Database::query($sql);
    $rows = [];
    while ($row = Database::fetchAssoc($res)) {
        $rows[] = $row;
    }
    return $rows;
}

function mcp_q(mixed $v): string
{
    return "'" . Database::escape((string) $v) . "'";
}

function mcp_limit(array $a, int $default = 50, int $max = 500): int
{
    return max(1, min($max, (int) ($a['limit'] ?? $default)));
}

function mcp_log(string $what): void
{
    GameLog::log('Claude connector: ' . $what, 'claude');
}

function mcp_need(array $a, string $k): mixed
{
    if (!isset($a[$k]) || $a[$k] === '') {
        throw new InvalidArgumentException("Missing argument: $k");
    }
    return $a[$k];
}

function mcp_obj(array $props, array $required = []): array
{
    $s = ['type' => 'object', 'properties' => $props === [] ? new stdClass() : $props];
    if ($required !== []) {
        $s['required'] = $required;
    }
    return $s;
}

// --- Tools -------------------------------------------------------------------

function mcp_tools(): array
{
    $int = fn (string $d) => ['type' => 'integer', 'description' => $d];
    $str = fn (string $d) => ['type' => 'string', 'description' => $d];
    $bool = fn (string $d) => ['type' => 'boolean', 'description' => $d];
    $limit = $int('Most rows to return (default 50).');
    $t = [];

    $t['game_overview'] = [
        'description' => 'Overview of the game: name, version, players (total, online, new this week), creatures per level, active modules, open petitions, update status and the latest game-log lines.',
        'inputSchema' => mcp_obj([]), 'write' => false,
        'run' => function (array $a): array {
            $acc = Database::prefix('accounts');
            $one = fn (string $sql) => (int) (Database::fetchAssoc(Database::query($sql))['n'] ?? 0);
            $timeout = (int) getsetting('LOGINTIMEOUT', 900);
            $out = [
                'game' => mcp_gamename(),
                'version' => mcp_version(),
                'server_url' => (string) getsetting('serverurl', ''),
                'village' => (string) getsetting('villagename', ''),
                'players' => [
                    'total' => $one("SELECT COUNT(*) n FROM $acc"),
                    'online_now' => $one("SELECT COUNT(*) n FROM $acc WHERE loggedin = 1 AND laston > DATE_SUB(NOW(), INTERVAL $timeout SECOND)"),
                    'active_last_7_days' => $one("SELECT COUNT(*) n FROM $acc WHERE laston > DATE_SUB(NOW(), INTERVAL 7 DAY)"),
                    'new_last_7_days' => $one("SELECT COUNT(*) n FROM $acc WHERE regdate > DATE_SUB(NOW(), INTERVAL 7 DAY)"),
                    'staff' => $one("SELECT COUNT(*) n FROM $acc WHERE superuser > 0"),
                ],
                'creatures_in_forest_per_level' => array_column(mcp_rows('SELECT creaturelevel AS level, COUNT(*) AS n FROM ' . Database::prefix('creatures') . ' WHERE forest = 1 GROUP BY creaturelevel ORDER BY creaturelevel'), 'n', 'level'),
                'modules' => ['active' => $one('SELECT COUNT(*) n FROM ' . Database::prefix('modules') . ' WHERE active = 1'), 'installed' => $one('SELECT COUNT(*) n FROM ' . Database::prefix('modules'))],
                'open_petitions' => $one('SELECT COUNT(*) n FROM ' . Database::prefix('petitions') . ' WHERE status = 0'),
                'changes_allowed' => mcp_writes(),
            ];
            if (function_exists('gameupdate_status') || (is_module_active('gameupdate') && injectmodule('gameupdate'))) {
                $st = function_exists('gameupdate_status') ? gameupdate_status() : null;
                if ($st) {
                    $out['updates'] = array_intersect_key($st, array_flip(['current', 'latest', 'state', 'checked', 'message', 'autoupdate']));
                }
            }
            $out['latest_game_log'] = mcp_rows('SELECT date, category, severity, message FROM ' . Database::prefix('gamelog') . ' ORDER BY logid DESC LIMIT 10');
            return $out;
        },
    ];

    $t['list_creatures'] = [
        'description' => 'List creatures (what players fight). Filter by level, category, name or whether they appear in the forest.',
        'inputSchema' => mcp_obj(['level' => $int('Creature level 1-18.'), 'category' => $str('Exact category, e.g. "Nuclear".'),
            'search' => $str('Part of the name.'), 'in_forest' => $bool('Only those that appear (true) or do not appear (false) in the forest.'), 'limit' => $limit]),
        'write' => false,
        'run' => function (array $a): array {
            $w = ['1=1'];
            if (isset($a['level'])) {
                $w[] = 'creaturelevel = ' . (int) $a['level'];
            }
            if (isset($a['category'])) {
                $w[] = 'creaturecategory = ' . mcp_q($a['category']);
            }
            if (isset($a['search'])) {
                $w[] = 'creaturename LIKE ' . mcp_q('%' . $a['search'] . '%');
            }
            if (isset($a['in_forest'])) {
                $w[] = 'forest = ' . ($a['in_forest'] ? 1 : 0);
            }
            return mcp_rows('SELECT creatureid, creaturename, creaturecategory, creaturelevel, creatureweapon, creaturehealth, creatureattack, creaturedefense, creatureexp, creaturegold, forest, graveyard, createdby FROM '
                . Database::prefix('creatures') . ' WHERE ' . implode(' AND ', $w) . ' ORDER BY creaturelevel, creaturename LIMIT ' . mcp_limit($a));
        },
    ];

    $t['get_creature'] = [
        'description' => 'All fields of one creature, including its win and lose texts.',
        'inputSchema' => mcp_obj(['id' => $int('creatureid')], ['id']), 'write' => false,
        'run' => function (array $a): array {
            $r = mcp_rows('SELECT * FROM ' . Database::prefix('creatures') . ' WHERE creatureid = ' . (int) mcp_need($a, 'id'));
            if (!$r) {
                throw new InvalidArgumentException('No creature with that id.');
            }
            return $r[0];
        },
    ];

    $t['save_creature'] = [
        'description' => 'Create a creature (leave out id) or change one (give id; only the fields given change). For a new creature, health/attack/defense/exp/gold default to the standard values for its level. forest=1 puts it in the forest; graveyard=1 in the graveyard.',
        'inputSchema' => mcp_obj([
            'id' => $int('creatureid to change; leave out to create.'),
            'creaturename' => $str('Name.'), 'creaturecategory' => $str('Category, e.g. "Nuclear" or "Any level".'),
            'creaturelevel' => $int('Level 1-18.'), 'creatureweapon' => $str('Weapon or attack.'),
            'creaturelose' => $str('Shown when the player defeats it.'), 'creaturewin' => $str('Shown when it kills the player.'),
            'creaturehealth' => $int('Hit points.'), 'creatureattack' => $int('Attack.'), 'creaturedefense' => $int('Defense.'),
            'creatureexp' => $int('Experience given.'), 'creaturegold' => $int('Gold given.'),
            'forest' => $int('1 = appears in the forest, 0 = not.'), 'graveyard' => $int('1 = appears in the graveyard, 0 = not.'),
            'createdby' => $str('Author.'),
        ]),
        'annotations' => ['destructiveHint' => false],
        'write' => true,
        'run' => function (array $a): array {
            $table = Database::prefix('creatures');
            $set = [];
            foreach (MCP_CREATURE_FIELDS as $f => $type) {
                if (array_key_exists($f, $a)) {
                    $set[$f] = $type === 'i' ? (string) (int) $a[$f] : mcp_q($a[$f]);
                }
            }
            if (!empty($a['id'])) {
                $id = (int) $a['id'];
                if (!mcp_rows("SELECT creatureid FROM $table WHERE creatureid = $id")) {
                    throw new InvalidArgumentException('No creature with that id.');
                }
                if ($set === []) {
                    throw new InvalidArgumentException('Nothing to change.');
                }
                Database::query("UPDATE $table SET " . implode(', ', array_map(fn ($k, $v) => "$k = $v", array_keys($set), $set)) . " WHERE creatureid = $id");
                mcp_log("changed creature $id (" . implode(', ', array_keys($set)) . ')');
            } else {
                mcp_need($a, 'creaturename');
                $level = max(1, min(18, (int) ($a['creaturelevel'] ?? 1)));
                $std = mcp_rows("SELECT ROUND(AVG(creaturehealth)) h, ROUND(AVG(creatureattack)) at, ROUND(AVG(creaturedefense)) d, ROUND(AVG(creatureexp)) e, ROUND(AVG(creaturegold)) g FROM $table WHERE creaturelevel = $level")[0] ?? [];
                $defaults = ['creaturelevel' => (string) $level, 'creaturecategory' => "''", 'creatureweapon' => "''", 'creaturelose' => "''", 'creaturewin' => "''",
                    'creaturehealth' => (string) (int) ($std['h'] ?? $level * 10), 'creatureattack' => (string) (int) ($std['at'] ?? $level * 2),
                    'creaturedefense' => (string) (int) ($std['d'] ?? $level * 2), 'creatureexp' => (string) (int) ($std['e'] ?? $level * 12),
                    'creaturegold' => (string) (int) ($std['g'] ?? $level * 35), 'creatureaiscript' => "''", 'createdby' => "'Claude'", 'forest' => '1', 'graveyard' => '0'];
                $set = $set + $defaults;
                $set['oldcreatureexp'] = $set['creatureexp'];
                Database::query("INSERT INTO $table (" . implode(', ', array_keys($set)) . ') VALUES (' . implode(', ', $set) . ')');
                $id = (int) Database::insertId();
                mcp_log("created creature $id " . $a['creaturename']);
            }
            return mcp_rows("SELECT * FROM $table WHERE creatureid = $id")[0];
        },
    ];

    $t['delete_creature'] = [
        'description' => 'Delete a creature for good. To only take it out of the forest, use save_creature with forest=0 instead.',
        'inputSchema' => mcp_obj(['id' => $int('creatureid')], ['id']),
        'annotations' => ['destructiveHint' => true], 'write' => true,
        'run' => function (array $a): string {
            $id = (int) mcp_need($a, 'id');
            $table = Database::prefix('creatures');
            $r = mcp_rows("SELECT creaturename FROM $table WHERE creatureid = $id");
            if (!$r) {
                throw new InvalidArgumentException('No creature with that id.');
            }
            Database::query("DELETE FROM $table WHERE creatureid = $id");
            mcp_log("deleted creature $id " . $r[0]['creaturename']);
            return 'Deleted creature ' . $id . ' (' . $r[0]['creaturename'] . ').';
        },
    ];

    $t['get_settings'] = [
        'description' => 'Read game settings (Game Settings in the Grotto). Give names, or a search word, or nothing for all.',
        'inputSchema' => mcp_obj(['names' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Setting names.'], 'search' => $str('Part of a setting name.')]),
        'write' => false,
        'run' => function (array $a): array {
            $w = '1=1';
            if (!empty($a['names']) && is_array($a['names'])) {
                $w = 'setting IN (' . implode(',', array_map('mcp_q', $a['names'])) . ')';
            } elseif (!empty($a['search'])) {
                $w = 'setting LIKE ' . mcp_q('%' . $a['search'] . '%');
            }
            $rows = mcp_rows('SELECT setting, value FROM ' . Database::prefix('settings') . " WHERE $w ORDER BY setting LIMIT 1000");
            return array_column($rows, 'value', 'setting');
        },
    ];

    $t['set_setting'] = [
        'description' => 'Change one game setting.',
        'inputSchema' => mcp_obj(['name' => $str('Setting name.'), 'value' => $str('New value.')], ['name', 'value']),
        'write' => true,
        'run' => function (array $a): string {
            $name = (string) mcp_need($a, 'name');
            $old = mcp_rows('SELECT value FROM ' . Database::prefix('settings') . ' WHERE setting = ' . mcp_q($name))[0]['value'] ?? null;
            savesetting($name, (string) ($a['value'] ?? ''));
            mcp_log("setting $name: " . var_export($old, true) . ' -> ' . (string) $a['value']);
            return "Setting $name is now " . (string) $a['value'] . ' (was ' . var_export($old, true) . ').';
        },
    ];

    $t['list_modules'] = [
        'description' => 'List installed modules with whether they are active. Filter by active, category or name.',
        'inputSchema' => mcp_obj(['active' => $bool('Only active (true) or inactive (false).'), 'category' => $str('Category.'), 'search' => $str('Part of the module or formal name.'), 'limit' => $int('Most rows (default 200).')]),
        'write' => false,
        'run' => function (array $a): array {
            $w = ['1=1'];
            if (isset($a['active'])) {
                $w[] = 'active = ' . ($a['active'] ? 1 : 0);
            }
            if (isset($a['category'])) {
                $w[] = 'category = ' . mcp_q($a['category']);
            }
            if (isset($a['search'])) {
                $w[] = '(modulename LIKE ' . mcp_q('%' . $a['search'] . '%') . ' OR formalname LIKE ' . mcp_q('%' . $a['search'] . '%') . ')';
            }
            return mcp_rows('SELECT modulename, formalname, category, active, version, moduleauthor FROM ' . Database::prefix('modules')
                . ' WHERE ' . implode(' AND ', $w) . ' ORDER BY category, modulename LIMIT ' . mcp_limit($a, 200, 1000));
        },
    ];

    $t['get_module_settings'] = [
        'description' => 'A module\'s settings: the stored values, and what each setting means (from the module).',
        'inputSchema' => mcp_obj(['module' => $str('Module name, e.g. "nuclearevents".')], ['module']), 'write' => false,
        'run' => function (array $a): array {
            $mod = (string) mcp_need($a, 'module');
            $vals = array_column(mcp_rows('SELECT setting, value FROM ' . Database::prefix('module_settings') . ' WHERE modulename = ' . mcp_q($mod)), 'value', 'setting');
            $defs = [];
            if (injectmodule($mod, true) && function_exists($mod . '_getmoduleinfo')) {
                $info = ($mod . '_getmoduleinfo')();
                foreach ((array) ($info['settings'] ?? []) as $k => $v) {
                    if (is_string($k)) {
                        $defs[$k] = $v;
                    }
                }
            }
            return ['module' => $mod, 'values' => $vals, 'definitions' => $defs];
        },
    ];

    $t['set_module_setting'] = [
        'description' => 'Change one setting of a module.',
        'inputSchema' => mcp_obj(['module' => $str('Module name.'), 'name' => $str('Setting name.'), 'value' => $str('New value.')], ['module', 'name', 'value']),
        'write' => true,
        'run' => function (array $a): string {
            $mod = (string) mcp_need($a, 'module');
            $name = (string) mcp_need($a, 'name');
            if ($mod === 'claudeconnector') {
                throw new InvalidArgumentException('The connector\'s own settings can only be changed in the Grotto.');
            }
            set_module_setting($name, (string) ($a['value'] ?? ''), $mod);
            mcp_log("module setting $mod.$name -> " . (string) $a['value']);
            return "Module $mod: $name is now " . (string) $a['value'] . '.';
        },
    ];

    $t['set_module_active'] = [
        'description' => 'Activate or deactivate an installed module.',
        'inputSchema' => mcp_obj(['module' => $str('Module name.'), 'active' => $bool('true = activate, false = deactivate.')], ['module', 'active']),
        'write' => true,
        'run' => function (array $a): string {
            $mod = (string) mcp_need($a, 'module');
            if ($mod === 'claudeconnector') {
                throw new InvalidArgumentException('The connector can only be switched off in the Grotto.');
            }
            if (!mcp_rows('SELECT modulename FROM ' . Database::prefix('modules') . ' WHERE modulename = ' . mcp_q($mod))) {
                throw new InvalidArgumentException('That module is not installed.');
            }
            $ok = !empty($a['active']) ? activate_module($mod) : deactivate_module($mod);
            mcp_log(($a['active'] ? 'activated' : 'deactivated') . " module $mod");
            return $ok ? "Module $mod is now " . ($a['active'] ? 'active.' : 'inactive.') : "Could not change module $mod.";
        },
    ];

    $t['list_players'] = [
        'description' => 'List player accounts (never passwords or e-mail addresses). Sort by last online, level or newest.',
        'inputSchema' => mcp_obj(['online_only' => $bool('Only those online now.'), 'search' => $str('Part of the login or name.'),
            'order' => ['type' => 'string', 'enum' => ['laston', 'level', 'newest', 'dragonkills'], 'description' => 'Sort order (default laston).'], 'limit' => $limit]),
        'write' => false,
        'run' => function (array $a): array {
            $w = ['1=1'];
            if (!empty($a['online_only'])) {
                $w[] = 'loggedin = 1 AND laston > DATE_SUB(NOW(), INTERVAL ' . (int) getsetting('LOGINTIMEOUT', 900) . ' SECOND)';
            }
            if (!empty($a['search'])) {
                $w[] = '(login LIKE ' . mcp_q('%' . $a['search'] . '%') . ' OR name LIKE ' . mcp_q('%' . $a['search'] . '%') . ')';
            }
            $order = ['level' => 'level DESC, experience DESC', 'newest' => 'regdate DESC', 'dragonkills' => 'dragonkills DESC, level DESC'][$a['order'] ?? ''] ?? 'laston DESC';
            return mcp_rows('SELECT acctid, login, name, level, dragonkills, location, laston, loggedin, superuser > 0 AS staff, locked, regdate FROM '
                . Database::prefix('accounts') . ' WHERE ' . implode(' AND ', $w) . " ORDER BY $order LIMIT " . mcp_limit($a));
        },
    ];

    $t['get_player'] = [
        'description' => 'One player\'s character: stats, gold, location, equipment, when last online.',
        'inputSchema' => mcp_obj(['id' => $int('acctid'), 'login' => $str('Login name (instead of id).')]), 'write' => false,
        'run' => function (array $a): array {
            $w = !empty($a['id']) ? 'acctid = ' . (int) $a['id'] : 'login = ' . mcp_q(mcp_need($a, 'login'));
            $r = mcp_rows('SELECT ' . MCP_PLAYER_FIELDS . ' FROM ' . Database::prefix('accounts') . " WHERE $w LIMIT 1");
            if (!$r) {
                throw new InvalidArgumentException('No such player.');
            }
            return $r[0];
        },
    ];

    $t['read_log'] = [
        'description' => 'Recent lines from a log: gamelog (game events and errors), debuglog (player actions), news (the daily news) or petitions (help requests from players).',
        'inputSchema' => mcp_obj(['log' => ['type' => 'string', 'enum' => ['gamelog', 'debuglog', 'news', 'petitions'], 'description' => 'Which log.'],
            'search' => $str('Only lines containing this text.'), 'category' => $str('gamelog only: category.'),
            'open_only' => $bool('petitions only: only unhandled ones.'), 'limit' => $limit], ['log']),
        'write' => false,
        'run' => function (array $a): array {
            $s = isset($a['search']) ? mcp_q('%' . $a['search'] . '%') : null;
            $n = mcp_limit($a);
            switch ((string) mcp_need($a, 'log')) {
                case 'gamelog':
                    $w = ['1=1'];
                    if ($s) {
                        $w[] = "message LIKE $s";
                    }
                    if (isset($a['category'])) {
                        $w[] = 'category = ' . mcp_q($a['category']);
                    }
                    return mcp_rows('SELECT logid, date, category, severity, who, message FROM ' . Database::prefix('gamelog') . ' WHERE ' . implode(' AND ', $w) . " ORDER BY logid DESC LIMIT $n");
                case 'debuglog':
                    return mcp_rows('SELECT d.date, a.login AS actor, d.target, d.field, d.value, d.message FROM ' . Database::prefix('debuglog') . ' d LEFT JOIN '
                        . Database::prefix('accounts') . ' a ON a.acctid = d.actor' . ($s ? " WHERE d.message LIKE $s" : '') . " ORDER BY d.id DESC LIMIT $n");
                case 'news':
                    return mcp_rows('SELECT newsdate, newstext FROM ' . Database::prefix('news') . ($s ? " WHERE newstext LIKE $s" : '') . " ORDER BY newsid DESC LIMIT $n");
                case 'petitions':
                    $w = ['1=1'];
                    if (!empty($a['open_only'])) {
                        $w[] = 'p.status = 0';
                    }
                    if ($s) {
                        $w[] = "p.body LIKE $s";
                    }
                    return mcp_rows('SELECT p.petitionid, p.date, p.status, a.login AS author, p.body FROM ' . Database::prefix('petitions') . ' p LEFT JOIN '
                        . Database::prefix('accounts') . ' a ON a.acctid = p.author WHERE ' . implode(' AND ', $w) . " ORDER BY p.petitionid DESC LIMIT $n");
            }
            throw new InvalidArgumentException('Unknown log.');
        },
    ];

    $t['sql_select'] = [
        'description' => 'Run one read-only SQL query (SELECT, SHOW, DESCRIBE or EXPLAIN) against the game database, for anything the other tools do not cover. Returns at most 200 rows. Password and e-mail columns are hidden.',
        'inputSchema' => mcp_obj(['query' => $str('One SELECT/SHOW/DESCRIBE/EXPLAIN statement. Table names have no prefix unless the game uses one.')], ['query']),
        'annotations' => ['readOnlyHint' => true], 'write' => false,
        'run' => function (array $a): array {
            $sql = trim((string) mcp_need($a, 'query'));
            $sql = rtrim($sql, "; \t\n\r");
            if (!preg_match('/^(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN)\b/i', $sql) || str_contains($sql, ';')
                || preg_match('/\b(INTO\s+(OUT|DUMP)FILE|LOAD_FILE|SLEEP|BENCHMARK|FOR\s+UPDATE|LOCK\s+IN)\b/i', $sql)) {
                throw new InvalidArgumentException('Only one SELECT, SHOW, DESCRIBE or EXPLAIN statement is allowed.');
            }
            Database::query('SET SESSION TRANSACTION READ ONLY');
            try {
                $res = Database::query($sql);
                $rows = [];
                while (count($rows) < 200 && ($row = Database::fetchAssoc($res))) {
                    foreach ($row as $k => $v) {
                        if (preg_match('/pass|emailaddress|replaceemail|emailvalidation|forgottenpassword/i', (string) $k)) {
                            $row[$k] = '(hidden)';
                        }
                    }
                    $rows[] = $row;
                }
            } finally {
                Database::query('SET SESSION TRANSACTION READ WRITE');
            }
            return ['rows' => $rows, 'shown' => count($rows), 'note' => count($rows) === 200 ? 'Stopped at 200 rows.' : null];
        },
    ];

    return $t;
}
