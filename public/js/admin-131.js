/*!
 * MegaforBB yönetim paneli 1.3.1: ortak davranışlar.
 *  - Onay modalı (data-confirm, data-confirm-type, window.admConfirm)
 *  - Masaüstü rail/alt menü + mobil çekmece (off-canvas) gezinmesi
 *  - Güvenli (DOM API) üst arama
 *  - window.admPoll: sekme gizliyken duran, hatada duran yoklama yardımcısı
 * Dış bağımlılık yok. Metinler asla JS dizesine gömülmez; hepsi data-* / DOM'dan okunur.
 */
(function () {
    'use strict';

    var D = document;
    var FOCUSABLE = 'a[href],button:not([disabled]),input:not([disabled]):not([type="hidden"]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])';

    function $(s, r) { return (r || D).querySelector(s); }
    function $$(s, r) { return Array.prototype.slice.call((r || D).querySelectorAll(s)); }
    function isVisible(el) { return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length); }
    function focusables(root) { return $$(FOCUSABLE, root).filter(isVisible); }
    function cfg() { return window.ADM131 || {}; }

    /** Tab odağını kök içinde tutar. */
    function trapTab(e, root) {
        if (e.key !== 'Tab') { return; }
        var f = focusables(root);
        if (!f.length) { e.preventDefault(); root.focus(); return; }
        var first = f[0], last = f[f.length - 1], a = D.activeElement;
        if (e.shiftKey && (a === first || !root.contains(a))) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && (a === last || !root.contains(a))) { e.preventDefault(); first.focus(); }
    }

    /** Arka planı (modal/çekmece dışı) etkileşime kapatır; geri döndürür. */
    function setInert(on) {
        ['admin-layout'].forEach(function (id) {
            var n = D.getElementById(id);
            if (!n) { return; }
            if (on) { n.setAttribute('inert', ''); } else { n.removeAttribute('inert'); }
        });
    }

    function lockScroll(on) { D.documentElement.classList.toggle('adm-scroll-lock', on); }

    // ------------------------------------------------------------------
    // 1) Onay modalı
    // ------------------------------------------------------------------
    var modal, dlg, elTitle, elMsg, elDetail, elTyped, elWord, elPrompt, elInput, btnOk, btnCancel, elIcon, state = null;

    function normWord(s) {
        return String(s || '').trim().toLocaleLowerCase('tr').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/ı/g, 'i');
    }

    function initModal() {
        modal = $('#adm-confirm');
        if (!modal) { return; }
        dlg = $('.adm-modal-dialog', modal);
        elTitle = $('#adm-confirm-title');
        elMsg = $('#adm-confirm-msg');
        elDetail = $('#adm-confirm-detail');
        elTyped = $('#adm-confirm-typed');
        elWord = $('#adm-confirm-word');
        elPrompt = $('#adm-confirm-prompt');
        elInput = $('#adm-confirm-input');
        btnOk = $('#adm-confirm-ok');
        btnCancel = $('#adm-confirm-cancel');
        elIcon = $('#adm-confirm-icon');

        btnOk.addEventListener('click', function () { if (!btnOk.disabled) { closeModal(true); } });
        $$('[data-adm-close]', modal).forEach(function (b) { b.addEventListener('click', function () { closeModal(false); }); });
        elInput.addEventListener('input', function () {
            var ok = !!state && normWord(elInput.value) === normWord(state.word);
            btnOk.disabled = !ok;
            btnOk.setAttribute('aria-disabled', ok ? 'false' : 'true');
        });
        modal.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeModal(false); return; }
            if (e.key === 'Enter' && e.target === elInput) { e.preventDefault(); if (!btnOk.disabled) { closeModal(true); } return; }
            trapTab(e, dlg);
        });
    }

    function wordFor(key) {
        if (!modal) { return key; }
        if (key === 'delete') { return modal.getAttribute('data-word-delete') || 'DELETE'; }
        if (key === 'reset') { return modal.getAttribute('data-word-reset') || 'RESET'; }
        return key;
    }

    /**
     * admConfirm({message, title, type: 'warning'|'danger'|'typed', word, okLabel, detail}) -> Promise<boolean>
     * Modal yoksa güvenli varsayılan: false (işlem yapılmaz).
     */
    function admConfirm(o) {
        o = o || {};
        return new Promise(function (resolve) {
            if (!modal || state) { resolve(false); return; }
            var type = o.type === 'typed' || o.type === 'warning' ? o.type : 'danger';
            state = { resolve: resolve, opener: D.activeElement, word: '' };

            elTitle.textContent = o.title || modal.getAttribute('data-title-' + type) || '';
            elMsg.textContent = o.message || '';
            elDetail.textContent = o.detail || '';
            elDetail.hidden = !o.detail;
            modal.setAttribute('data-type', type);
            elIcon.className = 'ti ' + (type === 'warning' ? 'ti-alert-circle' : 'ti-alert-triangle');
            btnOk.textContent = o.okLabel || (type === 'warning' ? modal.getAttribute('data-btn-confirm') : modal.getAttribute('data-btn-delete')) || 'OK';
            btnOk.className = 'btn ' + (type === 'warning' ? 'btn-primary' : 'btn-danger');

            if (type === 'typed') {
                state.word = wordFor(o.word || 'delete');
                elTyped.hidden = false;
                elWord.textContent = state.word;
                elPrompt.textContent = (elInput.getAttribute('data-prompt') || '').replace(':word', state.word);
                elInput.value = '';
                btnOk.disabled = true;
                btnOk.setAttribute('aria-disabled', 'true');
            } else {
                elTyped.hidden = true;
                btnOk.disabled = false;
                btnOk.setAttribute('aria-disabled', 'false');
            }

            setInert(true);
            lockScroll(true);
            modal.hidden = false;
            modal.classList.add('is-open');
            (type === 'typed' ? elInput : btnCancel).focus();
        });
    }

    function closeModal(result) {
        if (!state) { return; }
        var s = state;
        state = null;
        modal.classList.remove('is-open');
        modal.hidden = true;
        setInert(false);
        lockScroll(false);
        var back = s.opener;
        if (back && back.focus && D.contains(back)) { try { back.focus(); } catch (err) { /* yok say */ } }
        s.resolve(!!result);
    }

    window.admConfirm = admConfirm;

    var bypassForm = null, bypassEl = null;

    function needsConfirm(src, form) {
        var unless = src.getAttribute('data-confirm-unless-checked');
        if (unless) { var c = $(unless); if (c && c.checked) { return false; } }
        var fld = src.getAttribute('data-confirm-field');
        if (fld && form) {
            var f = form.elements[fld];
            var vals = (src.getAttribute('data-confirm-values') || '').split(',');
            if (!f || vals.indexOf(f.value) < 0) { return false; }
        }
        return true;
    }

    function optsFrom(src, form) {
        var o = {
            message: src.getAttribute('data-confirm') || '',
            type: src.getAttribute('data-confirm-type') || 'danger',
            word: src.getAttribute('data-confirm-word') || 'delete',
            title: src.getAttribute('data-confirm-title') || '',
            okLabel: src.getAttribute('data-confirm-ok') || ''
        };
        var fld = src.getAttribute('data-confirm-field');
        if (fld && form && form.elements[fld] && form.elements[fld].selectedOptions && form.elements[fld].selectedOptions[0]) {
            var d = form.elements[fld].selectedOptions[0].textContent.trim();
            var cs = src.getAttribute('data-confirm-count');
            if (cs) { d += ' (' + D.querySelectorAll(cs).length + ')'; }
            o.detail = d;
        }
        return o;
    }

    // Form gönderimi: gönderen düğmedeki veya formdaki data-confirm.
    D.addEventListener('submit', function (e) {
        var f = e.target;
        if (!f || f.tagName !== 'FORM') { return; }
        var sub = e.submitter || null;
        var src = (sub && sub.hasAttribute && sub.hasAttribute('data-confirm')) ? sub : (f.hasAttribute('data-confirm') ? f : null);
        if (!src) { return; }
        if (bypassForm === f) { bypassForm = null; return; }
        if (!needsConfirm(src, f)) { return; }
        e.preventDefault();
        admConfirm(optsFrom(src, f)).then(function (ok) {
            if (!ok) { return; }
            bypassForm = f;
            try {
                if (f.requestSubmit) { f.requestSubmit(sub || undefined); } else { f.submit(); }
            } catch (err) { f.submit(); }
        });
    }, true);

    // Bağlantı ve submit olmayan düğmeler.
    D.addEventListener('click', function (e) {
        var el = e.target.closest ? e.target.closest('[data-confirm]') : null;
        if (!el || el.tagName === 'FORM') { return; }
        if ((el.tagName === 'BUTTON' || el.tagName === 'INPUT') && el.type === 'submit' && el.form) { return; }
        if (bypassEl === el) { bypassEl = null; return; }
        if (!needsConfirm(el, null)) { return; }
        e.preventDefault();
        e.stopPropagation();
        admConfirm(optsFrom(el, null)).then(function (ok) {
            if (!ok) { return; }
            if (el.tagName === 'A' && el.href) { window.location.href = el.href; return; }
            bypassEl = el;
            el.click();
        });
    }, true);

    // ------------------------------------------------------------------
    // 2) Gezinme: mobil çekmece (masaüstü sekmeleri düz bağlantı)
    // ------------------------------------------------------------------
    function initNav() {
        // Masaüstü sekme/kenar çubuğu düz bağlantıdır (JS gerekmez; klavye okları admin-acp.js'te).
        // ---- Mobil çekmece (tüm sekmeler akordeon, tüm alt sayfalara erişim) ----
        var drawer = $('#adm-drawer');
        var btn = $('#admin-mobile-toggle');
        var overlay = $('#admin-mobile-overlay');
        var opener = null;
        if (!drawer || !btn) { return; }

        function drawerOpen() { return drawer.classList.contains('is-open'); }
        function openDrawer() {
            opener = D.activeElement;
            drawer.removeAttribute('inert');
            drawer.classList.add('is-open');
            if (overlay) { overlay.classList.add('active'); }
            btn.setAttribute('aria-expanded', 'true');
            setInert(true);
            lockScroll(true);
            var first = $('.adm-drawer-close', drawer) || focusables(drawer)[0] || drawer;
            first.focus();
        }
        function closeDrawer(restore) {
            if (!drawerOpen()) { return; }
            drawer.classList.remove('is-open');
            drawer.setAttribute('inert', '');
            if (overlay) { overlay.classList.remove('active'); }
            btn.setAttribute('aria-expanded', 'false');
            setInert(false);
            lockScroll(false);
            if (restore !== false) { (opener && D.contains(opener) ? opener : btn).focus(); }
        }

        btn.addEventListener('click', function () { if (drawerOpen()) { closeDrawer(); } else { openDrawer(); } });
        if (overlay) { overlay.addEventListener('click', function () { closeDrawer(); }); }
        $$('[data-adm-drawer-close]', drawer).forEach(function (b) {
            b.addEventListener('click', function () { closeDrawer(b.hasAttribute('data-adm-drawer-keepfocus') ? false : true); });
        });
        drawer.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { e.preventDefault(); closeDrawer(); return; }
            trapTab(e, drawer);
        });

        // Grup -> alt öğe akordeonu
        $$('.adm-drawer-group', drawer).forEach(function (g) {
            g.addEventListener('click', function () {
                var panel = D.getElementById(g.getAttribute('aria-controls'));
                var open = g.getAttribute('aria-expanded') === 'true';
                g.setAttribute('aria-expanded', open ? 'false' : 'true');
                if (panel) { panel.hidden = open; }
            });
        });

        if (mq) {
            var onChange = function () { if (mq.matches) { closeDrawer(false); } };
            if (mq.addEventListener) { mq.addEventListener('change', onChange); } else if (mq.addListener) { mq.addListener(onChange); }
        }
    }

    // (Üst arama: public/js/admin-search.js)

    // ------------------------------------------------------------------
    // 4) Yoklama yardımcısı
    // ------------------------------------------------------------------
    /**
     * admPoll(fn, ms, opts) -> {stop()}
     * fn: Promise döndürmeli. Sekme gizliyken istek atmaz (görünür olunca hemen çalışır).
     * fn reddedilirse (hata) yoklama DURUR; opts.onStop(err) çağrılır.
     */
    function admPoll(fn, ms, opts) {
        opts = opts || {};
        var timer = null, stopped = false, running = false;
        function schedule() { if (!stopped) { timer = setTimeout(tick, ms); } }
        function tick() {
            if (stopped) { return; }
            if (D.hidden) { timer = null; return; } // visibilitychange yeniden başlatır
            running = true;
            var p;
            try { p = Promise.resolve(fn()); } catch (err) { p = Promise.reject(err); }
            p.then(function () { running = false; schedule(); },
                function (err) { running = false; stopped = true; if (opts.onStop) { opts.onStop(err); } });
        }
        function onVis() {
            if (stopped) { return; }
            if (!D.hidden && !timer && !running) { tick(); }
            else if (D.hidden && timer) { clearTimeout(timer); timer = null; }
        }
        D.addEventListener('visibilitychange', onVis);
        if (!opts.manualStart) { tick(); }
        return {
            stop: function () { stopped = true; clearTimeout(timer); D.removeEventListener('visibilitychange', onVis); }
        };
    }
    window.admPoll = admPoll;

    function init() { initModal(); initNav(); }
    // Betik gövde sonunda yüklenir: işaretleme zaten ayrıştırıldı. Değilse DOMContentLoaded'i bekle.
    if (D.getElementById('adm-confirm') && D.getElementById('admin-main')) { init(); } else { D.addEventListener('DOMContentLoaded', init); }
})();
