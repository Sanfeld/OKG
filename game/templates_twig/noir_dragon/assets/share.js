/*
 * Noir Dragon: "Share OKG" -- a QR code for the game's address.
 *
 * A QR button in the header (every screen size) and a "Share OKG" row at the
 * top of the Travel menu (phones) open a dialog with a big QR code, the
 * address, and Share / Copy link buttons. The code is drawn in the skin's own
 * colours (theme.css of each colour version), dark squares on the theme's
 * light accent, so it still scans with any phone camera.
 *
 * The QR library (vendor/qrcode.js, MIT, Kazuhiko Arase) is only loaded when
 * the dialog opens.
 */
(function () {
    'use strict';

    var SCRIPT = (document.currentScript && document.currentScript.src) || '';
    var BASE = SCRIPT.replace(/share\.js(\?.*)?$/, '');
    var ICON = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M6.5 6.5h1v1h-1zM16.5 6.5h1v1h-1zM6.5 16.5h1v1h-1z" fill="currentColor" stroke="currentColor" stroke-width="1"/><path d="M14 14h2.5v2.5H14zM17.5 17.5H20V20h-2.5zM14 18.5h1.5V20H14zM18.5 14H20v1.5h-1.5z" fill="currentColor"/></svg>';
    var loading = null;

    function address() {
        return window.location.origin + '/';
    }

    function gameName() {
        var t = document.querySelector('.nd-brand__title');
        return t ? t.textContent.trim() : 'OKG';
    }

    function loadLibrary() {
        if (window.qrcode) { return Promise.resolve(); }
        if (loading) { return loading; }
        loading = new Promise(function (resolve, reject) {
            var s = document.createElement('script');
            s.src = BASE + 'vendor/qrcode.js';
            s.onload = function () { resolve(); };
            s.onerror = function () { loading = null; reject(new Error('QR library did not load')); };
            document.head.appendChild(s);
        });
        return loading;
    }

    /* The code as one SVG path: crisp at any size, coloured by CSS. */
    function qrSvg(text) {
        var qr = window.qrcode(0, 'M');
        qr.addData(text);
        qr.make();
        var n = qr.getModuleCount();
        var quiet = 3;
        var size = n + quiet * 2;
        var d = '';
        for (var r = 0; r < n; r++) {
            for (var c = 0; c < n; c++) {
                if (qr.isDark(r, c)) { d += 'M' + (c + quiet) + ' ' + (r + quiet) + 'h1v1h-1z'; }
            }
        }
        return '<svg class="nd-qr" viewBox="0 0 ' + size + ' ' + size + '" shape-rendering="crispEdges" role="img" aria-label="QR code for ' + text + '">' +
            '<rect class="nd-qr__bg" width="' + size + '" height="' + size + '"/><path class="nd-qr__dots" d="' + d + '"/></svg>';
    }

    function dialog() {
        var el = document.getElementById('ndShare');
        if (el) { return el; }
        el = document.createElement('div');
        el.className = 'modal fade nd-share';
        el.id = 'ndShare';
        el.tabIndex = -1;
        el.setAttribute('aria-labelledby', 'ndShareTitle');
        el.innerHTML =
            '<div class="modal-dialog modal-dialog-centered"><div class="modal-content nd-glass">' +
            '<div class="modal-header"><h2 class="modal-title" id="ndShareTitle"></h2>' +
            '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>' +
            '<div class="modal-body"><p class="nd-share__lead">Show this to a friend: they scan it with their phone camera and are in the game.</p>' +
            '<div class="nd-share__code"></div><p class="nd-share__url"></p>' +
            '<div class="nd-share__actions"><button type="button" class="button nd-share__send">Share link</button>' +
            '<button type="button" class="button nd-share__copy">Copy link</button></div>' +
            '<p class="nd-share__note" aria-live="polite"></p></div></div></div>';
        document.body.appendChild(el);
        var url = address();
        el.querySelector('.modal-title').textContent = 'Share ' + gameName();
        el.querySelector('.nd-share__url').textContent = url.replace(/^https?:\/\//, '').replace(/\/$/, '');
        var send = el.querySelector('.nd-share__send');
        if (!navigator.share) { send.hidden = true; }
        send.addEventListener('click', function () {
            navigator.share({ title: gameName(), text: 'Come and play ' + gameName() + ' with me', url: url }).catch(function () { /* closed */ });
        });
        el.querySelector('.nd-share__copy').addEventListener('click', function () {
            var note = el.querySelector('.nd-share__note');
            var done = function () { note.textContent = 'Link copied.'; };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(done, function () { note.textContent = url; });
            } else {
                note.textContent = url;
            }
        });
        return el;
    }

    function openShare() {
        var el = dialog();
        var box = el.querySelector('.nd-share__code');
        /* the Travel menu is an offcanvas: close it so the dialog is on top */
        var side = document.getElementById('leftSidebar');
        if (side && side.classList.contains('show') && window.bootstrap) { window.bootstrap.Offcanvas.getOrCreateInstance(side).hide(); }
        if (!box.firstChild) {
            box.textContent = 'Drawing the code…';
            loadLibrary().then(function () { box.innerHTML = qrSvg(address()); }, function () {
                box.textContent = 'The QR code could not be drawn here. Share the link instead.';
            });
        }
        if (window.bootstrap) { window.bootstrap.Modal.getOrCreateInstance(el).show(); }
    }

    function addHeaderButton() {
        var side = document.querySelector('.nd-header__right');
        if (!side || side.querySelector('.nd-sharebtn')) { return; }
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'nd-sharebtn';
        b.title = 'Share the game (QR code)';
        b.setAttribute('aria-label', 'Share the game: show its QR code');
        b.innerHTML = ICON;
        b.addEventListener('click', openShare);
        side.insertBefore(b, side.firstChild);
    }

    function addTravelRow() {
        var body = document.querySelector('#leftSidebar .offcanvas-body');
        if (!body || body.querySelector('.nd-sharerow')) { return; }
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'nd-sharerow';
        b.innerHTML = ICON + '<span><b>Share ' + '</b><small>Show a friend the QR code</small></span>';
        b.querySelector('b').textContent = 'Share ' + gameName();
        b.addEventListener('click', openShare);
        body.insertBefore(b, body.firstChild);
    }

    function start() {
        addHeaderButton();
        addTravelRow();
    }

    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); } else { start(); }
    /* Partial page updates can replace the Travel menu's contents. */
    document.addEventListener('htmx:afterSettle', start);
    window.ndShare = openShare;
})();
