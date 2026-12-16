/*
 * Noir Dragon: action dock for phones.
 *
 * Reads the page's own menu (and, in shops, the list of wares) and shows the
 * main actions as big buttons just above the tab bar, so the Travel menu is
 * only needed for going somewhere new.
 *
 *   Fight     Fight · Run · ×5 · ×10 · All · Skills      (+ hit points)
 *   Forest    Hunt · Slum · Thrill · Heal · Dragon       (+ hit points)
 *   Village   your pinned places (★ in the Travel menu), or Forest · Healer · Bank · Inn, and Places
 *   Healer    Heal all · Potions · Forest · Village       (+ hit points)
 *   Shops     Buy (the wares, with their stats) · Village
 *   Bank      Deposit · Withdraw · Deposit all · More · Village
 *   Trainer   Challenge · Question · Village
 *   Elsewhere up to three of the page's own actions, More, and the way back
 *
 * Every button clicks the real menu link, so the game behaves exactly as on a
 * normal click. Admin pages get no dock.
 *
 * The Travel menu also gets a search box, and on village pages a star on each
 * place to pin it to the dock (stored on this phone only).
 *
 * Under it, row 3 is the player's choice (gear button, or the Travel menu's
 * "Bottom menu"), kept on the phone:
 *   A  Do, go, home   fixed places (Simpevarp, O1, Biltema, ...) and More
 *   B  Your places    the places this phone opens most, then A's, and More
 *   C  Tabs           the Travel menu's sections; a tab fills row 2 with its places
 * Above it, row 1 appears when there is something to do now: the Waste
 * department's boxes after an O1 win, or a waiting Revenge.
 *
 * On phones, a swipe back closes an open menu, takes the page's way back, or
 * (after "Swipe back again to leave the game") closes the app.
 */
(function () {
    'use strict';

    var ICONS = {
        fight: '<path d="M4 20 14.5 9.5M14 4h6v6l-9.5 9.5-2-2L18 8M7 13l4 4M3 21l2.5-2.5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>',
        run: '<path d="M13 4.5a1.5 1.5 0 1 0 0 .01M8 21l3-6 3 2v5M6 12l3-4 4 1 3 4 3 1M11 15l-1-5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>',
        skills: '<path d="m12 3 2.1 5.4L20 9l-4.5 3.8L17 19l-5-3.2L7 19l1.5-6.2L4 9l5.9-.6L12 3Z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>',
        hunt: '<path d="M12 3c3 4 5 6.5 5 10a5 5 0 0 1-10 0c0-3.5 2-6 5-10Zm0 18v-5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>',
        heal: '<path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10Z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M12 9.5v5M9.5 12h5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>',
        dragon: '<path d="M4 15c3-1 4-4 4-7 2 1 3 3 3 5 1-2 3-3 5-3-1 1-1 3 0 4 1.5 1.5 4 1 4 1-1 3-4 5-8 5-4 0-6-2-8-5Z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>',
        village: '<path d="M4 20V10l5-4 5 4v10M14 20v-7l3-2.5 3 2.5v7M3 20h18M8 20v-4h2v4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>',
        forest: '<circle cx="12" cy="12" r="1.6" fill="currentColor"/><path d="M16.8 20.2A9.5 9.5 0 0 1 7.3 20.2L10.4 14.8A3.2 3.2 0 0 0 13.6 14.8Z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M2.5 12.0A9.5 9.5 0 0 1 7.2 3.8L10.4 9.2A3.2 3.2 0 0 0 8.8 12.0Z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M16.8 3.8A9.5 9.5 0 0 1 21.5 12.0L15.2 12.0A3.2 3.2 0 0 0 13.6 9.2Z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>',
        back: '<path d="M10 6 4 12l6 6M4.5 12H20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>',
        more: '<path d="M5 12h.01M12 12h.01M19 12h.01" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>',
        bag: '<path d="M5 8h14l-1 12H6L5 8Zm4 0V6a3 3 0 0 1 6 0v2" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>',
        coin: '<circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M12 7.5v9M14.5 9.5c-.5-1-1.5-1.3-2.5-1.3-1.4 0-2.5.7-2.5 1.8 0 2.6 5 1.4 5 4 0 1.1-1.1 1.8-2.5 1.8-1.1 0-2.1-.4-2.6-1.4" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/>',
        places: '<circle cx="11" cy="11" r="6" fill="none" stroke="currentColor" stroke-width="1.7"/><path d="m20 20-4.5-4.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>',
        gear: '<circle cx="12" cy="12" r="3" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M12 3v2.5M12 18.5V21M3 12h2.5M18.5 12H21M5.6 5.6l1.8 1.8M16.6 16.6l1.8 1.8M5.6 18.4l1.8-1.8M16.6 7.4l1.8-1.8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>',
        pin: '<path d="m12 3 2.1 5.4L20 9l-4.5 3.8L17 19l-5-3.2L7 19l1.5-6.2L4 9l5.9-.6L12 3Z" fill="currentColor" stroke="currentColor" stroke-width="1.2" stroke-linejoin="round"/>'
    };

    /* Admin and editor pages keep the plain menu. */
    var ADMIN = /^(superuser|user|modules|configuration|creatures|mounts|companions|weaponeditor|armoreditor|bans|rawsql|debug|gamelog|logviewer|translatortool|translatorlounge|untranslated|referers|paylog|donators|viewpetition|titleedit|moderate|globaluserfunctions|diagnostics|masters|motd|badword|stats|payment|source|installer)\.php$/;
    var PIN_KEY = 'nd-pins-v1';
    var busyTimer = null;

    /* ---------------------------------------------------------------- */
    /* Reading the page                                                  */
    /* ---------------------------------------------------------------- */

    function navRoot() {
        return document.querySelector('#leftSidebar [data-lotgd-region="nav"]') ||
            document.querySelector('[data-lotgd-region="nav"]');
    }

    function parse(href) {
        if (!href || href.charAt(0) === '#' || /^(javascript|mailto):/i.test(href)) { return null; }
        try {
            var url = new URL(href, window.location.href);
            if (url.origin !== window.location.origin) { return null; }
            url.searchParams.delete('c'); /* the game's per-click counter */
            return { page: url.pathname.split('/').pop().toLowerCase(), q: url.searchParams, key: url.pathname.split('/').pop().toLowerCase() + '?' + url.searchParams.toString() };
        } catch (e) {
            return null;
        }
    }

    function text(el) {
        return (el.textContent || '').replace(/\s+/g, ' ').trim();
    }

    /* "(V) Return to Degolburg" -> "Return to Degolburg" */
    function clean(label) {
        return label.replace(/^\(\W?.\W?\)\s*/, '').replace(/^[\s•·*\-]+/, '').trim();
    }

    /* Walks the menu in order, so each link knows the heading it sits under. */
    function readNav(root) {
        var items = [];
        var heading = '';
        root.querySelectorAll('.navhead, .nd-sec__title, a[href]').forEach(function (el) {
            if (el.classList.contains('navhead') || el.classList.contains('nd-sec__title')) { heading = text(el); return; }
            if (el.closest('.nd-recent')) { return; }
            var info = parse(el.getAttribute('href'));
            if (info) { items.push({ a: el, page: info.page, q: info.q, key: info.key, heading: heading, label: clean(text(el)) }); }
        });
        return items;
    }

    function here() {
        var info = parse(window.location.pathname + window.location.search) || { page: 'index.php', q: new URLSearchParams() };
        return info;
    }

    function samePlace(it, cur) {
        if (it.page !== cur.page) { return false; }
        if (it.page === 'runmodule.php') { return it.q.get('module') === cur.q.get('module'); }
        return true;
    }

    function isLogout(it) {
        return it.q.get('op') === 'logout' || /^log ?out$/i.test(it.label);
    }

    function isStaff(it) {
        return /superuser|grotto/i.test(it.heading) || /^superuser\b|\bsuperuser entry\b|grotto/i.test(it.label);
    }

    function isBack(it) {
        if ((it.page === 'village.php' || it.page === 'forest.php' || it.page === 'shades.php' || it.page === 'graveyard.php') && !it.q.get('op')) { return true; }
        return /^(return|back|leave|exit|go back|forget it|head back)\b/i.test(it.label);
    }

    function backButton(it) {
        var plain = !it.q.get('op');
        if (it.page === 'village.php' && plain) { return { it: it, label: 'Simpevarp', icon: 'village', kind: 'back' }; }
        if (it.page === 'forest.php' && plain) { return { it: it, label: 'O1', icon: 'forest', kind: 'back' }; }
        if (it.page === 'news.php') { return { it: it, label: 'News', icon: 'back', kind: 'back' }; }
        if (it.page === 'graveyard.php' && plain) { return { it: it, label: 'Clab', icon: 'back', kind: 'back' }; }
        if (it.page === 'shades.php' && plain) { return { it: it, label: 'Clab', icon: 'back', kind: 'back' }; }
        return { it: it, label: 'Back', icon: 'back', kind: 'back' };
    }

    /* Up to two ways out, village first, never the same place twice. */
    function backs(items, cur) {
        var out = [];
        var seen = {};
        items.filter(isBack).sort(function (x, y) {
            return (x.page === 'village.php' ? 0 : 1) - (y.page === 'village.php' ? 0 : 1);
        }).forEach(function (it) {
            var id = it.page + (it.q.get('op') ? '?' + it.q.get('op') : '');
            if (out.length >= 2 || seen[id] || it.key === cur.key || isLogout(it)) { return; }
            var b = backButton(it);
            if (out.some(function (o) { return o.label === b.label; })) { return; }
            seen[id] = true;
            out.push(b);
        });
        return out;
    }

    function find(items, test) {
        for (var i = 0; i < items.length; i++) { if (test(items[i])) { return items[i]; } }
        return null;
    }

    function byHref(items, page, op) {
        return find(items, function (it) { return it.page === page && (op === undefined ? true : (it.q.get('op') || '') === op); });
    }

    /* The header row of a wares table: "Damage", "Cost", ... */
    function columnNames(row) {
        var table = row.closest('table');
        var head = table ? (table.querySelector('thead tr') || table.querySelector('tr.trhead') || table.querySelector('tr')) : null;
        if (!head || head === row || head.querySelector('a[href]')) { return []; }
        return Array.prototype.slice.call(head.children).map(text);
    }

    /* Wares listed in the page itself, e.g. the weapon and armour tables. */
    function contentWares(cur) {
        var content = document.querySelector('[data-lotgd-region="content"]');
        if (!content) { return []; }
        var wares = [];
        content.querySelectorAll('a[href]').forEach(function (a) {
            var info = parse(a.getAttribute('href'));
            if (!info || !samePlace(info, cur) || !/^(buy|purchase|examine|browse|hire)$/.test(info.q.get('op') || '')) { return; }
            var row = a.closest('tr');
            var detail = '';
            if (row) {
                var names = columnNames(row);
                detail = Array.prototype.slice.call(row.children).map(function (td, i) {
                    if (td.contains(a) || !text(td)) { return ''; }
                    return names[i] ? names[i] + ' ' + text(td) : text(td);
                }).filter(Boolean).join(' · ');
            }
            wares.push({ a: a, label: clean(text(a)), detail: detail, heading: '' });
        });
        return wares;
    }

    /* ---------------------------------------------------------------- */
    /* Plans: which buttons a page gets                                  */
    /* ---------------------------------------------------------------- */

    function fightPlan(items) {
        var plan = { fight: null, run: null, auto: {}, extra: [] };
        items.forEach(function (it) {
            var op = it.q.get('op');
            if (op === 'fight') {
                if (it.q.has('skill') || it.q.has('newtarget')) { plan.extra.push(it); }
                else if (it.q.has('auto')) { plan.auto[it.q.get('auto')] = it; }
                else if (!plan.fight) { plan.fight = it; }
            } else if (op === 'run' && !plan.run) {
                plan.run = it;
            }
        });
        if (!plan.fight || (it_is_forestmod(plan.fight))) { return null; }
        var buttons = [{ it: plan.fight, label: plan.fight.label || 'Fight', icon: 'fight', kind: 'primary' }];
        if (plan.run) { buttons.push({ it: plan.run, label: plan.run.label || 'Run', icon: 'run', kind: 'quiet' }); }
        if (plan.auto.five) { buttons.push({ it: plan.auto.five, label: '×5', kind: 'auto' }); }
        if (plan.auto.ten) { buttons.push({ it: plan.auto.ten, label: '×10', kind: 'auto' }); }
        if (plan.auto.full) { buttons.push({ it: plan.auto.full, label: 'All', kind: 'auto' }); }
        if (plan.extra.length) {
            var targets = plan.extra.some(function (it) { return it.q.has('newtarget'); });
            var skills = plan.extra.some(function (it) { return it.q.has('skill'); });
            buttons.push({ sheet: plan.extra, label: skills ? 'Skills' : 'Targets', title: skills && targets ? 'Skills & targets' : (skills ? 'Skills' : 'Targets'), icon: 'skills', kind: 'quiet' });
        }
        return { mode: 'fight', hp: true, buttons: buttons };
    }

    function it_is_forestmod(it) {
        return it.page === 'runmodule.php' && it.q.get('module') === 'forestmod';
    }

    function forestPlan(items) {
        var buttons = [];
        var huntPages = { 'forest.php': 1, 'graveyard.php': 1 };
        var names = { slum: 'Slum', thrill: 'Thrill', suicide: 'Suicidal' };
        items.forEach(function (it) {
            var op = it.q.get('op');
            var type = it.q.get('type');
            if ((huntPages[it.page] && op === 'search') || (it_is_forestmod(it) && op === 'fight')) {
                var base = it.page === 'graveyard.php' ? 'Torment' : 'Hunt';
                buttons.push({ it: it, label: type ? (names[type] || type) : base, icon: type ? null : 'hunt', kind: type ? 'quiet' : 'primary', order: type ? 2 : 1 });
            } else if (it.page === 'forest.php' && op === 'dragon') {
                buttons.push({ it: it, label: 'O3', icon: 'dragon', kind: 'gold', order: 4 });
            } else if (it.page === 'healer.php' && !op) {
                buttons.push({ it: it, label: 'First aid', icon: 'heal', kind: 'heal', order: 3 });
            }
        });
        if (!buttons.some(function (b) { return b.kind === 'primary'; })) { return null; }
        buttons.sort(function (x, y) { return x.order - y.order; });
        return { mode: 'forest', hp: true, buttons: buttons.slice(0, 5) };
    }

    function healerPlan(items, cur) {
        if (cur.page !== 'healer.php') { return null; }
        var potions = items.filter(function (it) { return it.page === 'healer.php' && it.q.get('op') === 'buy'; });
        var buttons = [];
        var all = find(potions, function (it) { return it.q.get('pct') === '100'; });
        if (all) { buttons.push({ it: all, label: 'Heal all', icon: 'heal', kind: 'primary' }); }
        var rest = potions.filter(function (it) { return it !== all; });
        if (rest.length) { buttons.push({ sheet: rest, label: 'Potions', title: 'Potions', icon: 'bag', kind: 'quiet' }); }
        /* Anything else the healer offers (modules add some) goes in More. */
        var other = items.filter(function (it) { return samePlace(it, cur) && potions.indexOf(it) < 0 && !isBack(it) && !isStaff(it); });
        if (other.length) { buttons.push({ sheet: other, label: 'More', title: 'More', icon: 'more', kind: 'quiet' }); }
        return { mode: 'healer', hp: true, buttons: buttons.concat(backs(items, cur)) };
    }

    function shopPlan(items, cur) {
        var wares = contentWares(cur);
        if (!wares.length) { return null; }
        var shopName = { 'weapons.php': 'Biltema', 'armor.php': 'PPE Room' }[cur.page] || 'Wares';
        var buttons = [{ sheet: wares, label: 'Buy', title: shopName, icon: 'bag', kind: 'primary' }];
        var local = items.filter(function (it) { return samePlace(it, cur) && !isBack(it) && !isStaff(it); });
        buttons = buttons.concat(localButtons(local, 2));
        return { mode: 'shop', buttons: buttons.concat(backs(items, cur)) };
    }

    function bankPlan(items, cur) {
        if (cur.page !== 'bank.php' || cur.q.get('op')) { return null; }
        var dep = byHref(items, 'bank.php', 'deposit');
        var wit = byHref(items, 'bank.php', 'withdraw');
        if (!dep && !wit) { return null; }
        var buttons = [];
        if (dep) { buttons.push({ it: dep, label: 'Deposit', icon: 'coin', kind: 'primary' }); }
        if (wit) { buttons.push({ it: wit, label: 'Withdraw', kind: 'action' }); }
        var all = find(items, function (it) { return it.page === 'runmodule.php' && it.q.get('module') === 'bankmod' && it.q.get('op') === 'instant'; });
        if (all) { buttons.push({ it: all, label: 'Deposit all', kind: 'action' }); }
        var used = [dep, wit, all];
        var more = items.filter(function (it) { return used.indexOf(it) < 0 && !isBack(it) && it.heading && !isStaff(it); });
        if (more.length) { buttons.push({ sheet: more, label: 'More', title: 'Waste Fund', icon: 'more', kind: 'quiet' }); }
        return { mode: 'bank', buttons: buttons.concat(backs(items, cur)) };
    }

    function trainPlan(items, cur) {
        if (cur.page !== 'train.php') { return null; }
        var challenge = find(items, function (it) { return it.page === 'train.php' && it.q.get('op') === 'challenge' && !it.q.has('victory') && !isStaff(it); });
        var question = byHref(items, 'train.php', 'question');
        if (!challenge && !question) { return null; }
        var buttons = [];
        if (challenge) { buttons.push({ it: challenge, label: 'Challenge', icon: 'fight', kind: 'primary' }); }
        if (question) { buttons.push({ it: question, label: 'Question', kind: 'action' }); }
        return { mode: 'train', hp: true, buttons: buttons.concat(backs(items, cur)) };
    }

    /* The Land of the Shades, where dead characters wait for a new day. */
    function shadesPlan(items, cur) {
        if (cur.page !== 'shades.php') { return null; }
        var buttons = [];
        var grave = byHref(items, 'graveyard.php', '');
        if (grave) { buttons.push({ it: grave, label: 'Clab', icon: 'fight', kind: 'primary' }); }
        var haunt = find(items, function (it) { return /haunt/i.test(it.label); });
        if (haunt) { buttons.push({ it: haunt, label: 'Haunt', kind: 'action' }); }
        var more = items.filter(function (it) {
            return it !== grave && it !== haunt && it.page !== 'news.php' && !isLogout(it) && !isStaff(it) &&
                !/^(other|forums?)$/i.test(it.heading) && !/^https?:/i.test(it.a.getAttribute('href'));
        });
        if (more.length) { buttons.push({ sheet: more, label: 'More', title: 'Clab', icon: 'more', kind: 'quiet' }); }
        var news = byHref(items, 'news.php');
        if (news) { buttons.push(backButton(news)); }
        return { mode: 'shades', buttons: buttons };
    }

    function loadPins() {
        try { return JSON.parse(window.localStorage.getItem(PIN_KEY) || '[]'); } catch (e) { return []; }
    }

    function savePins(pins) {
        try { window.localStorage.setItem(PIN_KEY, JSON.stringify(pins)); } catch (e) { /* private mode */ }
    }

    function villagePlan(items, cur) {
        if (cur.page !== 'village.php' || cur.q.get('op')) { return null; }
        var buttons = [];
        var pins = loadPins();
        pins.forEach(function (key) {
            var it = find(items, function (x) { return x.key === key; });
            if (it && buttons.length < 4) { buttons.push({ it: it, label: it.label, kind: 'action' }); }
        });
        if (!buttons.length) {
            var forest = byHref(items, 'forest.php', '');
            if (forest) { buttons.push({ it: forest, label: 'O1', icon: 'forest', kind: 'primary' }); }
            [['healer.php', 'Health', 'heal'], ['bank.php', 'Fund', 'coin'], ['inn.php', 'Inn', null], ['weapons.php', 'Biltema', null]].forEach(function (d) {
                var it = byHref(items, d[0]);
                if (it && buttons.length < 4) { buttons.push({ it: it, label: d[1], icon: d[2], kind: 'action' }); }
            });
        }
        buttons.push({ places: true, label: 'Places', icon: 'places', kind: 'quiet' });
        return { mode: 'village', buttons: buttons };
    }

    function localButtons(local, max) {
        var out = [];
        var n = local.length > max ? max - 1 : max;
        local.slice(0, n).forEach(function (it, i) {
            out.push({ it: it, label: it.label, kind: i === 0 && local.length === 1 ? 'primary-soft' : 'action', wrap: true }); /* several choices (an HSE special's answers): none looks like the right one */
        });
        if (local.length > n) { out.push({ sheet: local, label: 'More', title: 'Actions', icon: 'more', kind: 'quiet' }); }
        return out;
    }

    function genericPlan(items, cur) {
        var local = items.filter(function (it) { return samePlace(it, cur) && !isBack(it) && !isStaff(it); });
        if (!local.length) {
            /* Nothing of the page's own: use its action sections instead (the inn's "Things to do"). */
            local = items.filter(function (it) {
                return !isBack(it) && !isStaff(it) && !isLogout(it) && it.heading && !/^(navigation|travel|other|info|the fields|city gates)$/i.test(it.heading);
            });
        }
        if (!local.length) {
            /* Only ways out (through the O1 scanner, say): those, and the full menu. */
            var out = backs(items, cur);
            if (!out.length) { return null; }
            return { mode: 'page', buttons: out.concat([{ places: true, label: 'Places', icon: 'places', kind: 'quiet' }]) };
        }
        /* Up to 4 choices all show (the 4 wash spots at the O1 scanner): hiding
           half of a choice behind More left players stuck. More beyond that. */
        return { mode: 'page', buttons: localButtons(local, local.length <= 4 ? 4 : 3).concat(backs(items, cur)) };
    }

    /* Staff pages: no actions here (they have too many), just the ways out and the full menu. */
    function adminPlan(items, cur) {
        var grotto = find(items, function (it) { return it.page === 'superuser.php' && !it.q.get('op'); });
        var village = find(items, function (it) { return it.page === 'village.php' && !it.q.get('op'); });
        var buttons = [];
        if (grotto && cur.page !== 'superuser.php') { buttons.push({ it: grotto, label: 'Grotto', icon: 'back', kind: 'back' }); }
        if (village) { buttons.push({ it: village, label: 'Simpevarp', icon: 'village', kind: 'back' }); }
        buttons.push({ places: true, label: 'Menu', icon: 'places', kind: 'quiet' });
        return { mode: 'admin', buttons: buttons };
    }

    /* OKG: after an O1 win the piece goes in one of the Waste department's boxes; they get their own row above Hunt and Heal. */
    var BOXES = {
        free: { label: 'Free', note: 'Recycle' },
        dfa: { label: 'DFA', note: 'Decon' },
        sma: { label: 'SMA', note: 'Tape ends' },
        mla: { label: 'MLA', note: 'Extra PPE' }
    };

    function sortRow(items) {
        var out = [];
        items.forEach(function (it) {
            if (it.page !== 'runmodule.php' || it.q.get('module') !== 'okgplant' || it.q.get('op') !== 'sort') { return; }
            var box = it.q.get('box');
            if (!BOXES[box] || out.some(function (o) { return o.box === box; })) { return; }
            out.push({ it: it, box: box, label: BOXES[box].label, note: BOXES[box].note, right: /right box/i.test(it.label), title: it.label });
        });
        return out.length ? out : null;
    }

    /* Row 1 also carries a waiting Revenge (the revenge module's link in the village). */
    /* A live duel challenge waits in the header's grants slot: row 1 answers it. */
    function challengeRow() {
        var out = [];
        document.querySelectorAll('[data-lotgd-slot="grants"] a[href]').forEach(function (a) {
            var info = parse(a.getAttribute('href'));
            if (!info || info.page !== 'encounter.php' || here().page === 'encounter.php') { return; }
            var who = text(a).replace(/\s*challenges you.*$/i, '');
            out.push({ it: { a: a, key: info.key }, box: 'duel', label: '\u2694 Duel challenge', note: who ? who + ' \u2013 tap to answer' : 'Tap to answer', title: text(a) });
        });
        return out.length ? out.slice(0, 1) : null;
    }

    function nowRow(items) {
        var duel = challengeRow();
        if (duel) { return duel; }
        var boxes = sortRow(items);
        if (boxes) { return boxes; }
        var out = [];
        var rev = find(items, function (it) { return it.page === 'runmodule.php' && it.q.get('module') === 'revenge' && it.q.get('op') === 'strike'; });
        if (rev) {
            var who = rev.label.replace(/^revenge on\s*/i, '');
            out.push({ it: rev, box: 'revenge', label: 'Revenge', note: who, title: rev.label });
        }
        /* HR asking about the one job change (okgjobs, in the village). */
        var ask = find(items, function (it) { return it.page === 'runmodule.php' && it.q.get('module') === 'okgjobs' && it.q.get('from') === 'ask'; });
        if (!ask) {
            var a = document.querySelector('.okgjobs-ask a[href*="from=ask"]');
            var info = a ? parse(a.getAttribute('href')) : null;
            if (info) { ask = { a: a, key: info.key }; }
        }
        if (ask) {
            out.push({ it: ask, box: 'job', label: 'Change job?', note: 'HR asks: once only', title: 'Change job (once)' });
        }
        return out.length ? out : null;
    }

    /* ---------------------------------------------------------------- */
    /* Row 3: the player's choice of bottom menu                         */
    /* ---------------------------------------------------------------- */

    var STYLE_KEY = 'nd-dockstyle-v1';
    var COUNT_KEY = 'nd-placecount-v1';
    var TAB_KEY = 'nd-tab-v1';
    var STYLES = [
        ['a', 'Do, go, home', 'Fixed places at the bottom: Simpevarp, O1, Biltema, the PPE Room... whichever the row above does not have, and More.'],
        ['b', 'Your places', 'The bottom row learns the places you use most and keeps them one tap away.'],
        ['c', 'Tabs', 'The bottom row holds the Travel menu\'s sections as tabs; a tab opens its places above it.']
    ];
    /* Short names for the bottom row. */
    var PLACE_NAMES = {
        'village.php': ['Simpevarp', 'village'], 'forest.php': ['O1', 'forest'], 'weapons.php': ['Biltema', null],
        'armor.php': ['PPE Room', null], 'inn.php': ['Matrum', null], 'bank.php': ['Fund', 'coin'],
        'healer.php': ['Health', 'heal'], 'train.php': ['Trainer', null], 'news.php': ['News', null],
        'gypsy.php': ['Gypsy', null], 'list.php': ['Who\'s here', null], 'hof.php': ['Hall of Fame', null]
    };
    var HOME_ORDER = ['village.php', 'forest.php', 'weapons.php', 'armor.php', 'inn.php', 'bank.php', 'healer.php', 'train.php', 'news.php'];
    var activeTab = null;
    var tabHref = null;
    var countedHref = null;

    function dockStyle() {
        var v = store(STYLE_KEY, 'a');
        return v === 'b' || v === 'c' ? v : 'a';
    }

    /* A plain place link (no action), keyed the same however the menu spells it. */
    function placeKey(it) {
        if (it.page === 'runmodule.php') { return it.q.get('module') && Array.from(it.q.keys()).length === 1 ? 'runmodule.php?module=' + it.q.get('module') : null; }
        return Array.from(it.q.keys()).length ? null : it.page;
    }

    /* Style B learns from the pages you open. */
    function countVisit() {
        if (countedHref === window.location.href) { return; }
        countedHref = window.location.href;
        var key = placeKey(here());
        if (!key || ADMIN.test(here().page) || /^(village|forest|index|home|login|newday|badnav)\.php$/.test(key)) { return; }
        var counts = store(COUNT_KEY, {});
        counts[key] = (counts[key] || 0) + 1;
        keep(COUNT_KEY, counts);
    }

    function placeButton(it) {
        var known = PLACE_NAMES[it.page] && it.page !== 'runmodule.php' ? PLACE_NAMES[it.page] : null;
        return { it: it, label: known ? known[0] : it.label, icon: known ? known[1] : null, kind: 'home' };
    }

    function homeRow(items, plan, cur, style, now) {
        if (!plan || plan.mode === 'fight' || plan.mode === 'duel' || plan.mode === 'admin') { return null; }
        var used = {};
        plan.buttons.forEach(function (b) { if (b.it) { used[b.it.key] = true; } });
        (now || []).forEach(function (b) { if (b.it) { used[b.it.key] = true; } });
        var curKey = placeKey(cur);
        var out = [];
        function take(it) {
            if (!it || used[it.key] || out.length >= 3 || isStaff(it) || isLogout(it)) { return; }
            var k = placeKey(it);
            if (!k || k === curKey) { return; }
            used[it.key] = true;
            out.push(placeButton(it));
        }
        if (style === 'c') {
            /* Tabs: the menu's sections that hold something the rows above do not. */
            var names = [];
            items.forEach(function (it) {
                if (it.heading && !used[it.key] && !isStaff(it) && !isLogout(it) && names.indexOf(it.heading) < 0) { names.push(it.heading); }
            });
            if (activeTab && names.indexOf(activeTab) < 0) {
                /* the open tab's places are in row 2 now: keep its tab */
                names.unshift(activeTab);
            }
            if (names.length >= 2) {
                var tabs = names.slice(0, names.length > 4 ? 3 : 4).map(function (n) {
                    var label = /^navigation$/i.test(n) ? 'Go to' : n.replace(/^the\s+/i, '');
                    return { tab: n, label: label, kind: 'home' + (activeTab === n ? ' is-on' : '') };
                });
                if (names.length > 4) { tabs.push({ places: true, label: 'More', icon: 'places', kind: 'home' }); }
                return tabs;
            }
            /* Too few sections for tabs here (O1): the A buttons instead. */
        }
        if (style === 'b') {
            var counts = store(COUNT_KEY, {});
            items.filter(function (it) { return placeKey(it) && counts[placeKey(it)]; })
                .sort(function (x, y) { return counts[placeKey(y)] - counts[placeKey(x)]; })
                .forEach(take);
        }
        HOME_ORDER.forEach(function (page) { take(byHref(items, page, '')); });
        if (!out.length) { return null; }
        out.push({ places: true, label: 'More', icon: 'places', kind: 'home' });
        return out;
    }

    /* Style C: an open tab shows its section's places in row 2. */
    function tabPlan(items, name) {
        var links = items.filter(function (it) { return it.heading === name && !isStaff(it) && !isLogout(it); });
        if (!links.length) { return null; }
        var buttons = links.length > 4 ? links.slice(0, 3).map(placeButton) : links.map(placeButton);
        buttons.forEach(function (b) { b.kind = 'action'; b.wrap = true; });
        if (links.length > 4) { buttons.push({ sheet: links, label: 'More', title: name, icon: 'more', kind: 'quiet' }); }
        return { mode: 'tab', buttons: buttons };
    }

    function openStyleSheet() {
        var sheet = document.getElementById('ndSheet');
        if (!sheet || !window.bootstrap) { return; }
        sheet.querySelector('.offcanvas-title').textContent = 'Bottom menu';
        var body = sheet.querySelector('.nd-sheet__body');
        body.innerHTML = '';
        var current = dockStyle();
        STYLES.forEach(function (st) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'nd-sheet__item' + (st[0] === current ? ' is-on' : '');
            b.setAttribute('aria-pressed', st[0] === current ? 'true' : 'false');
            b.innerHTML = '<span class="nd-sheet__name"></span><span class="nd-sheet__detail"></span>';
            b.querySelector('.nd-sheet__name').textContent = (st[0] === current ? '\u2713 ' : '') + st[1];
            b.querySelector('.nd-sheet__detail').textContent = st[2];
            b.addEventListener('click', function () {
                keep(STYLE_KEY, st[0]);
                activeTab = null;
                offcanvas('ndSheet').hide();
                render();
            });
            body.appendChild(b);
        });
        offcanvas('ndSheet').show();
    }

    function renderHomeRow(dock, buttons) {
        var row = dock.querySelector('.nd-dock__row--home');
        if (!row) {
            row = document.createElement('div');
            row.className = 'nd-dock__row nd-dock__row--home';
            row.setAttribute('role', 'group');
            row.setAttribute('aria-label', 'Places');
            dock.appendChild(row);
        }
        row.innerHTML = '';
        row.hidden = !buttons;
        if (!buttons) { return; }
        buttons.concat([{ gear: true, label: 'Bottom menu', icon: 'gear', kind: 'gear' }]).forEach(function (b) {
            var el = document.createElement('button');
            el.type = 'button';
            el.className = 'nd-dock__btn nd-dock__btn--' + b.kind;
            el.innerHTML = icon(b.icon) + (b.gear ? '' : '<span></span>');
            if (!b.gear) { el.querySelector('span').textContent = b.label; }
            el.title = b.label;
            if (b.gear) { el.setAttribute('aria-label', 'Choose the bottom menu'); }
            el.addEventListener('click', function () {
                if (b.gear) { openStyleSheet(); }
                else if (b.tab) {
                    activeTab = activeTab === b.tab ? null : b.tab;
                    keep(TAB_KEY, activeTab);
                    render();
                }
                else if (b.places) { openPlaces(); }
                else { go(b.it); }
            });
            row.appendChild(el);
        });
    }

    function renderSortRow(dock, boxes) {
        var top = dock.querySelector('.nd-dock__row--sort');
        if (!top) {
            top = document.createElement('div');
            top.className = 'nd-dock__row nd-dock__row--sort';
            top.setAttribute('role', 'group');
            top.setAttribute('aria-label', 'Sort into a box');
            dock.insertBefore(top, dock.firstChild);
        }
        top.innerHTML = '';
        top.hidden = !boxes;
        if (!boxes) { return; }
        boxes.forEach(function (b) {
            var el = document.createElement('button');
            el.type = 'button';
            el.className = 'nd-dock__box nd-dock__box--' + b.box + (b.right ? ' is-right' : '');
            el.innerHTML = '<b></b><small></small>';
            el.querySelector('b').textContent = b.label;
            el.querySelector('small').textContent = b.right ? '\u2713 Right box' : b.note;
            el.title = b.title;
            el.addEventListener('click', function () { go(b.it); });
            top.appendChild(el);
        });
    }

    /* The duelling ground: the page's own buttons (forms and the duel's choices) as the dock. */
    function duelPlan(cur) {
        if (cur.page !== 'encounter.php') { return null; }
        var content = document.querySelector('[data-lotgd-region="content"]');
        if (!content) { return null; }
        var buttons = [];
        content.querySelectorAll('[data-lotgd-duel-choice]').forEach(function (el) {
            var choice = el.getAttribute('data-lotgd-duel-choice');
            var kinds = { attack: ['primary', 'fight'], guard: ['action', null], surrender: ['quiet', 'run'] };
            var k = kinds[choice] || ['action', null];
            buttons.push({ el: el, label: text(el) || choice, kind: k[0], icon: k[1] });
        });
        if (!buttons.length) {
            content.querySelectorAll('form[action*="op=answer"]').forEach(function (form) {
                var submit = form.querySelector('input[type="submit"], button[type="submit"], button:not([type])');
                if (!submit) { return; }
                var label = (submit.value || text(submit) || '').trim();
                var accept = /accept/i.test(label) || !!form.querySelector('input[name="answer"][value="accept"]');
                buttons.push({ el: submit, label: label || (accept ? 'Accept' : 'Decline'), kind: accept ? 'primary' : 'quiet', icon: accept ? 'fight' : 'back' });
            });
        }
        if (!buttons.length) { return null; }
        return { mode: 'duel', buttons: buttons };
    }

    function choosePlan(items) {
        var cur = here();
        var duel = duelPlan(cur);
        if (duel) { return duel; }
        var fight = fightPlan(items);
        if (fight) { return fight; }
        if (ADMIN.test(cur.page)) { return adminPlan(items, cur); }
        return forestPlan(items) || shadesPlan(items, cur) || healerPlan(items, cur) || villagePlan(items, cur) || bankPlan(items, cur) ||
            trainPlan(items, cur) || shopPlan(items, cur) || genericPlan(items, cur);
    }

    /* ---------------------------------------------------------------- */
    /* Drawing                                                           */
    /* ---------------------------------------------------------------- */

    function hitPoints() {
        var rows = document.querySelectorAll('[data-lotgd-region="stats"] tr');
        for (var i = 0; i < rows.length; i++) {
            var cells = rows[i].querySelectorAll('td');
            if (cells.length < 2 || !/hit\s*points|^hp$/i.test(text(cells[0]))) { continue; }
            var m = text(cells[1]).match(/(-?\d+)\D+?(\d+)/);
            if (m) { return { now: parseInt(m[1], 10), max: parseInt(m[2], 10) }; }
        }
        return null;
    }

    function icon(name) {
        return name ? '<svg viewBox="0 0 24 24" aria-hidden="true">' + ICONS[name] + '</svg>' : '';
    }

    function offcanvas(id) {
        var el = document.getElementById(id);
        return el && window.bootstrap ? window.bootstrap.Offcanvas.getOrCreateInstance(el) : null;
    }

    function openSheet(button) {
        var sheet = document.getElementById('ndSheet');
        if (!sheet || !window.bootstrap) { return; }
        sheet.querySelector('.offcanvas-title').textContent = button.title;
        var body = sheet.querySelector('.nd-sheet__body');
        body.innerHTML = '';
        var lastHeading = null;
        button.sheet.forEach(function (it) {
            if (it.heading && it.heading !== lastHeading) {
                var h = document.createElement('div');
                h.className = 'navhead';
                h.textContent = it.heading;
                body.appendChild(h);
                lastHeading = it.heading;
            }
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'nd-sheet__item';
            var name = document.createElement('span');
            name.className = 'nd-sheet__name';
            name.innerHTML = it.a.innerHTML; /* keeps the game's colours */
            b.appendChild(name);
            if (it.detail) {
                var d = document.createElement('span');
                d.className = 'nd-sheet__detail';
                d.textContent = it.detail;
                b.appendChild(d);
            }
            b.addEventListener('click', function () {
                offcanvas('ndSheet').hide();
                go(it);
            });
            body.appendChild(b);
        });
        offcanvas('ndSheet').show();
    }

    function openPlaces() {
        var travel = offcanvas('leftSidebar');
        if (!travel) { return; }
        travel.show();
        var input = document.querySelector('#leftSidebar .nd-navfilter input');
        if (input) { setTimeout(function () { input.focus(); }, 250); }
    }

    function go(it) {
        var dock = document.getElementById('ndDock');
        if (dock.classList.contains('is-busy')) { return; } /* no double rounds from a double tap */
        dock.classList.add('is-busy');
        clearTimeout(busyTimer);
        busyTimer = setTimeout(function () { dock.classList.remove('is-busy'); }, 4000);
        if (navigator.vibrate) { try { navigator.vibrate(8); } catch (e) { /* optional */ } }
        if (it.el) {
            /* A button of the page itself (a duel choice, Accept): the page does the rest. */
            if (it.el.hasAttribute('data-lotgd-duel-choice')) {
                clearTimeout(busyTimer);
                busyTimer = setTimeout(function () { dock.classList.remove('is-busy'); }, 1500);
            }
            it.el.click();
            return;
        }
        remember(it.a);
        it.a.click();
    }

    /* Desktop: staff pages list every category before the way out; move the Grotto and village links to the top. */
    function deskWayOut() {
        if (!ADMIN.test(here().page)) { return; }
        var nav = document.querySelector('nav.nd-nav [data-lotgd-region="nav"]');
        if (!nav) { return; }
        var link = Array.prototype.filter.call(nav.querySelectorAll('a.nav'), function (a) {
            var info = parse(a.getAttribute('href'));
            return info && !info.q.get('op') && (info.page === 'superuser.php' || info.page === 'village.php');
        })[0];
        if (!link) { return; }
        /* The navcollapse module wraps each section's links in a box; move the box with its heading. */
        var unit = link.closest('.modCollapse') || link;
        while (unit.parentNode && unit.parentNode !== nav) { unit = unit.parentNode; }
        var head = unit;
        while (head && !(head.nodeType === 1 && (head.classList.contains('navhead') || head.querySelector && head.querySelector(':scope > .navhead')))) { head = head.previousSibling; }
        var first = nav.firstElementChild;
        if (!head || head === first) { return; }
        var group = [head];
        for (var n = head.nextSibling; n && n !== unit.nextSibling; n = n.nextSibling) { group.push(n); }
        var anchor = first;
        group.forEach(function (node) { nav.insertBefore(node, anchor); });
    }

    function render() {
        deskWayOut();
        var dock = document.getElementById('ndDock');
        var root = navRoot();
        if (!dock || !root) { return; }
        clearTimeout(busyTimer);
        dock.classList.remove('is-busy');

        buildTravel();
        var items = readNav(root);
        var cur = here();
        countVisit();
        if (tabHref !== window.location.href) {
            /* A new page: style C reopens the last tab only on village pages. */
            tabHref = window.location.href;
            activeTab = null;
        }
        var style = dockStyle();
        var plan = choosePlan(items);
        var boxes = nowRow(items);
        if (!plan && boxes) { plan = { mode: 'sort', buttons: [] }; }
        var home = homeRow(items, plan, cur, style, boxes);
        if (home) {
            /* Row 3 has More: row 2 needs no Places button of its own. */
            plan.buttons = plan.buttons.filter(function (b) { return !b.places; });
            if (style === 'c') {
                if (activeTab === null && plan.mode === 'village') {
                    var saved = store(TAB_KEY, null);
                    if (home.some(function (t) { return t.tab === saved; })) { activeTab = saved; home = homeRow(items, plan, cur, style, boxes); }
                }
                var tp = activeTab ? tabPlan(items, activeTab) : null;
                if (tp) { tp.hp = plan.hp; plan = tp; } else { activeTab = null; }
            }
        }
        lastItems = items;
        lastMode = plan ? plan.mode : '';
        renderSortRow(dock, plan ? boxes : null);
        dock.classList.toggle('has-sort', !!(plan && boxes));
        renderHomeRow(dock, plan ? home : null);
        dock.classList.toggle('has-home', !!(plan && home));
        var row = dock.querySelector('.nd-dock__row:not(.nd-dock__row--sort):not(.nd-dock__row--home)');
        row.innerHTML = '';
        dock.hidden = !plan;
        document.body.classList.toggle('nd-has-dock', !!plan);
        document.body.classList.toggle('nd-has-sort', !!(plan && boxes));
        decorateTravel(items);
        if (watch) { watch.takeRecords(); }
        if (!plan) { return; }
        dock.setAttribute('data-mode', plan.mode);
        dock.setAttribute('aria-label', 'Actions');

        var shown = plan.buttons.slice(0, 6);
        row.hidden = !shown.length;
        row.setAttribute('data-count', String(shown.length));
        shown.forEach(function (b) {
            var el = document.createElement('button');
            el.type = 'button';
            el.className = 'nd-dock__btn nd-dock__btn--' + b.kind + (b.wrap || b.kind === 'action' || b.kind === 'primary-soft' || (!b.icon && b.label.length > 9) ? ' nd-dock__btn--wrap' : '');
            el.innerHTML = icon(b.icon) + '<span></span>';
            el.querySelector('span').textContent = b.label;
            el.title = b.label;
            el.addEventListener('click', function () {
                if (b.places) { openPlaces(); } else if (b.sheet) { openSheet(b); } else { go(b.el ? b : b.it); }
            });
            row.appendChild(el);
        });

        var hpBox = dock.querySelector('.nd-dock__hp');
        var hp = plan.hp ? hitPoints() : null;
        hpBox.hidden = !hp;
        if (hp) {
            var ratio = hp.max > 0 ? Math.max(0, Math.min(1, hp.now / hp.max)) : 0;
            hpBox.querySelector('.nd-dock__hpbar span').style.width = (ratio * 100).toFixed(1) + '%';
            hpBox.setAttribute('data-level', ratio <= 0.25 ? 'low' : (ratio <= 0.5 ? 'mid' : 'ok'));
            hpBox.querySelector('.nd-dock__hptext').textContent = 'HP ' + hp.now + ' / ' + hp.max;
        }
        /* Room under the page for however tall the dock is now. */
        document.documentElement.style.setProperty('--nd-dock-h', dock.offsetHeight + 'px');
        if (watch) { watch.takeRecords(); }
    }

    /* ---------------------------------------------------------------- */
    /* Travel menu: search box and pins                                  */
    /* ---------------------------------------------------------------- */


    /*
     * Layout of the Travel menu on phones. Each part can be switched on its own:
     *   fold    sections fold up; tap a heading to open it (remembered)
     *   recent  your pinned and last visited places at the top
     *   chips   a row of section shortcuts under the search box
     *   grid    places as two columns of tiles
     *   full    the menu fills the screen and slides up from the bottom
     */
    var TRAVEL_KEY = 'nd-travel-v1';
    var OPEN_KEY = 'nd-open-v1';
    var RECENT_KEY = 'nd-recent-v1';
    var TRAVEL_DEFAULT = ['fold', 'grid'];

    function store(key, fallback) {
        try { var v = JSON.parse(window.localStorage.getItem(key)); return v === null ? fallback : v; } catch (e) { return fallback; }
    }

    function keep(key, value) {
        try { window.localStorage.setItem(key, JSON.stringify(value)); } catch (e) { /* private mode */ }
    }

    function travelOptions() {
        var opts = store(TRAVEL_KEY, TRAVEL_DEFAULT);
        return Array.isArray(opts) ? opts : TRAVEL_DEFAULT;
    }

    function linkHtml(a) {
        var copy = a.cloneNode(true);
        copy.querySelectorAll('.nd-pin').forEach(function (p) { p.remove(); });
        return copy.innerHTML.trim();
    }

    /* Remember a visited place for the Recent list. */
    function remember(a) {
        var info = parse(a.getAttribute('href'));
        if (!info || !a.closest('[data-lotgd-region="nav"]')) { return; }
        if (/^(login|logout)\.php$/.test(info.page) || info.q.get('op') === 'logout') { return; }
        var list = store(RECENT_KEY, []).filter(function (r) { return r.key !== info.key; });
        list.unshift({ key: info.key, html: linkHtml(a) });
        keep(RECENT_KEY, list.slice(0, 12));
    }

    /* Turns the flat menu (headings followed by links) into sections. */
    function buildTravel() {
        var side = document.getElementById('leftSidebar');
        var nav = side && side.querySelector('[data-lotgd-region="nav"]');
        if (!nav) { return; }
        var opts = travelOptions();
        ['fold', 'recent', 'chips', 'grid', 'full'].forEach(function (o) { side.classList.toggle('nd-tv-' + o, opts.indexOf(o) >= 0); });
        if (opts.indexOf('full') >= 0) { side.classList.replace('offcanvas-start', 'offcanvas-bottom'); }
        else { side.classList.replace('offcanvas-bottom', 'offcanvas-start'); }

        if (nav.querySelector(':scope > .nd-sec')) { return; }

        /* The navcollapse module wraps sections in its own boxes: unwrap them. */
        nav.querySelectorAll('.modCollapseToolbox').forEach(function (t) { t.remove(); });
        nav.querySelectorAll('.modCollapse').forEach(function (box) {
            while (box.firstChild) { box.parentNode.insertBefore(box.firstChild, box); }
            box.remove();
        });

        var openSet = store(OPEN_KEY, []);
        var section = null;
        var body = null;
        Array.prototype.slice.call(nav.childNodes).forEach(function (node) {
            if (node.nodeType === 1 && node.classList.contains('navhead')) {
                var name = text(node);
                section = document.createElement('section');
                section.className = 'nd-sec' + (openSet.indexOf(name) >= 0 ? ' is-open' : '');
                section.setAttribute('data-name', name);
                section.innerHTML = '<button type="button" class="nd-sec__head" aria-expanded="false"><span class="nd-sec__title"></span><span class="nd-sec__count"></span><svg class="nd-sec__chev" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button><div class="nd-sec__body"></div>';
                section.querySelector('.nd-sec__title').innerHTML = node.innerHTML;
                section.querySelector('.nd-sec__head').setAttribute('aria-expanded', section.classList.contains('is-open') ? 'true' : 'false');
                body = section.querySelector('.nd-sec__body');
                nav.insertBefore(section, node);
                node.remove();
                return;
            }
            if (!section) {
                if (node.nodeType === 1 && node.matches('a[href]')) { /* links before the first heading */
                    section = document.createElement('section');
                    section.className = 'nd-sec nd-sec--plain is-open';
                    section.innerHTML = '<div class="nd-sec__body"></div>';
                    body = section.querySelector('.nd-sec__body');
                    nav.insertBefore(section, node);
                } else {
                    return;
                }
            }
            body.appendChild(node);
        });

        nav.querySelectorAll('.nd-sec').forEach(function (sec) {
            var n = sec.querySelectorAll('a.nav').length;
            var count = sec.querySelector('.nd-sec__count');
            if (count) { count.textContent = n ? String(n) : ''; }
            if (!n && !sec.querySelector('.nd-sec__body').textContent.trim()) { sec.classList.add('is-empty'); }
            var head = sec.querySelector('.nd-sec__head');
            if (!head) { return; }
            head.addEventListener('click', function () {
                if (!side.classList.contains('nd-tv-fold')) { return; }
                var open = !sec.classList.contains('is-open');
                sec.classList.toggle('is-open', open);
                head.setAttribute('aria-expanded', open ? 'true' : 'false');
                var set = store(OPEN_KEY, []).filter(function (x) { return x !== sec.getAttribute('data-name'); });
                if (open) { set.push(sec.getAttribute('data-name')); }
                keep(OPEN_KEY, set);
            });
        });

        /* The page's own choices (potions, mercenaries...) are never folded away. */
        var cur = here();
        nav.querySelectorAll('.nd-sec').forEach(function (sec) {
            var own = Array.prototype.some.call(sec.querySelectorAll('a.nav'), function (a) {
                var info = parse(a.getAttribute('href'));
                return info && samePlace(info, cur) && !isBack({ page: info.page, q: info.q, label: clean(text(a)) });
            });
            if (own || (sec.querySelector('.navhelp') && !sec.querySelector('a.nav'))) {
                sec.classList.add('is-open', 'is-local');
                var head = sec.querySelector('.nd-sec__head');
                if (head) { head.setAttribute('aria-expanded', 'true'); }
            }
        });

        /* Staff pages list every category first: put the way out (Grotto, village) at the top, open. */
        if (ADMIN.test(cur.page)) {
            var out = Array.prototype.filter.call(nav.querySelectorAll('.nd-sec'), function (sec) {
                return Array.prototype.some.call(sec.querySelectorAll('a.nav'), function (a) {
                    var info = parse(a.getAttribute('href'));
                    return info && !info.q.get('op') && (info.page === 'superuser.php' || info.page === 'village.php');
                });
            })[0];
            if (out && out !== nav.querySelector('.nd-sec')) {
                nav.insertBefore(out, nav.querySelector('.nd-sec'));
                out.classList.add('is-open', 'is-local');
                var outHead = out.querySelector('.nd-sec__head');
                if (outHead) { outHead.setAttribute('aria-expanded', 'true'); }
            }
        }

        /* Mercenaries you cannot hire are plain text: say why. */
        if (cur.page === 'mercenarycamp.php' && !cur.q.get('op')) {
            nav.querySelectorAll('.navhelp').forEach(function (p) {
                if (!/\d/.test(text(p))) { return; }
                p.classList.add('nd-unavailable');
                var why = document.createElement('span');
                why.className = 'nd-unavailable__why';
                why.textContent = 'Not enough gold and gems, or already in your party';
                p.appendChild(why);
            });
        }

        nav.addEventListener('click', function (event) {
            var a = event.target.closest('a.nav');
            if (a && !event.target.closest('.nd-pin')) { remember(a); }
        });
    }

    function buildRecent(items, body) {
        var old = body.querySelector('.nd-recent');
        if (old) { old.remove(); }
        var side = document.getElementById('leftSidebar');
        if (!side.classList.contains('nd-tv-recent')) { return; }
        var byKey = {};
        items.forEach(function (it) { if (it.a.closest('#leftSidebar') && !byKey[it.key]) { byKey[it.key] = it; } });
        var picked = [];
        loadPins().forEach(function (key) { if (byKey[key]) { picked.push({ it: byKey[key], pinned: true }); } });
        store(RECENT_KEY, []).forEach(function (r) {
            if (picked.length >= 6 || !byKey[r.key] || picked.some(function (p) { return p.it.key === r.key; })) { return; }
            picked.push({ it: byKey[r.key], pinned: false });
        });
        if (!picked.length) { return; }
        var box = document.createElement('section');
        box.className = 'nd-recent';
        box.innerHTML = '<div class="nd-recent__title">Your places</div><div class="nd-recent__list"></div>';
        var list = box.querySelector('.nd-recent__list');
        picked.forEach(function (p) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'nd-recent__item' + (p.pinned ? ' is-pinned' : '');
            b.innerHTML = (p.pinned ? icon('pin') : '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M12 7.5V12l3 2" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>') + '<span></span>';
            b.querySelector('span').innerHTML = linkHtml(p.it.a);
            b.addEventListener('click', function () { remember(p.it.a); p.it.a.click(); });
            list.appendChild(b);
        });
        var nav = body.querySelector('[data-lotgd-region="nav"]');
        body.insertBefore(box, nav);
    }

    function buildChips(body) {
        var old = body.querySelector('.nd-chips');
        if (old) { old.remove(); }
        var side = document.getElementById('leftSidebar');
        if (!side.classList.contains('nd-tv-chips')) { return; }
        var secs = body.querySelectorAll('[data-lotgd-region="nav"] .nd-sec:not(.nd-sec--plain):not(.is-empty)');
        if (secs.length < 3) { return; }
        var row = document.createElement('div');
        row.className = 'nd-chips';
        secs.forEach(function (sec) {
            var name = sec.getAttribute('data-name');
            if (/superuser|forums?/i.test(name)) { return; }
            var chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'nd-chip';
            chip.textContent = name;
            chip.addEventListener('click', function () {
                if (side.classList.contains('nd-tv-fold') && !sec.classList.contains('is-open')) { sec.querySelector('.nd-sec__head').click(); }
                void sec.offsetHeight;
                var top = sec.getBoundingClientRect().top - body.getBoundingClientRect().top + body.scrollTop;
                var stick = body.querySelector('.nd-travelbar');
                body.scrollTo({ top: top - (stick ? stick.offsetHeight + 4 : 0), behavior: 'smooth' });
                row.scrollLeft = chip.offsetLeft - (row.clientWidth - chip.offsetWidth) / 2;
            });
            row.appendChild(chip);
        });
        body.querySelector('.nd-travelbar').appendChild(row);
    }


    /* "Menu layout" switches at the bottom of the Travel menu (saved on this phone). */
    var LAYOUT_CHOICES = [
        ['fold', 'Fold sections'],
        ['grid', 'Tiles'],
        ['recent', 'Your places'],
        ['chips', 'Jump chips'],
        ['full', 'Full screen']
    ];

    function buildLayoutSwitch(body) {
        var box = body.querySelector('.nd-layoutpick');
        if (!box) {
            box = document.createElement('section');
            box.className = 'nd-layoutpick';
            box.innerHTML = '<div class="nd-layoutpick__title">Menu layout</div><div class="nd-layoutpick__row"></div>';
            body.appendChild(box);
        } else {
            body.appendChild(box); /* keep it last */
        }
        var opts = travelOptions();
        var row = box.querySelector('.nd-layoutpick__row');
        row.innerHTML = '';
        LAYOUT_CHOICES.forEach(function (c) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'nd-layoutpick__opt' + (opts.indexOf(c[0]) >= 0 ? ' is-on' : '');
            b.setAttribute('aria-pressed', opts.indexOf(c[0]) >= 0 ? 'true' : 'false');
            b.textContent = c[1];
            b.addEventListener('click', function () {
                var list = travelOptions().slice();
                var at = list.indexOf(c[0]);
                if (at >= 0) { list.splice(at, 1); } else { list.push(c[0]); }
                keep(TRAVEL_KEY, list);
                if (c[0] === 'full') {
                    /* the menu has to close to change which side it opens from */
                    var side = document.getElementById('leftSidebar');
                    side.addEventListener('hidden.bs.offcanvas', function again() {
                        side.removeEventListener('hidden.bs.offcanvas', again);
                        render();
                        offcanvas('leftSidebar').show();
                    });
                    offcanvas('leftSidebar').hide();
                    return;
                }
                render();
            });
            row.appendChild(b);
        });
        var styles = box.querySelector('.nd-layoutpick__row--dock');
        if (!styles) {
            var title = document.createElement('div');
            title.className = 'nd-layoutpick__title';
            title.textContent = 'Bottom menu';
            box.appendChild(title);
            styles = document.createElement('div');
            styles.className = 'nd-layoutpick__row nd-layoutpick__row--dock';
            box.appendChild(styles);
        }
        styles.innerHTML = '';
        STYLES.forEach(function (st) {
            var b = document.createElement('button');
            b.type = 'button';
            var on = dockStyle() === st[0];
            b.className = 'nd-layoutpick__opt' + (on ? ' is-on' : '');
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
            b.textContent = st[1];
            b.title = st[2];
            b.addEventListener('click', function () { keep(STYLE_KEY, st[0]); activeTab = null; render(); });
            styles.appendChild(b);
        });
    }

    function decorateTravel(items) {
        var body = document.querySelector('#leftSidebar .offcanvas-body');
        if (!body) { return; }
        var filter = body.querySelector('.nd-navfilter');
        if (!filter) {
            filter = document.createElement('label');
            filter.className = 'nd-navfilter';
            filter.innerHTML = icon('places') + '<input type="search" placeholder="Find a place…" autocomplete="off" enterkeyhint="go" aria-label="Find a place">';
            var bar = document.createElement('div');
            bar.className = 'nd-travelbar';
            bar.appendChild(filter);
            body.insertBefore(bar, body.firstChild);
            var input = filter.querySelector('input');
            input.addEventListener('input', applyFilter);
            input.addEventListener('keydown', function (event) {
                if (event.key !== 'Enter') { return; }
                var first = body.querySelector('[data-lotgd-region="nav"] a.nav:not([hidden])');
                if (first) { event.preventDefault(); first.click(); }
            });
        }
        filter.querySelector('input').value = '';
        buildChips(body);
        buildRecent(items, body);
        buildLayoutSwitch(body);
        applyFilter();

        var village = here().page === 'village.php';
        var pins = loadPins();
        body.querySelectorAll('.nd-pin').forEach(function (p) { p.remove(); });
        if (!village) { return; }
        items.forEach(function (it) {
            if (!it.a.closest('#leftSidebar') || !it.a.classList.contains('nav')) { return; }
            var pin = document.createElement('button');
            pin.type = 'button';
            pin.className = 'nd-pin' + (pins.indexOf(it.key) >= 0 ? ' is-on' : '');
            pin.setAttribute('aria-label', 'Pin ' + it.label + ' to the buttons');
            pin.innerHTML = icon('pin');
            pin.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();
                var list = loadPins();
                var at = list.indexOf(it.key);
                if (at >= 0) { list.splice(at, 1); } else { list.push(it.key); }
                if (list.length > 4) { list.shift(); } /* four fit in the dock */
                savePins(list);
                render();
            });
            it.a.classList.add('nd-pinnable');
            it.a.appendChild(pin); /* inside the link, so the search hides both */
        });
    }

    function applyFilter() {
        var input = document.querySelector('#leftSidebar .nd-navfilter input');
        var nav = document.querySelector('#leftSidebar [data-lotgd-region="nav"]');
        if (!input || !nav) { return; }
        var words = input.value.toLowerCase().split(/\s+/).filter(Boolean);
        nav.classList.toggle('is-filtered', words.length > 0);
        nav.querySelectorAll('a.nav').forEach(function (a) {
            var t = text(a).toLowerCase();
            var show = words.every(function (w) { return t.indexOf(w) >= 0; });
            a.hidden = !show;
        });
        nav.querySelectorAll('.nd-sec').forEach(function (sec) {
            sec.classList.toggle('is-nomatch', words.length > 0 && !sec.querySelector('a.nav:not([hidden])'));
        });
        var side = document.getElementById('leftSidebar');
        side.classList.toggle('nd-tv-searching', words.length > 0);
    }

    /* ---------------------------------------------------------------- */

    var watch = null;
    var queued = false;
    var lastItems = [];
    var lastMode = '';
    function schedule() {
        if (queued) { return; }
        queued = true;
        (window.requestAnimationFrame || setTimeout)(function () { queued = false; render(); });
    }


    /* ---------------------------------------------------------------- */
    /* Swipe back (Android back gesture or back button) on phones        */
    /* ---------------------------------------------------------------- */
    /*
     * The game only accepts the links of the page on screen, so a normal
     * "back" to an earlier page ends on the game's error page. On phones:
     *   1. a swipe back closes an open menu or panel (Travel, Character, Skills);
     *   2. else it takes the page's own way back (Village, Forest, Back...);
     *   3. else it says "Swipe back again to leave the game" and the next
     *      swipe within 3 seconds closes the app.
     * Links open in place (location.replace), so history does not pile up
     * and leaving the app is never a long string of swipes. A spare history
     * entry (the "guard") on top of each page catches the swipe.
     */
    var BACK = { armed: false, timer: null, pending: null };
    var LEAVING_KEY = 'nd-leaving';

    function backMode() {
        try {
            return window.matchMedia('(display-mode: standalone)').matches || window.matchMedia('(max-width: 991.98px)').matches;
        } catch (e) {
            return false;
        }
    }

    function onGuard() {
        return !!(window.history.state && window.history.state.ndGuard);
    }

    function pushGuard() {
        if (!onGuard()) {
            try { window.history.pushState({ ndGuard: true }, '', window.location.href); } catch (e) { /* ignore */ }
        }
    }

    function leaving(on) {
        try {
            if (on) { window.sessionStorage.setItem(LEAVING_KEY, String(Date.now())); } else { window.sessionStorage.removeItem(LEAVING_KEY); }
        } catch (e) { /* private mode */ }
    }

    function isLeaving() {
        try { return Date.now() - Number(window.sessionStorage.getItem(LEAVING_KEY) || 0) < 15000; } catch (e) { return false; }
    }

    /* Open a game link in place of the current page, not as a new history step. */
    function openInPlace(href) {
        leaving(false);
        if (onGuard()) {
            /* step off the guard first, so the page itself is the entry replaced */
            BACK.pending = href;
            window.history.back();
            setTimeout(function () {
                if (BACK.pending) { var h = BACK.pending; BACK.pending = null; window.location.replace(h); }
            }, 400);
        } else {
            window.location.replace(href);
        }
    }

    /* The page's way back, as the back buttons show it (never in a fight). */
    function wayBack() {
        /* home bases and fights have no "back": the swipe offers to leave instead */
        if (lastMode === 'fight' || lastMode === 'village' || lastMode === 'shades') { return null; }
        if (here().page === 'village.php' || here().page === 'shades.php') { return null; }
        var cur = here();
        var list = backs(lastItems, cur).filter(function (b) { return b.it && b.it.page !== 'news.php'; });
        return list.length ? list[0].it.a : null;
    }

    function toast(text) {
        var t = document.getElementById('ndToast');
        if (!t) {
            t = document.createElement('div');
            t.id = 'ndToast';
            t.className = 'nd-toast';
            t.setAttribute('role', 'status');
            document.body.appendChild(t);
        }
        t.textContent = text;
        t.classList.add('is-on');
        clearTimeout(t._hide);
        t._hide = setTimeout(function () { t.classList.remove('is-on'); }, 2600);
    }

    window.addEventListener('popstate', function () {
        if (!backMode()) { return; }
        if (BACK.pending) {
            var h = BACK.pending;
            BACK.pending = null;
            window.location.replace(h);
            return;
        }
        if (onGuard()) { return; }   /* a forward swipe back onto the guard */

        /* 1. an open menu or panel */
        var open = document.querySelector('.offcanvas.show, .offcanvas.showing, .modal.show');
        if (open && window.bootstrap) {
            var api = open.classList.contains('modal') ? window.bootstrap.Modal : window.bootstrap.Offcanvas;
            api.getOrCreateInstance(open).hide();
            pushGuard();
            return;
        }

        /* 2. the page's way back */
        var back = wayBack();
        if (back) {
            if (navigator.vibrate) { try { navigator.vibrate(8); } catch (e) { /* optional */ } }
            window.location.replace(back.href);
            return;
        }

        /* 3. leave the game on the next swipe */
        if (BACK.armed) { return; }
        BACK.armed = true;
        leaving(true);
        toast('Swipe back again to leave the game');
        clearTimeout(BACK.timer);
        BACK.timer = setTimeout(function () {
            BACK.armed = false;
            leaving(false);
            pushGuard();
        }, 3000);
    });

    /* Game links open in place (no new history step). */
    document.addEventListener('click', function (event) {
        if (!backMode() || event.defaultPrevented || event.button !== 0 ||
            event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) { return; }
        var a = event.target.closest ? event.target.closest('a[href]') : null;
        if (!a || (a.target && a.target !== '_self') || a.hasAttribute('download')) { return; }
        if (a.closest('[hx-boost="true"], [data-hx-boost="true"]')) { return; }   /* partial updates handle these */
        var href = a.getAttribute('href');
        if (!href || href.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(href)) { return; }
        var url;
        try { url = new URL(href, window.location.href); } catch (e) { return; }
        if (url.origin !== window.location.origin) { return; }
        event.preventDefault();
        openInPlace(url.href);
    });

    function startBack() {
        if (!backMode()) { return; }
        var nav = (window.performance && performance.getEntriesByType) ? performance.getEntriesByType('navigation')[0] : null;
        if (isLeaving() && nav && nav.type === 'back_forward') {
            /* on the way out: keep going back instead of showing an old page */
            document.documentElement.style.visibility = 'hidden';
            window.history.back();
            setTimeout(function () {   /* the first page of the app: nothing further back */
                document.documentElement.style.visibility = '';
                leaving(false);
                pushGuard();
            }, 700);
            return;
        }
        leaving(false);
        pushGuard();
    }

    window.addEventListener('pageshow', function (event) {
        if (!event.persisted || !backMode()) { return; }
        if (isLeaving()) { window.history.back(); return; }
        pushGuard();
    });

    document.addEventListener('DOMContentLoaded', function () {
        startBack();
        render();
        /* Partial page updates replace the menu, stats and content; redraw when they change. */
        if ('MutationObserver' in window) {
            watch = new MutationObserver(function (records) {
                /* ignore the pins and search box this script adds itself */
                for (var i = 0; i < records.length; i++) {
                    var nodes = Array.prototype.slice.call(records[i].addedNodes).concat(Array.prototype.slice.call(records[i].removedNodes));
                    if (nodes.some(function (n) { return n.nodeType === 1 && !/\b(nd-pin|nd-navfilter|nd-travelbar|nd-layoutpick|nd-install-entry|nd-recent|nd-chips|nd-sec|nd-sharerow)\b/.test(n.className || ''); })) { schedule(); return; }
                }
            });
            ['#leftSidebar .offcanvas-body', '#rightSidebar .offcanvas-body'].forEach(function (sel) {
                var el = document.querySelector(sel);
                if (el) { watch.observe(el, { childList: true, subtree: true }); }
            });
            /* A duel challenge arriving, and the duel's rounds, change these in place. */
            var live = new MutationObserver(schedule);
            ['[data-lotgd-slot="grants"]', '[data-lotgd-region="content"]'].forEach(function (sel) {
                var el = document.querySelector(sel);
                if (el) { live.observe(el, { childList: true, subtree: true }); }
            });
        }
    });
    document.addEventListener('htmx:afterSettle', schedule);
    window.addEventListener('pageshow', schedule);
})();
