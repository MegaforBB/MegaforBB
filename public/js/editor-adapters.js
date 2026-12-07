/* MegaforBB editör adaptörleri: Jodit ve Summernote (MIT). Toast UI main.js'tedir.
 * Üç editörde de aynı MegaforBB düğmeleri çalışır (spoiler, gizli içerik, emoji/smiley, video, alıntı, kod) ve düğme listesi/sırası
 * Yönetim → Editör seçenekleri'nden gelir: window.MEGAFORBB_EDITOR_TOOLBAR (sıralı id listesi, 'sep' = ayırıcı).
 * Ortak sözleşme: window.MEGAFORBB_EDITORS[id] = { getHTML, setHTML, focus, blur, insertHTML, insertText, replaceSelection, getSelectedText, sync } */
(function () {
  'use strict';
  var KIND = window.MEGAFORBB_EDITOR;
  if (KIND !== 'jodit' && KIND !== 'summernote') return;

  var LANG = window.MEGAFORBB_EDITOR_LANG || {};
  var BASE = (window.MEGAFORBB_BASE_URL || '').replace(/\/$/, '');
  var LOCALE = (window.MEGAFORBB_EDITOR_CFG || {}).locale === 'en' ? 'en' : 'tr';
  var DEFAULT_TB = ['undo', 'redo', 'sep', 'heading', 'bold', 'italic', 'underline', 'strike', 'sep', 'color', 'align', 'sep', 'ul', 'ol', 'indent', 'outdent', 'sep', 'quote', 'hr', 'table', 'link', 'image', 'media', 'sep', 'code', 'codeblock', 'sep', 'smileys', 'secret', 'spoiler', 'sep', 'removeformat', 'source', 'fullscreen'];
  var TB = (Array.isArray(window.MEGAFORBB_EDITOR_TOOLBAR) && window.MEGAFORBB_EDITOR_TOOLBAR.length) ? window.MEGAFORBB_EDITOR_TOOLBAR : DEFAULT_TB;
  window.MEGAFORBB_EDITORS = window.MEGAFORBB_EDITORS || {};

  function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
  function selText() { var s = window.getSelection && window.getSelection(); return s ? s.toString() : ''; }

  function decodeInitial(ta) {
    var raw = ta.getAttribute('data-initial-base64');
    if (!raw) return;
    try {
      ta.value = decodeURIComponent(atob(raw).split('').map(function (c) { return '%' + ('00' + c.charCodeAt(0).toString(16)).slice(-2); }).join(''));
    } catch (e) { try { ta.value = atob(raw) || ''; } catch (e2) { } }
  }

  function embedHtml(url) {
    url = (url || '').trim();
    var yt = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]{11})/);
    if (yt) return '<div class="mfbb-media-embed ratio ratio-16x9"><iframe src="https://www.youtube.com/embed/' + yt[1] + '" allowfullscreen loading="lazy"></iframe></div>';
    var dm = url.match(/dailymotion\.com\/(?:video\/|embed\/video\/)([a-zA-Z0-9]+)/);
    if (dm) return '<div class="mfbb-media-embed ratio ratio-16x9"><iframe src="https://www.dailymotion.com/embed/video/' + dm[1] + '" allowfullscreen loading="lazy"></iframe></div>';
    return '';
  }

  function uploadImage(file) {
    var fd = new FormData();
    fd.append('file', file, file.name);
    fd.append('_token', window.MEGAFORBB_UPLOAD_TOKEN || '');
    var url = window.MEGAFORBB_UPLOAD_URL || (BASE + '/upload/image');
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
      if (d && d.url) return d.url;
      throw new Error(d && d.error && d.error.message ? d.error.message : 'Upload failed');
    });
  }

  /* Emoji/smiley seçici: küçük modal. onPick(html). */
  function smileyPicker(onPick) {
    var old = document.getElementById('mfbb-ea-smileys'); if (old) old.remove();
    var box = document.createElement('div');
    box.id = 'mfbb-ea-smileys';
    box.setAttribute('role', 'dialog');
    box.style.cssText = 'position:fixed;inset:0;z-index:99999;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.4)';
    box.innerHTML = '<div style="background:#fff;border-radius:10px;max-width:360px;width:92%;max-height:70vh;overflow:auto;padding:12px"><div style="display:flex;justify-content:space-between;margin-bottom:8px"><b>' + esc(window.MEGAFORBB_SMILEY_TOOLTIP || 'Emoji / Smiley') + '</b><button type="button" data-x style="border:0;background:none;font-size:18px;cursor:pointer" aria-label="Close">×</button></div><div data-g style="display:flex;flex-wrap:wrap;gap:4px"></div></div>';
    document.body.appendChild(box);
    function close() { box.remove(); }
    box.addEventListener('click', function (e) { if (e.target === box || e.target.hasAttribute('data-x')) close(); });
    var grid = box.querySelector('[data-g]');
    function add(label, html, isImg) {
      var b = document.createElement('button'); b.type = 'button';
      b.style.cssText = 'border:1px solid #ddd;border-radius:6px;background:#fff;cursor:pointer;padding:3px;font-size:18px';
      if (isImg) { var im = document.createElement('img'); im.src = label; im.style.cssText = 'width:24px;height:24px'; b.appendChild(im); } else { b.textContent = label; }
      b.onclick = function () { close(); onPick(html); };
      grid.appendChild(b);
    }
    fetch(BASE + '/api/smileys', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
      (d.unicode || []).slice(0, 120).forEach(function (it) { var c = it.char || it.unicode_char || ''; if (c) add(c, esc(c), false); });
      (d.gifs || []).slice(0, 40).forEach(function (it) {
        var u = it.image_url || it.url || ''; if (!u) return;
        add(u, it.img_tag || esc((it.code || '').trim()), true);
      });
    }).catch(function () { grid.textContent = '…'; });
  }

  /* Ortak özel düğmeler: id => { tip, text(simge), run(api) }. api = { sel(), html(h), } */
  var CUSTOM = {
    quote: { tip: LANG.quote || 'Quote', text: '❝', run: function (a) { a.html('<blockquote class="mfbb-quote"><div class="mfbb-quote-body">' + (esc(a.sel()) || '&nbsp;') + '</div></blockquote><p></p>'); } },
    code: { tip: 'Code', text: '</>', run: function (a) { a.html('<code>' + (esc(a.sel()) || '&nbsp;') + '</code>&nbsp;'); } },
    codeblock: { tip: 'Code block', text: '{ }', run: function (a) { a.html('<pre class="mfbb-code-block"><code>' + (esc(a.sel()) || '&nbsp;') + '</code></pre><p></p>'); } },
    spoiler: { tip: LANG.spoiler_tooltip || 'Spoiler', text: '👁', run: function (a) { a.html('<details class="mfbb-spoiler"><summary>Spoiler</summary>' + (esc(a.sel()) || esc(LANG.spoiler_placeholder || 'Spoiler')) + '</details><p></p>'); } },
    secret: { tip: LANG.secret_tooltip || 'Guest-hidden content', text: '🔒', run: function (a) { a.html('[secret]' + (esc(a.sel()) || esc(LANG.secret_placeholder || 'Secret')) + '[/secret]'); } },
    media: { tip: LANG.media_embed || 'Video (YouTube, Dailymotion)', text: '▶', run: function (a) { var h = embedHtml(window.prompt(LANG.media_url_placeholder || 'YouTube / Dailymotion URL', 'https://')); if (h) a.html(h + '<p></p>'); } },
    smileys: { tip: window.MEGAFORBB_SMILEY_TOOLTIP || 'Emoji / Smiley', text: '🙂', run: function (a) { smileyPicker(function (h) { a.html(h); }); } }
  };

  function register(id, ta, impl) {
    var api = {
      getHTML: impl.get, getHtml: impl.get, setHTML: impl.set, setHtml: impl.set,
      focus: impl.focus, blur: function () { }, insertHTML: impl.insert,
      insertText: function (t) { /<[a-z!][\s\S]*>/i.test(t) ? impl.insert(t) : impl.insert(esc(t)); },
      replaceSelection: impl.insert, getSelectedText: selText,
      sync: function () { ta.value = impl.get(); }
    };
    window.MEGAFORBB_EDITORS[id] = api;
    ta.setAttribute('data-editor-ready', KIND);
    return api;
  }

  function wrapTextarea(ta) {
    var id = ta.id || ('editor-' + Math.random().toString(36).slice(2));
    ta.id = id;
    var wrap = document.createElement('div');
    wrap.className = 'mfbb-editor-wrap';
    wrap.id = 'mfbb-editor-wrap-' + id;
    ta.parentNode.insertBefore(wrap, ta);
    wrap.appendChild(ta);
    ta.removeAttribute('required');
    return id;
  }

  /* ---------- Jodit ---------- */
  var JODIT_MAP = { undo: 'undo', redo: 'redo', heading: 'paragraph', bold: 'bold', italic: 'italic', underline: 'underline', strike: 'strikethrough', color: 'brush', align: 'align', ul: 'ul', ol: 'ol', indent: 'indent', outdent: 'outdent', hr: 'hr', table: 'table', link: 'link', image: 'image', removeformat: 'eraser', source: 'source', fullscreen: 'fullscreen', sep: '|' };

  function initJodit(ta) {
    var id = wrapTextarea(ta);
    var J = window.Jodit;
    var holder = {};
    var buttons = [];
    TB.forEach(function (t) {
      if (JODIT_MAP[t]) { buttons.push(JODIT_MAP[t]); return; }
      var c = CUSTOM[t]; if (!c) return;
      var name = 'mfbb_' + t;
      if (J.modules && J.modules.Icon) J.modules.Icon.set(name, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><text x="12" y="17" font-size="14" text-anchor="middle" fill="currentColor">' + c.text.replace(/</g, '&lt;') + '</text></svg>');
      buttons.push({ name: name, icon: name, tooltip: c.tip, exec: function () { c.run({ sel: selText, html: function (h) { holder.j.s.insertHTML(h); holder.j.synchronizeValues(); } }); } });
    });
    var j = J.make(ta, {
      language: LOCALE, height: 320, minHeight: 200, buttons: buttons, buttonsMD: buttons, buttonsSM: buttons, buttonsXS: buttons,
      toolbarAdaptive: true, askBeforePasteHTML: false, defaultActionOnPaste: 'insert_clear_html', placeholder: ta.getAttribute('placeholder') || '',
      showCharsCounter: false, showWordsCounter: false, showXPathInStatusbar: false,
      uploader: {
        url: window.MEGAFORBB_UPLOAD_URL || (BASE + '/upload/image'), format: 'json', method: 'POST',
        filesVariableName: function () { return 'file'; },
        prepareData: function (fd) { fd.append('_token', window.MEGAFORBB_UPLOAD_TOKEN || ''); return fd; },
        isSuccess: function (r) { return !!(r && r.url); },
        getMessage: function (r) { return r && r.error && r.error.message ? r.error.message : ''; },
        process: function (r) { return { files: [r.url], path: '', baseurl: '', error: r && r.url ? 0 : 1, msg: '' }; }
      }
    });
    holder.j = j;
    register(id, ta, {
      get: function () { return j.value; }, set: function (h) { j.value = h || ''; },
      focus: function () { j.s.focus(); }, insert: function (h) { j.s.focus(); j.s.insertHTML(h); j.synchronizeValues(); }
    });
  }

  /* ---------- Summernote (lite) ---------- */
  var SN_MAP = { undo: 'undo', redo: 'redo', heading: 'style', bold: 'bold', italic: 'italic', underline: 'underline', strike: 'strikethrough', color: 'color', align: 'paragraph', ul: 'ul', ol: 'ol', hr: 'hr', table: 'table', link: 'link', image: 'picture', removeformat: 'clear', source: 'codeview', fullscreen: 'fullscreen' };

  function initSummernote(ta) {
    var $ = window.jQuery;
    var id = wrapTextarea(ta);
    var $ta = $(ta);
    var groups = [[]], names = {};
    function addTo(n) { groups[groups.length - 1].push(n); }
    var buttons = {};
    TB.forEach(function (t) {
      if (t === 'sep') { if (groups[groups.length - 1].length) groups.push([]); return; }
      if (SN_MAP[t]) { addTo(SN_MAP[t]); return; }
      var c = CUSTOM[t] || (t === 'indent' || t === 'outdent' ? { tip: t, text: t === 'indent' ? '→' : '←', run: null, cmd: 'editor.' + t } : null);
      if (!c) return;
      var name = 'mfbb_' + t;
      buttons[name] = function (context) {
        return $.summernote.ui.button({
          contents: '<span>' + esc(c.text) + '</span>', tooltip: c.tip,
          click: function () {
            if (c.cmd) { context.invoke(c.cmd); return; }
            c.run({ sel: selText, html: function (h) { context.invoke('editor.pasteHTML', h); } });
          }
        }).render();
      };
      addTo(name);
    });
    var toolbar = groups.filter(function (g) { return g.length; }).map(function (g, i) { return ['g' + i, g]; });
    $ta.summernote({
      lang: LOCALE === 'tr' ? 'tr-TR' : 'en-US', height: 320, minHeight: 200, placeholder: ta.getAttribute('placeholder') || '',
      toolbar: toolbar, buttons: buttons, disableDragAndDrop: false,
      callbacks: {
        onImageUpload: function (files) {
          Array.prototype.forEach.call(files, function (f) { uploadImage(f).then(function (u) { $ta.summernote('insertImage', u); }).catch(function (e) { console.warn('Editor image upload:', e.message); }); });
        },
        onChange: function (c) { ta.value = c; }
      }
    });
    register(id, ta, {
      get: function () { return $ta.summernote('code'); }, set: function (h) { $ta.summernote('code', h || ''); },
      focus: function () { $ta.summernote('focus'); }, insert: function (h) { $ta.summernote('focus'); $ta.summernote('pasteHTML', h); ta.value = $ta.summernote('code'); }
    });
  }

  function initAll() {
    document.querySelectorAll('textarea[data-editor]:not([data-editor-ready])').forEach(function (ta) {
      decodeInitial(ta);
      try {
        if (KIND === 'jodit' && window.Jodit) initJodit(ta);
        else if (KIND === 'summernote' && window.jQuery && window.jQuery.fn.summernote) initSummernote(ta);
      } catch (e) { console.warn('Editor init failed', e); ta.style.display = ''; }
    });
  }

  /* Gönderimden önce textarea'yı senkronla (hızlı gönderimde onChange gecikmesine karşı). */
  document.addEventListener('submit', function (e) {
    var f = e.target; if (!f || !f.querySelectorAll) return;
    f.querySelectorAll('textarea[data-editor-ready]').forEach(function (ta) { var ed = window.MEGAFORBB_EDITORS[ta.id]; if (ed && ed.sync) ed.sync(); });
  }, true);

  initAll();
  document.addEventListener('DOMContentLoaded', initAll);
  document.addEventListener('mfbb:page-loaded', initAll);   /* soft-nav */
  window.addEventListener('mfbb:content-updated', initAll);
  window.mfbbInitEditors = initAll;
})();
