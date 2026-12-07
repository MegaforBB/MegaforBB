/* Forum konu listesi toplu moderasyon (yalnızca yetkili kullanıcıya yüklenir).
 * Soft-nav uyumlu: tüm dinleyiciler document'te bir kez kurulur, çubuk her olayda yeniden bulunur. */
(function () {
  'use strict';
  if (window.__mfbbBulkInstalled) { if (window.__mfbbBulkRender) window.__mfbbBulkRender(); return; }
  window.__mfbbBulkInstalled = true;

  var sel = {}, allMode = false, busy = false, lastBar = null;
  var $ = function (id) { return document.getElementById(id); };
  var bar = function () { return $('mfbb-bulk-bar'); };
  var cbs = function () { return document.querySelectorAll('.mfbb-bulk-cb'); };
  var fmt = function (s, o) { return String(s || '').replace(/:(\w+)/g, function (m, k) { return o[k] != null ? o[k] : m; }); };
  function size() { return Object.keys(sel).length; }

  function render() {
    var b = bar();
    if (b !== lastBar) { sel = {}; allMode = false; busy = false; lastBar = b; } // sayfa değişti: seçimi sıfırla
    if (!b) return;
    var d = b.dataset, totalAll = parseInt(d.totalAll, 10) || 0;
    var n = allMode ? totalAll : size();
    b.classList.toggle('hidden', n === 0);
    $('mfbb-bulk-count').textContent = fmt(d.msgSelected, { n: n });
    var selAll = $('mfbb-bulk-selall');
    selAll.textContent = d.msgAll;
    selAll.classList.toggle('hidden', allMode || totalAll <= size());
    var list = cbs(), every = list.length > 0 && Array.prototype.every.call(list, function (c) { return c.checked; });
    document.querySelectorAll('.mfbb-bulk-all').forEach(function (a) { a.checked = every; });
  }
  window.__mfbbBulkRender = render;

  function setId(id, on) {
    if (on) sel[id] = 1; else delete sel[id];
    cbs().forEach(function (c) { if (c.value === id) c.checked = on; }); // mobil kart + masaüstü satırı eşitle
  }

  document.addEventListener('change', function (e) {
    var t = e.target;
    if (!t || !t.classList) return;
    if (t.classList.contains('mfbb-bulk-cb')) {
      allMode = false; setId(t.value, t.checked); render();
    } else if (t.classList.contains('mfbb-bulk-all')) {
      allMode = false;
      cbs().forEach(function (c) { setId(c.value, t.checked); });
      render();
    } else if (t.id === 'mfbb-bulk-action') {
      var o = t.options[t.selectedIndex], apply = $('mfbb-bulk-apply'), target = $('mfbb-bulk-target');
      if (o && o.dataset.confirm) apply.dataset.confirm = o.dataset.confirm; else delete apply.dataset.confirm; // main.js data-confirm dinleyicisi
      if (target) target.classList.toggle('hidden', t.value !== 'move');
    }
  });

  function post(b, extra) {
    var d = b.dataset, act = $('mfbb-bulk-action'), target = $('mfbb-bulk-target');
    var fd = new FormData();
    fd.append('_token', d.token);
    fd.append('bulk_action', act.value);
    if (target && act.value === 'move') fd.append('target_forum_id', target.value);
    Object.keys(extra).forEach(function (k) {
      [].concat(extra[k]).forEach(function (v) { fd.append(k, v); });
    });
    return fetch(d.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return { ok: false }; }); });
  }

  function run() {
    var b = bar(); if (!b || busy) return;
    var d = b.dataset, act = $('mfbb-bulk-action'), target = $('mfbb-bulk-target'), apply = $('mfbb-bulk-apply'), msg = $('mfbb-bulk-msg');
    var chunk = parseInt(d.chunk, 10) || 200;
    function fail(r) { msg.textContent = (r && r.error) || d.msgError; busy = false; apply.disabled = false; }
    if (!act.value) { msg.textContent = d.msgPick; return; }
    if (act.value === 'move' && (!target || !target.value)) { msg.textContent = d.msgPickForum; return; }
    busy = true; apply.disabled = true; msg.textContent = '';
    if (!allMode) {
      var ids = Object.keys(sel), done = 0, i = 0;
      (function next() {
        if (i >= ids.length) { msg.textContent = fmt(d.msgDone, { n: done }); return location.reload(); }
        var part = ids.slice(i, i + 500); i += 500;
        post(b, { mode: 'ids', 'topic_ids[]': part }).then(function (r) {
          if (!r.ok) return fail(r);
          done += r.done; next();
        }).catch(fail);
      })();
      return;
    }
    var cursor = 0, processed = 0, doneAll = 0, totalAll = parseInt(d.totalAll, 10) || 0;
    (function step() {
      post(b, { mode: 'all', period: d.period, cursor: cursor, chunk: chunk }).then(function (r) {
        if (!r.ok) return fail(r);
        cursor = r.cursor; processed += r.processed; doneAll += r.done;
        msg.textContent = fmt(d.msgProgress, { done: processed, total: Math.max(totalAll, processed) });
        if (r.finished) { msg.textContent = fmt(d.msgDone, { n: doneAll }); return location.reload(); }
        step();
      }).catch(fail);
    })();
  }

  document.addEventListener('click', function (e) {
    if (e.defaultPrevented) return; // data-confirm iptal edildi
    var t = e.target.closest ? e.target.closest('#mfbb-bulk-apply, #mfbb-bulk-clear, #mfbb-bulk-selall') : null;
    if (!t) return;
    if (t.id === 'mfbb-bulk-apply') run();
    else if (t.id === 'mfbb-bulk-selall') { allMode = true; render(); }
    else { sel = {}; allMode = false; cbs().forEach(function (c) { c.checked = false; }); render(); }
  });

  window.addEventListener('mfbb-soft-nav-loaded', render);
  render();
})();
