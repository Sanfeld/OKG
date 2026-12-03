# OKG

**OKG** is a nuclear-themed game built on Legend of the Green Dragon
(NB-Core), forked from [Sanfeld/LoGD](https://github.com/Sanfeld/LoGD) on
3 December 2026. It runs beside LoGD on the same server, at
**https://okg.sanfeld.com**, with its own site, database, updater and
releases. Nothing done here reaches the LoGD server.

| | LoGD | OKG |
|---|---|---|
| Address | lotgd.sanfeld.com | okg.sanfeld.com |
| Folder | `C:\inetpub\lotgd` | `C:\inetpub\okg` |
| PHP | `C:\PHP\lotgd` | `C:\PHP\okg` |
| IIS site, app pool, port | LoGD, LoGD, 8443 | OKG, OKG, 8444 |
| Database | `lotgd` | `okg` |
| Updater task, releases | LoGD Updater, `lotgd-*.zip` | OKG Updater, `okg-*.zip` |

**Building the OKG server:** download this repository (Code → Download ZIP),
unzip it on the server and run, as Administrator:

```powershell
.\okg\New-OKGServer.ps1
```

It sets up the OKG site, copies the LoGD database **without the players**
(staff accounts stay), switches off about 75% of the modules (the ones not in
[`okg/modules-kept.txt`](okg/modules-kept.txt): the official core modules, the
game's own and what they need), and installs the OKG Updater. Cloudflare
already routes okg.sanfeld.com to 127.0.0.1:8444 through the LOTGD tunnel.
Switched-off modules stay installed: turn any back on in Manage Modules.

The rest of this README is LoGD's and applies to OKG too; the scripts
(`Setup-LoGD.ps1`, `updater\*`, `legacy-modules\*`) keep their names but
default to OKG's folders, port, database and repository.

---

# LOTGD: Legend of the Green Dragon, updated

> *2014: "This will be used for all Legend of the Green Dragon code. The project
> will be for updating all code to the latest and greatest. If it is all new
> code or just updated code is yet to be seen. Lets get this Repo started."*
>
> 2026: it turned out to be both. 🐉

This repository holds a complete, working Legend of the Green Dragon server,
the classic browser RPG from 2002. It is brought up to date and running at
**https://lotgd.sanfeld.com**:

* **Modern game engine:** the [NB-Core](https://github.com/NB-Core/lotgd)
  version of LoGD on PHP 8.4 and MariaDB 11.4.
* **Windows Server:** runs on IIS. Setup, hardening and maintenance are all
  scripted.
* **No open ports:** the game is published through a Cloudflare Tunnel. Nothing
  on the home network is reachable from outside.
* **Noir Dragon:** a new dark skin that also installs on a phone as an app.
* **614 old DragonPrime modules** from the original server, converted to run on
  PHP 8 and NB-Core.

---

## Contents

1. [How we updated](#how-we-updated)
2. [What changed](#what-changed)
3. [How we built the mobile app](#how-we-built-the-mobile-app)
4. [What's where](#whats-where)
5. [Updating the game](#updating-the-game)
6. [Installing](#installing)
7. [Known limits](#known-limits)
8. [License](#license)

---

## How we updated

### 1. Choosing the base

The original LoGD 1.1.x code does not run on modern PHP. Rather than patch it,
we started from **NB-Core**, a maintained fork of LoGD. NB-Core keeps the game
and its module system. Under the hood it adds a modern codebase: Composer,
Doctrine, Twig templates, typed APIs and PHP 8 support. Old modules can still
plug into it, which mattered for bringing the original server's modules back.

### 2. The server

The game runs on an existing Windows Server alongside other services, so it was
set up to stay out of their way:

```
Player ──HTTPS──▶ Cloudflare ──tunnel (outbound from the server)──▶ cloudflared
                                                                       │ HTTPS, loopback only
                                                                       ▼
                                               IIS  https://127.0.0.1:8443  (site "LoGD")
                                                 └─ PHP 8.4 FastCGI ─▶ MariaDB 127.0.0.1:3306
```

* **One script installs it all.** `Setup-LoGD.ps1` installs the IIS features,
  URL Rewrite, PHP and MariaDB, and checks each download against its published
  checksum. It then creates the database, the site, the app pool, the cron task
  and the Cloudflare tunnel service.
* **Nothing listens on the network.** IIS, PHP and MariaDB only answer on
  127.0.0.1, and cloudflared is the only way in. No ports are forwarded on the
  router.
* **Cloudflare provides the certificate.** The public HTTPS certificate comes
  from Cloudflare, so there is nothing to renew. The short hop from cloudflared
  to IIS uses a self-signed certificate and never leaves the machine.
* **The order is safe.** The game is installed and locked down before the tunnel
  goes live, so nobody else can reach the web installer first.

### 3. Hardening

* **Lock-down.** It removes the installer and makes the game code read-only for
  the web server. It also blocks every folder that should never be served:
  `src`, `vendor`, `config`, `data`, the module and library folders, dotfiles
  and more.
* **Its own account.** The game runs under its own app pool identity. NTFS
  permissions fence it off from the rest of the server's data.
* **Real visitor IPs.** Behind the tunnel every request looks like it comes from
  127.0.0.1. `support/cloudflare-real-ip.php` restores the real visitor IP from
  Cloudflare's header, and only does so when the request really came through
  the tunnel.
* **Security settings.** HSTS and trusted-proxy settings are turned on
  (`tools/Set-LoGDSecurity.ps1`), which also clears the game's own security
  recommendations.
* **Secrets stay on the server.** Generated passwords go to a private folder
  only Administrators can read. A `.gitignore` keeps them out of this repo.

### 4. Problems we hit along the way

| Problem | Cause | Fix |
|---|---|---|
| Pages took **1.86 s** to build | PHP's `open_basedir` is extremely slow on Windows: about 26× slower file checks | Removed it and fenced the game with NTFS permissions instead. Pages now take **0.28 s**. |
| Blocked pages answered "200 OK" | IIS error pages in *ExecuteURL* mode replace the status code | Error pages switched to *File* mode, so blocked paths now return a real 403 or 404 |
| Garbled output after edits | PowerShell 5.1 writes UTF-8 *with* a BOM | Every script writes files without a BOM |
| Tunnel connected but no site | The tunnel token belonged to another tunnel, and the service URL needed the `https://` form | Reinstalled the service with the right token and fixed the URL |
| "App cannot be installed" on the phone | An old skin cookie, so the page had no app manifest | Choose Noir Dragon once in the game's preferences |

---

## What changed

### In the game itself

Only eight NB-Core files are changed (and the old skins removed). All eight changes are small and marked in the
code:

* **`src/Lotgd/Entity/Account.php`:** old modules often store numbers in fields
  that NB-Core types as text. In PHP 8 that crashed with "Cannot assign int to
  property … of type string". Those values are now converted to text when the
  character is saved. This one line fixes the Old Man's games, the Dark Horse
  Tavern games and every other module that does this.
* **`src/Lotgd/Pvp.php`:** a character killed in PvP was marked dead but kept
  their hit points. Every page decides "alive" from hit points above 0, so on
  their next login the loser was brought back to life in the middle of their
  death: they skipped the Shades and got broken navigation. The loser's hit
  points now go to 0 as well.
* **`src/Lotgd/Redirect.php`:** redirects guessed `https` only on port 443.
  Behind the tunnel (port 8443) they pointed to `http://`, and the installed
  phone app left players on a "Whoops, your navigation is broken" page.
  Redirects now send only the path, so the browser keeps its https address.
* **`prefs.php`:** old modules that describe a preference as an array
  crashed the Preferences page in PHP 8. It now reads their description.
* **`src/Lotgd/Config/constants.php`:** the built-in default skin is
  Noir Dragon instead of Aurora, which was removed with the other old skins.
* **`modules/darkhorse.php`:** the old man in the Dark Horse Tavern offered to
  play even when no game module was active, because he counted the "Return"
  link as a game. He now only asks when a game is really there.
* **`creatures.php`:** the Creature Editor's list was a twelve-column table,
  unusable on a phone. Each creature is now a card (with Edit and Delete),
  the levels are buttons on the page, and the search box no longer pops up
  the phone's keyboard.
* **`src/Lotgd/Nav.php`:** menus sort naturally and ignoring capitals
  ("Level 2" before "Level 10"), and a menu can be pinned to the bottom
  (`Nav::pinLast()`), which Game updates uses.

Everything else is new and sits beside the game: the skin, the scripts, and the
compatibility layer for old modules.

### The old modules (`legacy-modules/`)

The original server's `modules` folder had 614 modules written for PHP 4 and 5
and LoGD 1.x. PHP 8 and NB-Core break almost all of them.

**How they were converted.** Fixer scripts walk every file with PHP's own
tokenizer, so text inside strings is never touched. The scripts are in
`tools/module-fixers/`.

| Problem in PHP 8 / NB-Core | Fix | Scale |
|---|---|---|
| `<?` short tags (code shown as text) | `<?php` | 96 files |
| `$string{0}` offsets | `$string[0]` | 50 places |
| `each()`, `ereg()`, `split()`, `mysql_*()` removed | re-created in `legacy_compat.php` | ~100 places |
| `"" + 1` is a fatal TypeError (PHP 7 gave 1) | operands pass through `legacy_num()` | 13,940 operands |
| NB-Core's typed API rejects old-style calls | null-safe `legacy_*` wrappers | 22,081 calls |
| Unquoted words (`$session[user]`, `case forest:`) are fatal | quoted, as PHP 7 did implicitly | ~6,640 places |
| `implode($array, ",")` argument order | swapped | 17 places |
| `TYPE=MyISAM`, Windows-1252 files, duplicate constants, old include paths | fixed | 360+ places |

About 30 more bugs were fixed by hand. They're noted per module in
`legacy-modules/MODULES.csv`.

**The compatibility layer** is `legacy-modules/modules/lib/legacy_compat.php`.
It loads before the game starts and does three things:

* re-creates the PHP functions that were removed;
* wraps NB-Core's typed API so the old calls still work;
* loads the game's helper libraries that old modules call without including
  them first.

A small helper module, `legacycompat`, turns PHP 8's new "undefined array key"
warnings from old modules back into notices, as PHP 7 treated them.

**How they were tested:** against a full test copy of the game.

* **Install:** 593 modules installed cleanly. 18 work but forget to report
  success. 3 need newer versions of other modules (see [Known limits](#known-limits)).
* **Play:** with all modules active at once, a script opened about 1,380 pages
  and none ended in a PHP error. It covered:
  * the main pages;
  * every module's own pages, two levels deep;
  * every random event, triggered on purpose.

**How they are installed:** `Install-LegacyModules.ps1` does the following, and
can undo it:

* backs up the existing modules folder;
* copies the modules in, leaving out the ones NB-Core ships newer versions of;
* hooks in the compatibility layer;
* sets MariaDB to the relaxed SQL mode the old modules expect.

The `legacy-modules` command-line tool installs and activates single modules
safely. It installs any required modules first, and refuses modules that would
run before the game has loaded.

---

## How we built the mobile app

### A web app, not an app-store app

LoGD is a server-driven game: every click is a page from the server. A native
Android app would just wrap the same pages and need its own updates. We built
a **Progressive Web App** instead. It is the game's own skin, made installable,
so every improvement reaches phones the moment the server has it.

The game offers it itself: the login page and the village show a "Play Green
Dragon as an app" card with an **Install** button in Chrome, Edge and Samsung
Internet, and the Share → Add to Home Screen steps on iPhones and iPads.
Players only need the address.

On Android (tested on a Pixel), Chrome offers **Install**. The game then opens
from a home-screen icon, full screen and without the browser bar, like any
other app.

### The pieces

All of it lives in `game/templates_twig/noir_dragon/`:

| Piece | File | What it does |
|---|---|---|
| App manifest | `assets/manifest.webmanifest` | Name, icon, colors and full-screen ("standalone") mode |
| Icons | `assets/icon-180/192/512.png` | Home-screen icon. The 512 px one is also *maskable*, so Android can shape it. |
| Service worker | `assets/sw.js` | Shows a friendly offline page when there's no connection. It deliberately caches nothing of the game, since a live game must never show stale pages. |
| Registration | `assets/pwa.js` | Registers the service worker for the whole site |
| Server headers | `assets/web.config` | Lets IIS serve `.webmanifest` and `.woff2` files, and allows the service worker to control the whole site (`Service-Worker-Allowed: /`) |
| Layout | `page.twig`, `assets/style.css` | The skin. On phones it adds the tab bar, the action buttons and the slide-in menus. |
| Phone controls | `assets/dock.js` | Action buttons and the Travel menu features (below) |

### Designed for thumbs

The desktop layout puts the game's menu in a left column and the character
stats in a right one. That doesn't fit a phone, so the phone version was
rebuilt step by step, using it and fixing what got in the way:

1. **Bottom tab bar:** Travel, Mail and Character sit where the thumb rests.
   Travel and Character slide in as panels.
2. **Action buttons.** Players found it tiring to open the Travel menu for every
   fight round. A second row of buttons now sits above the tab bar and changes
   with the page:
   * **Fights:** Fight · Run · ×5 · ×10 · All · Skills, plus a live HP bar that
     turns gold, then red.
   * **Forest:** Hunt · Slum · Thrill · Heal, and Dragon when it's time.
   * **Healer:** Heal all · Potions. **Bank:** Deposit · Withdraw. **Trainer:**
     Challenge.
   * **Shops:** Buy opens a list of the wares, with each item's stats and price.
   * **Village:** your pinned places.
   * **Land of the Shades** (when dead): Graveyard · Haunt · More · News.
   * **Any other page:** its own choices, More, and a way back.

   The buttons don't reimplement anything. `dock.js` reads the page's own menu
   and clicks the real links, so every module, translation and partial page
   update keeps working. A double tap can't fight two rounds by accident, and
   each tap gives a short vibration.
3. **Travel menu for 100+ places.** The village menu had 102 places, about six
   screens of scrolling. We built five options and compared them side by side:
   * folding sections;
   * two-column tiles;
   * a "Your places" list of pinned and recent places;
   * jump chips that scroll to a section;
   * a full-screen sheet.

   Folding cut the menu from about **5,400 px to 800 px**. Each player can switch
   these on and off under **Menu layout**, and the choice is saved per phone. The
   menu also gained a search box, and stars that pin places to the village
   buttons.
4. **Clear "can't do this".** The game shows some choices as plain text when you
   can't take them, such as a mercenary you can't afford. Those are now dimmed
   and say why. A page's own choices are never folded away.
5. **Swipe back that fits the game.** LoGD only accepts the links of the
   page on screen, so the phone's usual "back to the previous page" ended on
   an error. Now a swipe back closes an open menu, otherwise takes the page's
   own way back (Village, Forest, Back). In the village, the Shades or a
   fight it says "Swipe back again to leave the game". Taps open pages in
   place, so the back history never piles up. A spare history entry on top
   of each page catches the swipe.
6. **Readable admin pages:** wide tables such as the Module Manager scroll
   sideways instead of overlapping, and buttons inside tables are compact.

### How it was tested

Every change was tested on a test copy of the game in headless Chrome. The
browser was set to a phone-sized screen, 412 × 860 like a Pixel, with touch
input. Test scripts logged in and then:

* tapped through fights, the forest, shops, the bank and the healer;
* played the Dark Horse Tavern games and hired mercenaries;
* switched the menu layouts on and off;
* checked for JavaScript errors, and took screenshots to compare.

Several real bugs were found this way:

* **Lost spaces.** Place names lost their spaces ("Quitto the fields"), because
  menu links were flex containers. They are now plain blocks.
* **Game crashes.** The Dark Horse games crashed on the first bet. That is the
  `Account.php` fix above.
* **Missing function.** An old module crashed the village with an undefined
  function. The compatibility layer now loads those helper libraries up front.

---

## What's where

| Folder / file | What it is |
|---|---|
| [`SETUP.md`](SETUP.md) | Step-by-step install: setup script, web installer, tunnel, lock-down |
| `Setup-LoGD.ps1` | Installs IIS, PHP, MariaDB, the site, the cron task and cloudflared |
| `support/` | `cloudflare-real-ip.php`: the real player IP behind the tunnel |
| `game/` | The game (NB-Core) with the Noir Dragon skins and the six fixes, ready to deploy (dependencies included in `vendor/`) |
| `game/templates_twig/noir_dragon/` | The Noir Dragon skin and phone app |
| `game/templates_twig/*_dragon/` | Its seven colour versions (Crimson, Amethyst, Sandstone, Bloodmoon, Shadow, Frost, Ember), built by `tools/skin-variants/build.py` |
| [`legacy-modules/`](legacy-modules/README.md) | The 614 converted modules, `Install-LegacyModules.ps1` and the `legacy-modules` command-line tool |
| [`updater/`](updater/README.md) | The LoGD Updater: installs new releases when asked on the Game updates page |
| `game/modules/gameupdate.php` | The **Game updates** page in the Superuser Grotto |
| `game/modules/nuclearcreatures.php` | **Nuclear creatures**: 32 forest creatures (two per level 1–16) and 8 that turn up at any level |
| `game/modules/staysignedin.php` | **Stay signed in**: one-tap login on a remembered phone (characters still sleep in the fields) |
| `VERSION`, `CHANGELOG.md` | The version number and release notes; changing `VERSION` on `master` publishes a release |
| `tools/Set-LoGDSecurity.ps1` | Turns on HSTS and proxy trust |
| `tools/Install-PhpMyAdmin.ps1` | Optional: phpMyAdmin on `http://127.0.0.1:8081`, reachable only on the server itself |
| [`tools/module-fixers/`](tools/module-fixers/README.md) | The scripts that converted the old modules, for converting more |

## Updating the game

New versions are published as **GitHub releases** of this repository, with a
version number in `VERSION` and notes in [`CHANGELOG.md`](CHANGELOG.md). On
the server, the **Superuser Grotto** shows a Game updates card (and a Game
updates menu at the bottom of its menu) with **Check for updates** and, when a
new version is out, **Update to …**. One tap installs it:

* the files are checked against the release's checksum;
* the current version is kept so you can go back;
* the database is updated;
* meanwhile players see a Sanfeld maintenance page instead of an error, and
  are taken back to the game by themselves when it's done;
* the update is undone by itself if the game doesn't come back up.

Nightly updates are optional and start switched off.

The game can't change its own files, so a small Windows task, the
**LoGD Updater**, does the installing. The page only leaves it requests. See
[`updater/README.md`](updater/README.md) for how it works and the one-time
setup.

## Installing

1. **The game:** follow [`SETUP.md`](SETUP.md).
2. **The old modules:** follow [`legacy-modules/README.md`](legacy-modules/README.md).
3. **The skin:** Noir Dragon is the default. To install the app on a phone, open
   the game in Chrome and choose **Install**.

To update the skin on a running server, copy
`game/templates_twig/noir_dragon` over the server's copy and clear the Twig
cache in `data\cache\twig`.

**Never commit** `dbconnect.php`, `setup-secrets.txt` or anything from the
server's data folder: they hold the database passwords.

## Known limits

* **Modules that can't install:** `dwellings_antiplunder`, `dwellingstats` and
  `forestcrawlers` need newer versions of other modules than this collection
  has.
* **Untested branches:** an automated walk can't reach every rare branch of 600
  modules. Report a module error with the file and line from the error page.
* **NB-Core updates:** if NB-Core is updated, re-apply the eight changes in
  `Account.php`, `Pvp.php`, `Redirect.php`, `prefs.php`, `constants.php`,
  `darkhorse.php`, `creatures.php` and `src/Lotgd/Nav.php`, and remove the
  old skins again.

## License

Legend of the Green Dragon and NB-Core are licensed under
[Creative Commons BY-NC-SA 2.0](game/LICENSE.txt) (non-commercial, share alike),
and so are the changes in this repository. The old modules keep their authors'
own licenses, as stated in each module.
