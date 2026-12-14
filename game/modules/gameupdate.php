<?php

declare(strict_types=1);

/**
 * Game updates from GitHub releases (Sanfeld/OKG).
 *
 * The game cannot change its own files (they are read-only for the web
 * server after lock-down), so this module never installs anything itself.
 * It shows the status written by the "OKG Updater" Windows task and leaves
 * a small request file for it: check, update, rollback or the nightly
 * auto-update switch. The task (running as SYSTEM) downloads the release,
 * checks its SHA-256, keeps the old files, installs, runs the database
 * migrations, restarts the game and rolls back by itself if the game does
 * not answer afterwards.
 *
 * Folder: <data>\update (status.json written by the task, request-*.json by
 * this module). <data> is found from the game's prepend file, or set in
 * the module settings.
 */

use Lotgd\Nav;
use Lotgd\SuAccess;
use Lotgd\Nav\SuperuserNav;

function gameupdate_getmoduleinfo(): array
{
    return [
        'name' => 'Game updates (GitHub)',
        'category' => 'Administrative',
        'version' => '1.0',
        'author' => 'Sanfeld',
        'download' => '',
        'settings' => [
            'Game updates,title',
            'updatedir' => 'Updater folder (empty = <data>\\update next to the game),text|',
            'The updater itself is the "OKG Updater" Windows task; see updater\\README.md in the repository.,note',
        ],
    ];
}

function gameupdate_install(): bool
{
    module_addhook('superuser');
    return true;
}

function gameupdate_uninstall(): bool
{
    return true;
}

/** The folder shared with the Windows task. */
function gameupdate_dir(): string
{
    $dir = trim((string) get_module_setting('updatedir'));
    if ($dir === '') {
        $prepend = (string) ini_get('auto_prepend_file');
        $base = $prepend !== '' ? dirname($prepend) : dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'data';
        $dir = $base . DIRECTORY_SEPARATOR . 'update';
    }
    return rtrim($dir, '\\/');
}

/** status.json from the task, or null when the task has not run yet. */
function gameupdate_status(): ?array
{
    $file = gameupdate_dir() . DIRECTORY_SEPARATOR . 'status.json';
    if (!is_file($file)) {
        return null;
    }
    $raw = (string) @file_get_contents($file);
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw); // PowerShell may write a BOM
    $data = json_decode((string) $raw, true);
    return is_array($data) ? $data : null;
}

/** Leaves a request for the task; it picks it up within a minute. */
function gameupdate_request(string $action, array $extra = []): bool
{
    global $session;
    $dir = gameupdate_dir();
    if (!is_dir($dir)) {
        return false;
    }
    $request = ['action' => $action, 'by' => (string) $session['user']['login'], 'at' => gmdate('c')] + $extra;
    // One file per request, so quick clicks never overwrite each other.
    $name = 'request-' . sprintf('%.4f', microtime(true)) . '-' . bin2hex(random_bytes(3));
    $tmp = $dir . DIRECTORY_SEPARATOR . $name . '.tmp';
    if (@file_put_contents($tmp, json_encode($request)) === false) {
        return false;
    }
    return @rename($tmp, $dir . DIRECTORY_SEPARATOR . $name . '.json');
}

function gameupdate_previous_label(array $status): string
{
    $prev = (string) ($status['previous'] ?? '');
    return $prev !== '' ? 'version ' . $prev : 'the previous version';
}

function gameupdate_h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function gameupdate_dohook(string $hookname, array $args): array
{
    global $session;
    if ($hookname === 'superuser' && ($session['user']['superuser'] & SU_MEGAUSER)) {
        // Its own menu, always at the bottom of the Grotto menu, and the same
        // buttons in a card on the Grotto page (one tap away on a phone).
        $status = gameupdate_status();
        $self = 'runmodule.php?module=gameupdate';
        addnav('Game updates');
        Nav::pinLast('Game updates');
        $buttons = [];
        $line = 'Installed: <b>' . gameupdate_h(($status['current'] ?? '') !== '' ? $status['current'] : 'unknown') . '</b>';
        if ($status === null) {
            $line = 'The OKG Updater has not reported in yet.';
        } elseif (!empty($status['state'])) {
            $line .= ' · <b>Working:</b> ' . gameupdate_h($status['state']);
        } elseif (!empty($status['available'])) {
            $line .= ' · <b>' . gameupdate_h($status['latest']) . ' is available</b>';
            addnav('Update to ' . $status['latest'], $self . '&op=update');
            $buttons[] = ['Update to ' . $status['latest'], $self . '&op=update', ''];
        } elseif (gameupdate_stale($status) !== '') {
            $line .= ' · <b>the updater is not running</b>';
        } else {
            $line .= ' · up to date';
        }
        addnav('Check for updates', $self . '&op=check');
        addnav('Game updates page', $self);
        $buttons[] = ['Check for updates', $self . '&op=check', 'gameupdate-quiet'];
        $buttons[] = ['Details', $self, 'gameupdate-quiet'];
        rawoutput('<div class="gameupdate-card">'
            . '<div class="gameupdate-title">Game updates</div>'
            . '<div class="gameupdate-line">' . $line . '</div>'
            . '<div class="gameupdate-buttons">');
        foreach ($buttons as [$text, $link, $class]) {
            rawoutput('<a class="button ' . $class . '" href="'
                . gameupdate_h(appendcount($link)) . '">' . gameupdate_h($text) . '</a>');
        }
        rawoutput('</div></div>');
    }
    return $args;
}

function gameupdate_run(): void
{
    SuAccess::check(SU_MEGAUSER);
    $op = (string) httpget('op');
    $self = 'runmodule.php?module=gameupdate';

    page_header('Game updates');
    SuperuserNav::render();
    addnav('Game updates');
    Nav::pinLast('Game updates');
    addnav('Refresh', $self);

    $status = gameupdate_status();
    $dir = gameupdate_dir();

    // ---- actions -------------------------------------------------------
    $message = '';
    if ($op === 'check' || $op === 'auto' || $op === 'doupdate' || $op === 'dorollback') {
        $map = ['check' => 'check', 'auto' => 'auto', 'doupdate' => 'update', 'dorollback' => 'rollback'];
        $extra = $op === 'auto' ? ['on' => httpget('on') === '1'] : [];
        if ($op === 'doupdate') {
            $extra['version'] = (string) ($status['latest'] ?? '');
        }
        if (gameupdate_request($map[$op], $extra)) {
            $message = match ($op) {
                'check' => 'Checking GitHub for a new version. This page shows the answer within a minute: press Refresh.',
                'auto' => httpget('on') === '1' ? 'Nightly updates are being switched on.' : 'Nightly updates are being switched off.',
                'doupdate' => 'The update has been handed to the updater. It starts within a minute; the game is down for about a minute while it installs. Press Refresh to follow it.',
                'dorollback' => 'Going back to the previous version. It starts within a minute; press Refresh to follow it.',
            };
        } else {
            $message = 'Could not leave the request in ' . $dir . '. Is the OKG Updater installed?';
        }
    }

    if ($op === 'update' && $status && !empty($status['available'])) {
        output("`c`b`^Update the game to %s?`b`c`n", $status['latest']);
        rawoutput('<div class="nd-card" style="max-width:640px;margin:0 auto 1rem">');
        rawoutput('<p>The updater downloads version <b>' . gameupdate_h($status['latest']) . '</b> from GitHub, checks it, keeps the current files so it can go back, installs it, updates the database and restarts the game. Players see the game unavailable for about a minute.</p>');
        if (!empty($status['notes'])) {
            rawoutput('<p><b>What\'s new</b></p><pre style="white-space:pre-wrap;font-size:.9rem">' . gameupdate_h($status['notes']) . '</pre>');
        }
        rawoutput('</div>');
        addnav('Confirm');
        addnav('Yes, update now', $self . '&op=doupdate');
        addnav('No, go back', $self);
        page_footer();
        return;
    }
    if ($op === 'rollback' && $status && !empty($status['canRollback'])) {
        output("`c`b`^Go back to %s?`b`c`n", gameupdate_previous_label($status));
        output('The game files are put back as they were before the last update, and the game restarts. Database changes made by that update are not undone (they are compatible with the older version in normal releases).`n`n');
        addnav('Confirm');
        addnav('Yes, go back', $self . '&op=dorollback');
        addnav('No', $self);
        page_footer();
        return;
    }

    // ---- status page ---------------------------------------------------
    if ($message !== '') {
        rawoutput('<div class="alert alert-info" role="status">' . gameupdate_h($message) . '</div>');
    }

    if ($status === null) {
        output('`$The OKG Updater has not reported in yet.`0`n`n');
        rawoutput('<p>It is a Windows task on the server that does the installing (the game itself cannot change its own files). Install it once on the server, in PowerShell as Administrator:</p>');
        rawoutput('<pre>C:\\Install\\LoGD\\updater\\Install-LoGDUpdater.ps1</pre>');
        rawoutput('<p>Expected folder: <code>' . gameupdate_h($dir) . '</code></p>');
        page_footer();
        return;
    }

    $rows = [
        'Installed version' => ($status['current'] ?? '') !== '' ? $status['current'] : 'unknown (installed by hand)',
        'Latest on GitHub' => ($status['latest'] ?? '') !== '' ? $status['latest'] : 'not checked yet',
        'Last checked' => $status['checkedAt'] ?? '',
        'Nightly updates (3–5)' => !empty($status['auto']) ? 'On' : 'Off',
        'Last update' => $status['lastResult'] ?? '',
        'Updater last seen' => $status['updaterSeen'] ?? '',
    ];
    rawoutput('<table class="table" style="max-width:720px"><tbody>');
    foreach ($rows as $k => $v) {
        rawoutput('<tr><th style="width:40%">' . gameupdate_h($k) . '</th><td>' . gameupdate_h($v) . '</td></tr>');
    }
    rawoutput('</tbody></table>');

    $stale = gameupdate_stale($status);
    if ($stale !== '') {
        rawoutput('<div class="alert alert-danger" role="alert"><b>The OKG Updater is not running.</b> It was last seen ' . gameupdate_h($stale)
            . ', and it normally runs every minute, so checks and updates do nothing and the versions above may be out of date.'
            . ' On the server, open Task Scheduler, find the task <b>OKG Updater</b>: if it says Running, right-click and End it; then right-click and Run it.'
            . ' If it is Disabled, Enable it first; if it is missing, run Install-LoGDUpdater.ps1 again as administrator.</div>');
    }
    if (!empty($status['state'])) {
        rawoutput('<div class="alert alert-warning" role="status"><b>Working:</b> ' . gameupdate_h($status['state']) . '</div>');
    } elseif (!empty($status['error'])) {
        rawoutput('<div class="alert alert-danger" role="alert">' . gameupdate_h($status['error']) . '</div>');
    }

    if (!empty($status['available']) && empty($status['state'])) {
        output("`n`^Version `@%s`^ is available.`0`n", $status['latest']);
        if (!empty($status['notes'])) {
            rawoutput('<pre style="white-space:pre-wrap;font-size:.9rem;max-width:720px">' . gameupdate_h($status['notes']) . '</pre>');
        }
        addnav('Update to ' . $status['latest'], $self . '&op=update');
    } elseif (empty($status['state']) && $stale === '') {
        output("`n`@The game is up to date.`0`n");
    }

    if (!empty($status['history']) && is_array($status['history'])) {
        rawoutput('<p style="margin-top:1rem"><b>History</b></p><ul>');
        foreach (array_slice($status['history'], 0, 10) as $line) {
            rawoutput('<li>' . gameupdate_h($line) . '</li>');
        }
        rawoutput('</ul>');
    }

    addnav('Game updates');
    addnav('Check for updates', $self . '&op=check');
    if (!empty($status['auto'])) {
        addnav('Turn nightly updates off', $self . '&op=auto&on=0');
    } else {
        addnav('Turn nightly updates on', $self . '&op=auto&on=1');
    }
    if (!empty($status['canRollback']) && empty($status['state'])) {
        addnav('Go back to ' . gameupdate_previous_label($status), $self . '&op=rollback');
    }

    page_footer();
}

/** When the updater has not been seen for over 10 minutes: when it was last seen, else ''. */
function gameupdate_stale(?array $status): string
{
    $seen = (string) ($status['updaterSeen'] ?? '');
    if ($seen === '') {
        return '';
    }
    // Seconds since 1970 when the updater writes them (2026.12.69 on); before that, its local time.
    $t = !empty($status['updaterSeenUnix']) ? (int) $status['updaterSeenUnix'] : strtotime($seen);
    return ($t !== false && time() - $t > 600) ? $seen : '';
}
