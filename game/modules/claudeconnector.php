<?php

declare(strict_types=1);

/**
 * Claude connector: the Grotto page for mcp.php, the game's MCP server.
 *
 * Switch the connector on here, copy its address into Claude (Settings ->
 * Connectors -> Add custom connector) and Claude can look after the game:
 * creatures, settings, modules, players, logs and petitions. The address
 * holds a secret key; making a new key cuts off the old address at once.
 */

use Lotgd\Nav;
use Lotgd\Nav\SuperuserNav;
use Lotgd\SuAccess;

function claudeconnector_getmoduleinfo(): array
{
    return [
        'name' => 'Claude connector (MCP)',
        'category' => 'Administrative',
        'version' => '1.0',
        'author' => 'Sanfeld',
        'download' => '',
        'settings' => [
            'Claude connector,title',
            'enabled' => 'Connector switched on?,bool|0',
            'allowwrites' => 'Allow changes (creatures, settings, modules)? Off = look only,bool|1',
            'key' => 'Secret key (made on the Claude connector page),hidden|',
        ],
    ];
}

function claudeconnector_install(): bool
{
    module_addhook('superuser');
    return true;
}

function claudeconnector_uninstall(): bool
{
    return true;
}

function claudeconnector_url(): string
{
    $base = trim((string) getsetting('serverurl', ''));
    if ($base === '') {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $base = ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/';
    }
    return rtrim($base, '/') . '/mcp.php?key=' . get_module_setting('key');
}

function claudeconnector_dohook(string $hookname, array $args): array
{
    global $session;
    if ($hookname === 'superuser' && ($session['user']['superuser'] & SU_MEGAUSER)) {
        addnav('Game updates');
        addnav('Claude connector', 'runmodule.php?module=claudeconnector');
    }
    return $args;
}

function claudeconnector_run(): void
{
    SuAccess::check(SU_MEGAUSER);
    $self = 'runmodule.php?module=claudeconnector';
    $op = (string) httpget('op');

    if ($op === 'on' || $op === 'newkey') {
        set_module_setting('key', bin2hex(random_bytes(24)));
        set_module_setting('enabled', 1);
        \Lotgd\GameLog::log('Claude connector: ' . ($op === 'on' ? 'switched on' : 'new key made'), 'claude');
    } elseif ($op === 'off') {
        set_module_setting('enabled', 0);
        set_module_setting('key', '');
        \Lotgd\GameLog::log('Claude connector: switched off', 'claude');
    } elseif ($op === 'writes') {
        set_module_setting('allowwrites', get_module_setting('allowwrites') ? 0 : 1);
    }

    page_header('Claude connector');
    SuperuserNav::render();
    addnav('Game updates');
    Nav::pinLast('Game updates');
    addnav('Claude connector');
    $on = (bool) get_module_setting('enabled') && strlen((string) get_module_setting('key')) >= 32;
    $writes = (bool) get_module_setting('allowwrites');

    rawoutput('<div class="claudeconnector">');
    output("`bClaude connector`b`n`n");
    output("This lets Claude look after the game for you from any chat: creatures, game and module settings, modules, players, logs and petitions. Every change it makes is written to the game log under \"claude\".`n`n");
    if ($on) {
        $url = htmlspecialchars(claudeconnector_url(), ENT_QUOTES);
        output("`@The connector is on.`0 Its address:`n");
        rawoutput('<input class="claudeconnector__url" type="text" readonly value="' . $url . '" onclick="this.select()"> '
            . '<button type="button" class="button" onclick="var i=this.previousElementSibling;i.select();navigator.clipboard&&navigator.clipboard.writeText(i.value);this.textContent=\'Copied\'">Copy</button>');
        output("`n`nTo add it: in Claude, open Settings, then Connectors, choose \"Add custom connector\", give it a name (e.g. the game's name) and paste the address. Leave the OAuth fields empty.`n`n");
        output("`\$Keep the address secret`0: anyone with it can do what Claude can do here. If it gets out, make a new key; the old address stops working at once.`n`n");
        output("Changes allowed: %s`n", $writes ? '`@yes`0' : '`^no, look only`0');
        addnav('New key', "$self&op=newkey");
        addnav($writes ? 'Look only' : 'Allow changes', "$self&op=writes");
        addnav('Switch off', "$self&op=off");
    } else {
        output("`^The connector is off.`0 Switching it on makes a secret address for Claude.`n");
        addnav('Switch on', "$self&op=on");
    }
    rawoutput('</div>');
    page_footer();
}
