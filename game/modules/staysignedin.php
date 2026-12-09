<?php

declare(strict_types=1);

/**
 * Stay signed in: remember a phone (or browser) so the player doesn't type a
 * name and password every time.
 *
 * Nothing about sleeping in the fields changes: a player who times out or
 * quits is still logged out and can be attacked. This only skips typing.
 *
 * How it works:
 *  - The login form gets a "Stay signed in on this device" box (ticked by
 *    itself in the installed app). Logging in with it ticked gives the
 *    device a random token in an HttpOnly cookie, "selector:validator".
 *    Only a SHA-256 of the validator is stored, as a module pref of the
 *    account named "dev_<selector>".
 *  - On the login page, a valid cookie becomes a one-time login grant
 *    (Lotgd\Security\ValidationLogin, the same single-use, five-minute,
 *    this-browser-only grant the e-mail links use) behind a "Continue as
 *    <name>" button. In the installed app the button presses itself, unless
 *    the player just quit, or it already tried a moment ago.
 *  - Each use replaces the token with a new one, and the device's 60 days
 *    start again. A stolen old cookie is then worthless.
 *  - Preferences -> Signed-in devices lists them, to forget one or all.
 */

use Lotgd\Cookies;
use Lotgd\MySQL\Database;
use Lotgd\Http;
use Lotgd\Nav;
use Lotgd\Security\ValidationLogin;
use Lotgd\ServerFunctions;
use Lotgd\Util\ScriptName;

const STAYSIGNEDIN_COOKIE = 'lotgd_remember';
/** Set for a few minutes after quitting, so the app doesn't sign straight back in. */
const STAYSIGNEDIN_HOLD = 'lotgd_rm_hold';

function staysignedin_getmoduleinfo(): array
{
    return [
        'name' => 'Stay signed in',
        'version' => '1.0',
        'author' => 'Sanfeld',
        'category' => 'Administrative',
        'download' => '',
        'allowanonymous' => true,
        'override_forced_nav' => true,
        'settings' => [
            'Stay signed in,title',
            'days' => 'Days a device stays signed in without being used,range,7,365,1|60',
            'allowsu' => 'Allow it for staff accounts (superusers)?,bool|1',
            'autoapp' => 'In the installed app, continue automatically?,bool|1',
            'trace' => 'Note iPhone and iPad logins in the game log (category iphone-login) to find login problems?,bool|1',
        ],
        'prefs' => [
            'Stay signed in,title',
            'count' => 'Devices remembered,viewonly|0',
        ],
    ];
}

function staysignedin_install(): bool
{
    module_addhook('index');
    module_addhook('index-login');
    module_addhook('player-login');
    module_addhook('player-logout');
    module_addhook('header-prefs');
    return true;
}

function staysignedin_uninstall(): bool
{
    return true;
}

/* ------------------------------------------------------------------------ */

function staysignedin_h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

/** The cookie, split into selector and validator, or null. */
function staysignedin_cookie(): ?array
{
    $raw = Cookies::get(STAYSIGNEDIN_COOKIE);
    if ($raw === null || !preg_match('/^([a-f0-9]{16}):([a-f0-9]{64})$/', $raw, $m)) {
        return null;
    }
    return ['sel' => $m[1], 'val' => $m[2]];
}

/** Looks a selector up: [acctid, record] or null. Removes it if it has run out. */
function staysignedin_find(string $sel): ?array
{
    $sql = "SELECT userid, value FROM " . Database::prefix('module_userprefs')
        . " WHERE modulename='staysignedin' AND setting='dev_" . $sel . "'";
    $result = Database::query($sql);
    $row = Database::fetchAssoc($result);
    if (!$row) {
        return null;
    }
    $rec = json_decode((string) $row['value'], true);
    $acctid = (int) $row['userid'];
    if (!is_array($rec) || (int) ($rec['exp'] ?? 0) < time()) {
        clear_module_pref('dev_' . $sel, 'staysignedin', $acctid);
        return null;
    }
    return [$acctid, $rec];
}

/** A short name for the device, from its browser. */
function staysignedin_devicename(): string
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $os = 'Device';
    foreach (['Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows', 'Macintosh' => 'Mac', 'Linux' => 'Linux'] as $needle => $name) {
        if (stripos($ua, $needle) !== false) {
            $os = $name;
            break;
        }
    }
    $browser = '';
    foreach (['Edg/' => 'Edge', 'SamsungBrowser' => 'Samsung Internet', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari'] as $needle => $name) {
        if (stripos($ua, $needle) !== false) {
            $browser = $name;
            break;
        }
    }
    return trim($os . ($browser !== '' ? ', ' . $browser : ''));
}

/** Remembers this device for the account and sets the cookie. */
function staysignedin_remember(int $acctid, string $name = ''): void
{
    $sel = bin2hex(random_bytes(8));
    $val = bin2hex(random_bytes(32));
    $days = max(1, (int) get_module_setting('days', 'staysignedin'));
    $exp = time() + $days * 86400;
    $rec = [
        'h' => hash('sha256', $val),
        'exp' => $exp,
        'name' => $name !== '' ? $name : staysignedin_devicename(),
        'used' => date('Y-m-d H:i'),
    ];
    set_module_pref('dev_' . $sel, (string) json_encode($rec), 'staysignedin', $acctid);
    Cookies::set(STAYSIGNEDIN_COOKIE, $sel . ':' . $val, $exp, ServerFunctions::isSecureConnection());
    staysignedin_recount($acctid);
}

/** Forgets a device (and the cookie, if it's this one). */
function staysignedin_forget(int $acctid, string $sel): void
{
    clear_module_pref('dev_' . $sel, 'staysignedin', $acctid);
    $c = staysignedin_cookie();
    if ($c !== null && $c['sel'] === $sel) {
        Cookies::delete(STAYSIGNEDIN_COOKIE);
    }
    staysignedin_recount($acctid);
}

/** All remembered devices of an account: selector => record. Removes the expired. */
function staysignedin_devices(int $acctid): array
{
    $sql = "SELECT setting, value FROM " . Database::prefix('module_userprefs')
        . " WHERE modulename='staysignedin' AND userid=" . $acctid . " AND setting LIKE 'dev\\_%'";
    $result = Database::query($sql);
    $list = [];
    while ($row = Database::fetchAssoc($result)) {
        $sel = substr((string) $row['setting'], 4);
        $rec = json_decode((string) $row['value'], true);
        if (!is_array($rec) || (int) ($rec['exp'] ?? 0) < time()) {
            clear_module_pref((string) $row['setting'], 'staysignedin', $acctid);
            continue;
        }
        $list[$sel] = $rec;
    }
    return $list;
}

function staysignedin_recount(int $acctid): void
{
    $sql = "SELECT COUNT(*) AS n FROM " . Database::prefix('module_userprefs')
        . " WHERE modulename='staysignedin' AND userid=" . $acctid . " AND setting LIKE 'dev\\_%'";
    $row = Database::fetchAssoc(Database::query($sql));
    set_module_pref('count', (int) ($row['n'] ?? 0), 'staysignedin', $acctid);
}

/** May this account use it? */
function staysignedin_allowed(array $acct): bool
{
    if ((int) ($acct['locked'] ?? 0) !== 0) {
        return false;
    }
    if ((int) ($acct['superuser'] ?? 0) !== 0 && !get_module_setting('allowsu', 'staysignedin')) {
        return false;
    }
    return true;
}

/* ------------------------------------------------------------------------ */

/**
 * iPhone and iPad login trace: what the login page and the login saw, in the
 * game log (category iphone-login). One line per step, no passwords, no
 * cookie values -- only whether they came back. A home-screen app has no
 * "Safari/" in its user agent.
 */
function staysignedin_trace(string $what): void
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (!get_module_setting('trace', 'staysignedin') || !preg_match('/iPhone|iPad|iPod/', $ua)) {
        return;
    }
    $ios = preg_match('/OS (\d+)[_.](\d+)/', $ua, $m) ? "iOS {$m[1]}.{$m[2]}" : 'iOS';
    $where = str_contains($ua, 'Safari/') ? (preg_match('/CriOS|FxiOS|EdgiOS/', $ua) ? 'other browser' : 'Safari') : 'home-screen app';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $line = sprintf(
        '%s | %s, %s, %s | session cookie: %s | remember cookie: %s',
        $what,
        $ios,
        $where,
        $host,
        isset($_COOKIE[session_name()]) ? 'yes' : 'no',
        isset($_COOKIE[STAYSIGNEDIN_COOKIE]) ? 'yes' : 'no'
    );
    gamelog($line, 'iphone-login');
}

function staysignedin_dohook(string $hookname, array $args): array
{
    global $session;

    switch ($hookname) {
        case 'index':
            staysignedin_trace('login page shown');
            // The login page: turn a valid cookie into a one-tap login.
            $c = staysignedin_cookie();
            if ($c === null) {
                break;
            }
            $found = staysignedin_find($c['sel']);
            if ($found === null || !hash_equals((string) $found[1]['h'], hash('sha256', $c['val']))) {
                // Unknown, expired or an old (already replaced) token: drop it.
                Cookies::delete(STAYSIGNEDIN_COOKIE);
                break;
            }
            [$acctid] = $found;
            $row = Database::fetchAssoc(Database::query("SELECT acctid, login, name, locked, superuser FROM " . Database::prefix('accounts') . " WHERE acctid=" . $acctid));
            if (!$row || !staysignedin_allowed($row)) {
                staysignedin_forget($acctid, $c['sel']);
                break;
            }
            $token = ValidationLogin::grant($acctid, (string) $row['login']);
            $session['staysignedin'] = ['sel' => $c['sel'], 'acctid' => $acctid];
            $auto = get_module_setting('autoapp') && Cookies::get(STAYSIGNEDIN_HOLD) === null;
            $name = full_sanitize((string) $row['name']);
            rawoutput('<div class="staysignedin-card" data-auto="' . ($auto ? '1' : '0') . '">'
                . '<div class="staysignedin-hello">Welcome back</div>'
                . ValidationLogin::button((string) $row['login'], $token, 'Continue as ' . $name)
                . '<a class="staysignedin-other" href="runmodule.php?module=staysignedin&op=forgetthis">Not you? Forget this device</a>'
                . '</div>');
            rawoutput("<script>(function(){var card=document.currentScript.previousElementSibling;"
                . "var form=card&&card.querySelector('form');if(!form)return;"
                . "var top=card.closest('[data-lotgd-region=content]');if(top){top.insertBefore(card,top.firstChild);}"
                . "var app=window.matchMedia('(display-mode: standalone)').matches||window.navigator.standalone===true;"
                . "var last=0;try{last=+sessionStorage.getItem('staysignedin-auto')||0;}catch(e){}"
                . "if(card.dataset.auto==='1'&&app&&Date.now()-last>60000){"
                . "try{sessionStorage.setItem('staysignedin-auto',String(Date.now()));}catch(e){}"
                . "card.classList.add('is-auto');form.submit();}})();</script>");
            break;

        case 'index-login':
            // A "stay signed in" box in the login form; ticked in the app.
            rawoutput("<script>(function(){var f=document.querySelector(\"form[action='login.php'] input[name='password']\");"
                . "f=f&&f.form;if(!f||f.querySelector('[name=staysignedin]'))return;"
                . "var app=window.matchMedia('(display-mode: standalone)').matches||window.navigator.standalone===true;"
                . "var l=document.createElement('label');l.className='staysignedin-box';"
                . "l.innerHTML='<input type=\"checkbox\" name=\"staysignedin\" value=\"1\"'+(app?' checked':'')+'> Stay signed in on this device';"
                . "var b=f.querySelector('[type=submit],button');if(b&&b.parentNode){b.parentNode.insertBefore(l,b);}else{f.appendChild(l);}})();</script>");
            break;

        case 'player-login':
            staysignedin_trace('logged in as ' . (string) ($session['user']['login'] ?? '?') . (Http::post('staysignedin') === '1' ? ' (stay signed in ticked)' : ''));
            $acctid = (int) ($session['user']['acctid'] ?? 0);
            $used = $session['staysignedin'] ?? null;
            unset($session['staysignedin']);
            if ($acctid <= 0) {
                break;
            }
            if (is_array($used) && (int) $used['acctid'] === $acctid) {
                // Signed in with the token: replace it, keep the device's name.
                $old = staysignedin_find((string) $used['sel']);
                $name = $old !== null ? (string) ($old[1]['name'] ?? '') : '';
                clear_module_pref('dev_' . $used['sel'], 'staysignedin', $acctid);
                if (staysignedin_allowed($session['user'])) {
                    staysignedin_remember($acctid, $name);
                }
                Cookies::delete(STAYSIGNEDIN_HOLD);
            } elseif (Http::post('staysignedin') === '1' && staysignedin_allowed($session['user'])) {
                // A fresh login with the box ticked. Replace this device's
                // old token, if it had one.
                $c = staysignedin_cookie();
                if ($c !== null) {
                    $f = staysignedin_find($c['sel']);
                    if ($f !== null && $f[0] === $acctid) {
                        clear_module_pref('dev_' . $c['sel'], 'staysignedin', $acctid);
                    }
                }
                staysignedin_remember($acctid);
                Cookies::delete(STAYSIGNEDIN_HOLD);
            }
            break;

        case 'player-logout':
            // Quit to the fields: don't let the app sign straight back in.
            if (staysignedin_cookie() !== null) {
                Cookies::set(STAYSIGNEDIN_HOLD, '1', time() + 600, ServerFunctions::isSecureConnection());
            }
            break;

        case 'header-prefs':
            addnav('Account');
            addnav('Signed-in devices', 'runmodule.php?module=staysignedin&op=list');
            break;
    }
    return $args;
}

/* ------------------------------------------------------------------------ */

function staysignedin_run(): void
{
    global $session;
    $op = (string) httpget('op');
    $loggedin = !empty($session['user']['loggedin']) && !empty($session['loggedin']);

    if ($op === 'forgetthis') {
        // From the login page, not signed in: forget the device in this browser.
        $c = staysignedin_cookie();
        if ($c !== null) {
            $found = staysignedin_find($c['sel']);
            if ($found !== null && hash_equals((string) $found[1]['h'], hash('sha256', $c['val']))) {
                staysignedin_forget($found[0], $c['sel']);
            }
        }
        Cookies::delete(STAYSIGNEDIN_COOKIE);
        Cookies::delete(STAYSIGNEDIN_HOLD);
        $session['message'] = '`@This device has been forgotten.`0';
        header('Location: home.php');
        exit();
    }

    if (!$loggedin) {
        header('Location: home.php');
        exit();
    }

    $acctid = (int) $session['user']['acctid'];
    $self = 'runmodule.php?module=staysignedin&op=list';
    if ($op === 'forget' || $op === 'forgetall') {
        if (!\Lotgd\Security\Csrf::matches('staysignedin', Http::post('csrf'))) {
            $op = 'list';
        } elseif ($op === 'forgetall') {
            foreach (array_keys(staysignedin_devices($acctid)) as $sel) {
                staysignedin_forget($acctid, $sel);
            }
        } else {
            $sel = (string) Http::post('sel');
            if (preg_match('/^[a-f0-9]{16}$/', $sel)) {
                staysignedin_forget($acctid, $sel);
            }
        }
    }

    page_header('Signed-in devices');
    output("`@These devices sign you in with one tap, without your password. Forget any you don't use or don't recognise.`0`n`n");
    output("`7Being signed in on a device doesn't keep your character awake: after a while without playing, or when you quit, you still sleep in the fields.`0`n`n");
    $devices = staysignedin_devices($acctid);
    $here = staysignedin_cookie();
    $csrf = \Lotgd\Security\Csrf::token('staysignedin');
    if (!$devices) {
        output("`7No devices are remembered. Tick `&Stay signed in on this device`7 when you log in to add one.`0");
    } else {
        rawoutput('<div class="staysignedin-list">');
        foreach ($devices as $sel => $d) {
            $thisone = $here !== null && $here['sel'] === $sel;
            rawoutput('<div class="staysignedin-device"><div><b>' . staysignedin_h((string) ($d['name'] ?? 'Device')) . '</b>'
                . ($thisone ? ' <span class="staysignedin-this">this device</span>' : '')
                . '<br><small>Last used ' . staysignedin_h((string) ($d['used'] ?? '?'))
                . ' · until ' . staysignedin_h(date('Y-m-d', (int) $d['exp'])) . '</small></div>'
                . '<form method="post" action="' . staysignedin_h(appendcount('runmodule.php?module=staysignedin&op=forget')) . '">'
                . '<input type="hidden" name="csrf" value="' . staysignedin_h($csrf) . '">'
                . '<input type="hidden" name="sel" value="' . staysignedin_h($sel) . '">'
                . '<input type="submit" class="button" value="Forget"></form></div>');
        }
        rawoutput('</div><form method="post" action="' . staysignedin_h(appendcount('runmodule.php?module=staysignedin&op=forgetall')) . '">'
            . '<input type="hidden" name="csrf" value="' . staysignedin_h($csrf) . '">'
            . '<input type="submit" class="button" value="Forget all devices"></form>');
        addnav('', 'runmodule.php?module=staysignedin&op=forget');
        addnav('', 'runmodule.php?module=staysignedin&op=forgetall');
    }
    addnav('Return');
    addnav('Back to Preferences', 'prefs.php');
    addnav('Refresh', $self);
    page_footer();
}
