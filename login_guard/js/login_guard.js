/**
 * Login Guard — browser side. Binary values travel as hex.
 * Markup: [data-lg-action="register|check|second"] with data-lg-url and data-lg-token,
 * [data-lg-status] live region, optional #lg-name.
 *
 * @category    module
 * @package     login_guard
 * @author      Jürgen Auerbach
 * @copyright   2026 Jürgen Auerbach
 * @license     GNU GPL2 (or any later version), see LICENSE.txt and NOTICE.txt
 * @link        https://github.com/Beachbone/login_guard
 * @platform    WBCE CMS 1.6.11+ and 1.7
 */

(function () {
    'use strict';

    function hexToBuf(hex) {
        var a = new Uint8Array(hex.length / 2);
        for (var i = 0; i < a.length; i++) {
            a[i] = parseInt(hex.substr(i * 2, 2), 16);
        }
        return a.buffer;
    }

    function bufToHex(buf) {
        var a = new Uint8Array(buf), s = '';
        for (var i = 0; i < a.length; i++) {
            s += (a[i] < 16 ? '0' : '') + a[i].toString(16);
        }
        return s;
    }

    function post(url, data) {
        var body = new URLSearchParams();
        Object.keys(data).forEach(function (k) { body.append(k, data[k]); });
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: body
        }).then(function (r) {
            return r.json().catch(function () { return { ok: false, error: 'HTTP ' + r.status }; });
        });
    }

    var KEEP = 'lg_status';

    function say(box, text, isError) {
        if (!box) { return; }
        box.textContent = text;
        box.className = 'lg-status ' + (isError ? 'is-error' : 'is-ok');
        box.setAttribute('role', isError ? 'alert' : 'status');
        if (box.scrollIntoView) { box.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
    }

    /* Keeps a message across the reload after a success. */
    function keep(text, isError) {
        try { window.sessionStorage.setItem(KEEP, JSON.stringify({ t: text, e: !!isError })); } catch (e) { /* private mode */ }
    }

    function restore() {
        var raw = null;
        try { raw = window.sessionStorage.getItem(KEEP); window.sessionStorage.removeItem(KEEP); } catch (e) { return; }
        if (!raw) { return; }
        var box = document.querySelector('[data-lg-status]'), m;
        try { m = JSON.parse(raw); } catch (e) { return; }
        if (m && typeof m.t === 'string') { say(box, m.t, m.e); }
    }

    /* Dimmed overlay with the core spinner while the passkey dialog is open. */
    var overlay = null;

    function waitOn(text) {
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.className = 'lg-wait';
            overlay.innerHTML = '<div class="lg-wait-box" role="status" aria-live="polite">'
                + '<span class="cp-spinner" aria-hidden="true"></span><span class="lg-wait-text"></span></div>';
            document.body.appendChild(overlay);
        }
        overlay.querySelector('.lg-wait-text').textContent = text;
        overlay.hidden = false;
        document.documentElement.setAttribute('aria-busy', 'true');
    }

    function waitOff() {
        if (overlay) { overlay.hidden = true; }
        document.documentElement.removeAttribute('aria-busy');
    }

    /* Duration of the browser's passkey dialog. */
    var timing = { start: 0, took: 0 };

    function ask(fn, opts) {
        timing.start = Date.now();
        return fn(opts).then(function (cred) {
            timing.took = (Date.now() - timing.start) / 1000;
            return cred;
        });
    }

    function register(btn, box) {
        var url = btn.dataset.lgUrl, token = btn.dataset.lgToken;
        var nameInput = document.getElementById('lg-name');
        return post(url, { no_page: 'no_page', action: 'reg_options', lg_token: token }).then(function (res) {
            if (!res.ok) { throw new Error(res.error || 'options'); }
            var o = res.options;
            o.challenge = hexToBuf(o.challenge);
            o.user.id = hexToBuf(o.user.id);
            o.excludeCredentials = (o.excludeCredentials || []).map(function (c) {
                return { type: c.type, id: hexToBuf(c.id) };
            });
            return ask(function (x) { return navigator.credentials.create(x); }, { publicKey: o });
        }).then(function (cred) {
            var r = cred.response;
            return post(url, {
                no_page: 'no_page', action: 'reg_verify', lg_token: token,
                name: nameInput ? nameInput.value : '',
                remember: (document.getElementById('lg-key-remember') || {}).checked ? '1' : '',
                payload: JSON.stringify({
                    rawId: bufToHex(cred.rawId),
                    clientDataJSON: bufToHex(r.clientDataJSON),
                    attestationObject: bufToHex(r.attestationObject),
                    transports: r.getTransports ? r.getTransports() : []
                })
            });
        });
    }

    function authenticate(btn, action) {
        var url = btn.dataset.lgUrl, token = btn.dataset.lgToken;
        return post(url, { no_page: 'no_page', action: action + '_options', lg_token: token }).then(function (res) {
            if (!res.ok) { throw new Error(res.error || 'options'); }
            var o = res.options;
            o.challenge = hexToBuf(o.challenge);
            o.allowCredentials = (o.allowCredentials || []).map(function (c) {
                var x = { type: c.type, id: hexToBuf(c.id) };
                if (c.transports) { x.transports = c.transports; }
                return x;
            });
            return ask(function (x) { return navigator.credentials.get(x); }, { publicKey: o });
        }).then(function (cred) {
            var r = cred.response;
            var rem = document.getElementById('lg-remember');
            return post(url, {
                no_page: 'no_page', action: action + '_verify', lg_token: token,
                remember: (action === 'second' && rem && rem.checked) ? '1' : '',
                payload: JSON.stringify({
                    rawId: bufToHex(cred.rawId),
                    clientDataJSON: bufToHex(r.clientDataJSON),
                    authenticatorData: bufToHex(r.authenticatorData),
                    signature: bufToHex(r.signature),
                    userHandle: r.userHandle ? bufToHex(r.userHandle) : ''
                })
            });
        });
    }

    /* Reports a failed browser dialog to the log. */
    function report(btn, act, err) {
        var took = timing.start > 0 ? (Date.now() - timing.start) / 1000 : 0;
        try {
            post(btn.dataset.lgUrl, {
                no_page: 'no_page', action: 'client_error', lg_token: btn.dataset.lgToken,
                step: act, err_name: String(err.name || ''), err_msg: String(err.message || '').slice(0, 200),
                took: took.toFixed(1)
            }).catch(function () { /* logging only */ });
        } catch (e) { /* logging only */ }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', restore);
    } else {
        restore();
    }

    /* Rename: inline field in the name cell. */
    function renameToggle(id, open) {
        var row = document.getElementById('lg-ren-' + id),
            label = document.getElementById('lg-name-' + id),
            pen = document.querySelector('[data-lg-rename="' + id + '"]');
        if (!row || !label || !pen) { return; }
        row.hidden = !open;
        label.hidden = open;
        /* Only the open field belongs to the shared form. */
        row.querySelector('input').disabled = !open;
        pen.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            var inp = row.querySelector('input');
            inp.focus();
            inp.select();
        } else {
            pen.focus();
        }
    }

    document.addEventListener('keydown', function (ev) {
        var row = ev.target.closest && ev.target.closest('.lg-rename');
        if (!row) { return; }
        if (ev.key === 'Escape') {
            ev.preventDefault();
            renameToggle(row.id.replace('lg-ren-', ''), false);
        } else if (ev.key === 'Enter' && ev.target.tagName === 'INPUT') {
            /* Enter would press the first row's save button. */
            ev.preventDefault();
            row.querySelector('button[type="submit"]').click();
        }
    });

    /* Log table: sort by column (state in aria-sort). */
    function sortTable(btn) {
        var th = btn.closest('th'), table = th.closest('table'), body = table.tBodies[0];
        var col = th.cellIndex, num = btn.dataset.lgSort === 'n';
        var dir = th.getAttribute('aria-sort') === 'ascending' ? 'descending' : 'ascending';
        var rows = Array.prototype.slice.call(body.rows).map(function (r, i) {
            var c = r.cells[col], v = c.hasAttribute('data-sort') ? c.getAttribute('data-sort') : c.textContent.trim();
            return { r: r, i: i, v: num ? parseFloat(v) || 0 : v };
        });
        rows.sort(function (a, b) {
            var d = num ? a.v - b.v : a.v.localeCompare(b.v, document.documentElement.lang || undefined, { numeric: true, sensitivity: 'base' });
            return (dir === 'ascending' ? d : -d) || a.i - b.i;
        });
        rows.forEach(function (x) { body.appendChild(x.r); });
        Array.prototype.forEach.call(table.tHead.rows[0].cells, function (h) { h.removeAttribute('aria-sort'); });
        th.setAttribute('aria-sort', dir);
    }

    document.addEventListener('click', function (ev) {
        var srt = ev.target.closest('[data-lg-sort]');
        if (srt) {
            sortTable(srt);
            return;
        }
        var ren = ev.target.closest('[data-lg-rename]');
        if (ren) {
            ev.preventDefault();
            renameToggle(ren.dataset.lgRename, ren.getAttribute('aria-expanded') !== 'true');
            return;
        }
        var cancel = ev.target.closest('[data-lg-rename-cancel]');
        if (cancel) {
            ev.preventDefault();
            renameToggle(cancel.dataset.lgRenameCancel, false);
            return;
        }
        var conf = ev.target.closest('[data-lg-confirm]');
        if (conf && !window.confirm(conf.dataset.lgConfirm)) {
            ev.preventDefault();
            return;
        }
        var btn = ev.target.closest('[data-lg-action]');
        if (!btn) { return; }
        ev.preventDefault();
        var box = document.querySelector('[data-lg-status]');
        if (!window.PublicKeyCredential) {
            say(box, btn.dataset.lgNosupport || 'Passkeys are not supported by this browser.', true);
            return;
        }
        var act = btn.dataset.lgAction;
        btn.disabled = true;
        btn.setAttribute('aria-busy', 'true');
        timing.took = 0;
        timing.start = 0;
        var leaving = false;
        waitOn(btn.dataset.lgWait || 'Waiting for the passkey manager …');
        var p = act === 'register' ? register(btn, box) : authenticate(btn, act === 'second' ? 'second' : 'check');
        p.then(function (res) {
            if (!res.ok) {
                if (res.redirect) {
                    window.setTimeout(function () { window.location.href = res.redirect; }, 1500);
                }
                throw new Error(res.error || 'failed');
            }
            var msg = res.message || 'OK';
            if (timing.took > 0 && btn.dataset.lgTook) {
                msg += ' ' + btn.dataset.lgTook.replace('%s', timing.took.toLocaleString(document.documentElement.lang || undefined, { maximumFractionDigits: 1 }));
            }
            say(box, msg, false);
            if (res.redirect) { leaving = true; window.location.href = res.redirect; return; }
            /* The overlay stays until the reload. */
            if (res.reload) { leaving = true; keep(msg, false); window.location.reload(); }
        }).catch(function (err) {
            var name = err && err.name ? String(err.name) : '';
            /* Errors of the browser or the passkey manager arrive as DOMException with an own name;
               answers of our server are plain Error objects and are already logged there. */
            if (name && name !== 'Error') { report(btn, act, err); }
            var msg;
            if (name === 'NotAllowedError') {
                msg = btn.dataset.lgCancel || 'Cancelled or timed out.';
            } else if (name === 'InvalidStateError' && act === 'register') {
                msg = (btn.dataset.lgErrExists || err.message) + ' (' + name + ')';
            } else if (name === 'SecurityError') {
                msg = (btn.dataset.lgErrSecurity || err.message) + ' (' + name + ')';
            } else if (name && name !== 'Error') {
                msg = (btn.dataset.lgErrUnknown || err.message) + ' (' + name + ')';
            } else {
                msg = err && err.message ? err.message : String(err);
            }
            say(box, msg, true);
        }).then(function () {
            if (!leaving) { waitOff(); }
            btn.disabled = false;
            btn.removeAttribute('aria-busy');
        });
    });
    /* ── authenticator app: QR code as SVG (js/vendor/qrcode.js) ── */
    function drawQr() {
        var box = document.querySelector('[data-lg-qr]');
        if (!box || typeof window.qrcode !== 'function') { return; }
        var qr = window.qrcode(0, 'M');
        qr.addData(box.getAttribute('data-lg-qr'));
        qr.make();
        var n = qr.getModuleCount(), q = 4, size = n + 2 * q, ns = 'http://www.w3.org/2000/svg';
        var svg = document.createElementNS(ns, 'svg');
        svg.setAttribute('viewBox', '0 0 ' + size + ' ' + size);
        svg.setAttribute('shape-rendering', 'crispEdges');
        svg.setAttribute('aria-hidden', 'true');
        var bg = document.createElementNS(ns, 'rect');
        bg.setAttribute('width', size); bg.setAttribute('height', size); bg.setAttribute('fill', '#fff');
        svg.appendChild(bg);
        var d = '';
        for (var y = 0; y < n; y++) {
            for (var x = 0; x < n; x++) {
                if (qr.isDark(y, x)) { d += 'M' + (x + q) + ' ' + (y + q) + 'h1v1h-1z'; }
            }
        }
        var path = document.createElementNS(ns, 'path');
        path.setAttribute('d', d); path.setAttribute('fill', '#000');
        svg.appendChild(path);
        box.textContent = '';
        box.appendChild(svg);
    }

    /* ── recovery codes and secret: copy, download, print ── */
    function textOf(id) {
        var el = document.getElementById(id);
        if (!el) { return ''; }
        if (el.tagName === 'OL') {
            var lines = [];
            el.querySelectorAll('li').forEach(function (li, i) { lines.push((i + 1) + '. ' + li.textContent.trim()); });
            return lines.join('\n');
        }
        return el.textContent.replace(/\s+/g, '');
    }

    function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }
        var ta = document.createElement('textarea');
        ta.value = text; ta.setAttribute('readonly', ''); ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select();
        try { document.execCommand('copy'); } finally { document.body.removeChild(ta); }
        return Promise.resolve();
    }

    document.addEventListener('click', function (ev) {
        var c = ev.target.closest('[data-lg-copy]');
        if (c) {
            ev.preventDefault();
            copyText(textOf(c.dataset.lgCopy)).then(function () {
                say(document.querySelector('[data-lg-status]'), c.dataset.lgCopied || 'OK', false);
            });
            return;
        }
        var dl = ev.target.closest('[data-lg-download]');
        if (dl) {
            ev.preventDefault();
            var list = document.getElementById(dl.dataset.lgDownload);
            var body = (list.dataset.lgCodesHead || '') + '\n\n' + textOf(dl.dataset.lgDownload) + '\n';
            var a = document.createElement('a');
            a.href = URL.createObjectURL(new Blob([body], { type: 'text/plain;charset=utf-8' }));
            a.download = list.dataset.lgCodesFile || 'recovery-codes.txt';
            document.body.appendChild(a); a.click(); document.body.removeChild(a);
            window.setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
            return;
        }
        if (ev.target.closest('[data-lg-print]')) {
            ev.preventDefault();
            window.print();
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', drawQr);
    } else {
        drawQr();
    }
}());
