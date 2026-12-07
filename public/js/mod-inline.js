/* Inline moderasyon (konu/mesaj menüleri, toplu seçim çubuğu, onay modalı, toast). Tüm temalar ortak.
 * Metinler ve CSRF belirteçleri #mod-inline-cfg üzerinden gelir (hardcode yok). Sunucu her eylemde yetkiyi yeniden doğrular.
 * Eylem öğesi: [data-mi-act] + data-url, data-tok (cfg'deki belirteç adı), data-fields (JSON), data-json (fetch), data-confirm, data-reason (0|1|2),
 * data-ids-field (seçili .post-select-cb id'leri bu alan adıyla eklenir), data-href-ids (seçilileri ?posts= ile gider).
 * Soft-nav uyumlu: dinleyiciler document'te bir kez kurulur. */
(function () {
  'use strict';
  if (window.__mfbbModInline) { return; }
  window.__mfbbModInline = true;

  var css = '.mi-wrap{position:relative;display:inline-block}' +
    '.mi-btn{display:inline-flex;align-items:center;gap:.35rem;min-height:36px;padding:.3rem .7rem;border-radius:.375rem;font-size:.75rem;font-weight:600;cursor:pointer;border:1px solid rgba(0,0,0,.2);background:#fff;color:#1f2937}' +
    '.mi-btn:hover{background:#f3f4f6}.mi-btn:focus-visible,.mi-item:focus-visible,.mi-modal button:focus-visible{outline:2px solid #2563eb;outline-offset:2px}' +
    '.mi-menu{position:absolute;right:0;top:100%;margin-top:.25rem;z-index:60;min-width:13rem;max-width:calc(100vw - 1rem);background:#fff;color:#1f2937;border:1px solid #d1d5db;border-radius:.5rem;box-shadow:0 10px 25px rgba(0,0,0,.18);padding:.25rem 0;text-align:left}' +
    '.mi-menu[hidden]{display:none}' +
    '.mi-item{display:flex;align-items:center;gap:.5rem;width:100%;min-height:44px;padding:.5rem 1rem;font-size:.875rem;line-height:1.2;background:none;border:0;text-align:left;color:inherit;cursor:pointer;text-decoration:none}' +
    '.mi-item:hover,.mi-item:focus{background:#f3f4f6}.mi-danger{color:#dc2626}.mi-sep{height:1px;background:#e5e7eb;margin:.25rem 0}' +
    '.mi-badge{display:inline-block;font-size:.7rem;font-weight:600;padding:.1rem .45rem;border-radius:999px;background:#fee2e2;color:#991b1b;margin-right:.35rem}.mi-badge-w{background:#fef3c7;color:#92400e}' +
    '.mi-ov{position:fixed;inset:0;z-index:100;background:rgba(0,0,0,.5);display:flex;align-items:center;justify-content:center;padding:1rem}.mi-ov[hidden]{display:none}' +
    '.mi-modal{background:#fff;color:#1f2937;border-radius:.5rem;box-shadow:0 20px 40px rgba(0,0,0,.3);padding:1.25rem;width:100%;max-width:26rem}' +
    '.mi-modal p{margin:0 0 .75rem;font-size:.9rem}.mi-modal label{display:block;font-size:.8rem;font-weight:600;margin-bottom:.25rem}' +
    '.mi-modal textarea{width:100%;border:1px solid #d1d5db;border-radius:.375rem;padding:.4rem .5rem;font-size:.875rem;margin-bottom:.5rem}' +
    '.mi-err{color:#b91c1c;font-size:.8rem;margin-bottom:.5rem}.mi-actions{display:flex;justify-content:flex-end;gap:.5rem}' +
    '.mi-actions button{min-height:40px;padding:.4rem 1rem;border-radius:.375rem;font-size:.875rem;border:1px solid #d1d5db;background:#f3f4f6;color:#1f2937;cursor:pointer}' +
    '.mi-actions .mi-ok{background:#1a252f;color:#fff;border-color:#1a252f}.mi-actions .mi-ok[disabled]{opacity:.6}' +
    '#mi-toasts{position:fixed;right:1rem;bottom:4.5rem;z-index:110;display:flex;flex-direction:column;gap:.5rem;max-width:calc(100vw - 2rem)}' +
    '.mi-toast{background:#166534;color:#fff;padding:.6rem .9rem;border-radius:.375rem;font-size:.875rem;box-shadow:0 6px 16px rgba(0,0,0,.25)}.mi-toast-error{background:#991b1b}' +
    '.mi-bulk-btn{min-height:40px;padding:.4rem 1rem;border-radius:.375rem;font-size:.875rem;background:rgba(255,255,255,.18);color:#fff;border:1px solid rgba(255,255,255,.35);cursor:pointer}.mi-bulk-btn:hover{background:rgba(255,255,255,.3)}';
  var st = document.createElement('style');
  st.textContent = css;
  document.head.appendChild(st);

  function qsa(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function cfg() { return document.getElementById('mod-inline-cfg'); }
  function T(k) { var c = cfg(); return c ? (c.getAttribute('data-t-' + k) || '') : ''; }
  function fmt(s, o) { return String(s).replace(/:(\w+)/g, function (m, k) { return o[k] != null ? o[k] : m; }); }

  // ---- toast (aria-live bölgesi önceden var)
  var box = document.createElement('div');
  box.id = 'mi-toasts';
  box.setAttribute('role', 'status');
  box.setAttribute('aria-live', 'polite');
  document.body.appendChild(box);
  function toast(msg, type) {
    if (!msg) { return; }
    var el = document.createElement('div');
    el.className = 'mi-toast' + (type === 'error' ? ' mi-toast-error' : '');
    el.textContent = msg;
    box.appendChild(el);
    setTimeout(function () { if (el.parentNode) { el.parentNode.removeChild(el); } }, 5000);
  }
  function flashToasts() {
    var c = cfg();
    if (!c) { return; }
    if (c.getAttribute('data-flash-ok')) { toast(c.getAttribute('data-flash-ok'), 'ok'); c.removeAttribute('data-flash-ok'); }
    if (c.getAttribute('data-flash-err')) { toast(c.getAttribute('data-flash-err'), 'error'); c.removeAttribute('data-flash-err'); }
  }

  // ---- menü (aria-haspopup, Esc, ok tuşları, dışarı tık)
  function panelOf(b) { return document.getElementById(b.getAttribute('aria-controls')); }
  function closeMenus(except) {
    qsa('.mi-btn[aria-expanded="true"]').forEach(function (b) {
      if (b === except) { return; }
      b.setAttribute('aria-expanded', 'false');
      var p = panelOf(b); if (p) { p.hidden = true; }
    });
  }
  function openMenu(b) {
    closeMenus(b);
    var p = panelOf(b); if (!p) { return; }
    p.hidden = false;
    b.setAttribute('aria-expanded', 'true');
    p.style.left = ''; p.style.right = '0';
    var r = p.getBoundingClientRect();
    if (r.left < 8) { p.style.right = 'auto'; p.style.left = '0'; }
    var first = p.querySelector('[role="menuitem"]'); if (first) { first.focus(); }
  }

  // ---- onay modalı
  var pending = null, lastFocus = null;
  function ov() { return document.getElementById('mi-modal-ov'); }
  function openModal(el, conf, reason) {
    var o = ov();
    if (!o) { return run(el, ''); }
    pending = el; lastFocus = document.activeElement;
    o.querySelector('[data-mi-msg]').textContent = conf || '';
    var ta = o.querySelector('textarea'), lb = o.querySelector('[data-mi-rlabel]'), er = o.querySelector('.mi-err');
    ta.value = ''; er.textContent = '';
    ta.hidden = lb.hidden = !reason;
    lb.textContent = reason === 2 ? T('reason_req') : T('reason_opt');
    o.querySelector('.mi-ok').disabled = false;
    o.hidden = false;
    (reason ? ta : o.querySelector('.mi-ok')).focus();
  }
  function closeModal() {
    var o = ov(); if (o) { o.hidden = true; }
    pending = null;
    if (lastFocus && lastFocus.focus) { lastFocus.focus(); }
  }

  function selectedIds() { return qsa('.post-select-cb:checked').map(function (c) { return c.value; }); }

  function run(el, reason) {
    var c = cfg(); if (!c) { return; }
    var fields = {};
    try { fields = JSON.parse(el.getAttribute('data-fields') || '{}'); } catch (e) { fields = {}; }
    var idsField = el.getAttribute('data-ids-field'), ids = idsField ? selectedIds() : [];
    if (idsField && !ids.length) { toast(T('pick'), 'error'); return; }
    var fd = new FormData();
    fd.append('_token', c.getAttribute('data-tok-' + (el.getAttribute('data-tok') || 'inline')) || '');
    Object.keys(fields).forEach(function (k) { fd.append(k, fields[k]); });
    if (idsField) { ids.forEach(function (v) { fd.append(idsField, v); }); }
    if (reason) { fd.append('reason', reason); }
    var url = el.getAttribute('data-url');
    if (!el.hasAttribute('data-json')) { // yerel form gönderimi: sunucu yönlendirir, flash toast olarak gösterilir
      var f = document.createElement('form');
      f.method = 'post'; f.action = url; f.style.display = 'none';
      fd.forEach(function (v, k) { var i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = v; f.appendChild(i); });
      document.body.appendChild(f); f.submit();
      return;
    }
    var okBtn = ov() && ov().querySelector('.mi-ok'); if (okBtn) { okBtn.disabled = true; }
    fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return { ok: false }; }); })
      .then(function (j) {
        closeModal();
        if (j && j.ok) {
          toast(j.skipped ? fmt(T('done_n'), { done: j.done || 0, skipped: j.skipped }) : T('done'), 'ok');
          setTimeout(function () { location.reload(); }, 700);
        } else {
          toast(j && j.error === 'forbidden' ? T('forbidden') : (j && j.error === 'csrf' ? T('csrf') : T('error')), 'error');
        }
      })
      .catch(function () { closeModal(); toast(T('error'), 'error'); });
  }

  document.addEventListener('click', function (e) {
    var t = e.target; if (!t || !t.closest) { return; }
    var mb = t.closest('.mi-btn');
    if (mb) { e.preventDefault(); mb.getAttribute('aria-expanded') === 'true' ? closeMenus() : openMenu(mb); return; }
    var o = ov();
    if (o && !o.hidden) {
      if (t.closest('[data-mi-cancel]') || t === o) { closeModal(); return; }
      if (t.closest('.mi-ok') && pending) {
        var ta = o.querySelector('textarea'), req = o.querySelector('[data-mi-rlabel]').textContent === T('reason_req') && !ta.hidden;
        if (req && !ta.value.trim()) { o.querySelector('.mi-err').textContent = T('reason_missing'); ta.focus(); return; }
        run(pending, ta.hidden ? '' : ta.value.trim());
        return;
      }
    }
    var a = t.closest('[data-mi-act]');
    if (a) {
      e.preventDefault(); closeMenus();
      var hi = a.getAttribute('data-href-ids');
      if (hi) { var s = selectedIds(); if (!s.length) { toast(T('pick'), 'error'); } else { location.href = hi + (hi.indexOf('?') < 0 ? '?' : '&') + 'posts=' + s.join(','); } return; }
      var conf = a.getAttribute('data-confirm'), reason = parseInt(a.getAttribute('data-reason') || '0', 10);
      if (conf || reason) { openModal(a, conf, reason); } else { run(a, ''); }
      return;
    }
    closeMenus();
  });

  document.addEventListener('keydown', function (e) {
    var o = ov();
    if (o && !o.hidden) {
      if (e.key === 'Escape') { e.preventDefault(); closeModal(); return; }
      if (e.key === 'Tab') { // odak tuzağı
        var f = qsa('textarea:not([hidden]),button:not([disabled])', o);
        if (f.length) {
          var first = f[0], last = f[f.length - 1];
          if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
          else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        }
      }
      return;
    }
    var open = document.querySelector('.mi-btn[aria-expanded="true"]');
    if (!open) { return; }
    var items = qsa('[role="menuitem"]', panelOf(open)), i = items.indexOf(document.activeElement);
    if (e.key === 'Escape') { e.preventDefault(); closeMenus(); open.focus(); }
    else if (e.key === 'ArrowDown') { e.preventDefault(); items[(i + 1) % items.length].focus(); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); items[(i - 1 + items.length) % items.length].focus(); }
    else if (e.key === 'Home') { e.preventDefault(); items[0].focus(); }
    else if (e.key === 'End') { e.preventDefault(); items[items.length - 1].focus(); }
    else if (e.key === 'Tab') { closeMenus(); }
  });

  window.addEventListener('mfbb-soft-nav-loaded', flashToasts);
  flashToasts();
})();
