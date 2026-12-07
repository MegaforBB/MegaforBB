/* admin-search.js: yönetim paneli arama paleti (Ctrl/Cmd+K, "/") + ?hl=anahtar alan vurgusu.
 * Güvenlik: DOM'a yalnız textContent ile yazılır (innerHTML yok); yalnız aynı kökenli http(s) URL'leri izlenir. */
(function () {
    'use strict';
    var D = document;
    var cfg = window.ADM131 || {};
    var T = cfg.i18n || {};
    var lang = (D.documentElement.lang || 'tr').slice(0, 2);
    var FB = lang === 'tr'
        ? { options: 'Seçenekler', pages: 'Sayfalar', also: 'Şurada da var:' }
        : { options: 'Options', pages: 'Pages', also: 'Also in:' };
    var LIMIT = 20;

    // PHP AdminSearchIndex::fold ile birebir aynı katlama.
    var MAP = { 'İ': 'i', 'I': 'i', 'ı': 'i', 'Ş': 's', 'ş': 's', 'Ğ': 'g', 'ğ': 'g', 'Ü': 'u', 'ü': 'u', 'Ö': 'o', 'ö': 'o', 'Ç': 'c', 'ç': 'c' };
    function fold(s) {
        return String(s || '').replace(/[İIıŞşĞğÜüÖöÇç]/g, function (c) { return MAP[c]; }).toLowerCase();
    }
    function safeUrl(u) {
        try {
            var x = new URL(String(u || ''), window.location.href);
            return ((x.protocol === 'http:' || x.protocol === 'https:') && x.origin === window.location.origin) ? x.href : null;
        } catch (e) { return null; }
    }
    function mk(tag, cls, text) {
        var n = D.createElement(tag);
        if (cls) { n.className = cls; }
        if (text !== undefined && text !== null) { n.textContent = text; }
        return n;
    }

    // ---- ?hl=key: hedef alanı bul, kaydır, 2 sn vurgula (hedef yoksa sessiz) ----
    function highlight() {
        var key;
        try { key = new URLSearchParams(window.location.search).get('hl'); } catch (e) { return; }
        if (!key || !/^[A-Za-z0-9_\-]+$/.test(key)) { return; }
        var el = null;
        try { el = D.querySelector('[name="' + key + '"], [name="' + key + '[]"], [name$="[' + key + ']"]') || D.getElementById(key); } catch (e) { return; }
        if (!el) { return; }
        var box = el.closest('.mb-3, .form-check, .card') || el;
        var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        try { box.scrollIntoView({ block: 'center', behavior: calm ? 'auto' : 'smooth' }); } catch (e) { box.scrollIntoView(); }
        var prev = box.style.boxShadow, prevT = box.style.transition;
        box.style.transition = 'box-shadow .3s';
        box.style.boxShadow = '0 0 0 3px var(--tblr-primary, #206bc4)';
        setTimeout(function () { box.style.boxShadow = prev; box.style.transition = prevT; }, 2000);
    }

    // ---- palet ----
    function init() {
        var input = D.getElementById('admin-search-input');
        var results = D.getElementById('admin-search-results');
        var wrap = D.getElementById('admin-search-wrap');
        var status = D.getElementById('admin-search-status');
        if (!input || !results || !cfg.searchUrl) { return; }
        var timer = null, seq = 0, index = null, indexLoading = null, active = -1, items = [];

        function say(m) { if (status) { status.textContent = m || ''; } }
        function setOpen(o) { results.style.display = o ? 'block' : 'none'; input.setAttribute('aria-expanded', o ? 'true' : 'false'); if (!o) { input.removeAttribute('aria-activedescendant'); } }
        function clear() { while (results.firstChild) { results.removeChild(results.firstChild); } items = []; active = -1; }
        function note(text, cls) {
            clear();
            results.appendChild(mk('div', 'dropdown-item ' + cls, text));
            setOpen(true);
            say(text);
        }
        function setActive(i) {
            if (!items.length) { return; }
            active = (i + items.length) % items.length;
            items.forEach(function (a, n) { a.classList.toggle('active', n === active); a.setAttribute('aria-selected', n === active ? 'true' : 'false'); });
            input.setAttribute('aria-activedescendant', items[active].id);
            items[active].scrollIntoView({ block: 'nearest' });
        }

        function render(opts, menu) {
            clear();
            var n = opts.length + menu.length;
            if (!n) { note(T.noResults || '', 'text-muted'); return; }
            function section(label, list, icon) {
                if (!list.length) { return; }
                var h = mk('div', 'dropdown-header', label);
                h.setAttribute('role', 'presentation');
                results.appendChild(h);
                list.forEach(function (m) {
                    var href = safeUrl(m.url);
                    if (!href) { return; }
                    var a = mk('a', 'dropdown-item');
                    a.id = 'adm-sr-' + items.length;
                    a.href = href;
                    a.setAttribute('role', 'option');
                    var ic = mk('i', 'ti ' + icon + ' me-2 adm-search-ic');
                    ic.setAttribute('aria-hidden', 'true');
                    a.appendChild(ic);
                    a.appendChild(mk('span', 'fw-medium', String(m.title || '')));
                    if (m.group) { a.appendChild(mk('span', 'text-muted adm-search-grp', ' (' + String(m.group) + ')')); }
                    if (m.also && m.also.length) { a.appendChild(mk('span', 'badge bg-secondary-lt ms-2', FB.also + ' ' + m.also.join(', '))); }
                    if (m.desc) { a.appendChild(mk('div', 'text-muted small text-truncate', String(m.desc))); }
                    results.appendChild(a);
                    items.push(a);
                });
            }
            section(T.options || FB.options, opts, 'ti-adjustments');
            section(T.pages || FB.pages, menu, 'ti-link');
            setOpen(true);
            setActive(0);
            say((T.count || ':count').replace(':count', String(items.length)));
        }

        // İstemci tarafı filtre: PHP AdminSearchIndex::search ile aynı puanlama.
        function local(q) {
            var f = fold(q).trim();
            if (!f) { return null; }
            var words = f.split(/\s+/);
            function all(h) { return words.every(function (w) { return h.indexOf(w) !== -1; }); }
            function score(e) {
                var t = e.t || '', k = e.k || '', d = e.d || '';
                if (t.indexOf(f) === 0) { return 4; }
                return all(t) ? 3 : (all(t + ' ' + k) ? 2 : (all(t + ' ' + k + ' ' + d) ? 1 : 0));
            }
            function pick(kind) {
                var r = [];
                index.forEach(function (e) { if (e.kind === kind) { var s = score(e); if (s) { r.push([s, e]); } } });
                r.sort(function (a, b) { return b[0] - a[0]; }); // Array.sort kararlı: eşit puanda kayıt sırası
                return r.map(function (x) { return x[1]; });
            }
            var o = pick('option').slice(0, LIMIT);
            return { options: o, menu: pick('page').slice(0, LIMIT - o.length) };
        }

        function loadIndex() {
            if (index || indexLoading) { return indexLoading; }
            indexLoading = fetch(cfg.searchUrl + '?index=1', { credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) { throw new Error('http'); } return r.json(); })
                .then(function (d) { index = Array.isArray(d.index) ? d.index : null; })
                .catch(function () { index = null; indexLoading = null; });
            return indexLoading;
        }

        function run() {
            var q = (input.value || '').trim();
            if (!q) { clear(); setOpen(false); say(''); return; }
            var my = ++seq;
            if (index) { var r = local(q); render(r.options, r.menu); return; }
            note(T.searching || '', 'text-muted');
            fetch(cfg.searchUrl + '?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) { throw new Error('http'); } return r.json(); })
                .then(function (d) { if (my === seq) { render(d.options || [], d.menu || []); } })
                .catch(function () { if (my === seq) { note(T.error || '', 'text-danger'); } });
        }

        input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(run, index ? 60 : 200); });
        input.addEventListener('focus', function () { loadIndex(); if (results.firstChild) { setOpen(true); } });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown') { e.preventDefault(); setActive(active + 1); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(active - 1); }
            else if (e.key === 'Enter') {
                if (items[active]) { e.preventDefault(); window.location.href = items[active].href; }
                else { e.preventDefault(); clearTimeout(timer); run(); }
            } else if (e.key === 'Escape') { setOpen(false); input.blur(); }
        });
        results.addEventListener('mousemove', function (e) { var a = e.target.closest ? e.target.closest('a.dropdown-item') : null; var i = items.indexOf(a); if (i >= 0 && i !== active) { setActive(i); } });
        D.addEventListener('click', function (e) { if (wrap && !wrap.contains(e.target)) { setOpen(false); } });

        function typing(el) {
            return !!el && (el.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName));
        }
        D.addEventListener('keydown', function (e) {
            var ctrlK = (e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey && (e.key === 'k' || e.key === 'K');
            var slash = e.key === '/' && !e.ctrlKey && !e.metaKey && !e.altKey && !typing(D.activeElement);
            if (!ctrlK && !slash) { return; }
            e.preventDefault();
            input.focus();
            input.select();
        });
    }

    function boot() { highlight(); init(); }
    if (D.readyState === 'loading') { D.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();
