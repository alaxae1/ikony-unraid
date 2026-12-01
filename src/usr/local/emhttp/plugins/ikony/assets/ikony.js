/*
 * Ikony - container icon manager for Unraid
 * Frontend (vanilla JS, no external dependencies; works in Safari, Firefox, Chrome).
 * Icons: Lucide (ISC License) – paths embedded below.
 */
(function () {
  'use strict';

  var root = document.getElementById('ikony-app');
  if (!root) return;
  var API = root.getAttribute('data-api');

  /* ------------------------------------------------------------ icons -- */
  var ICONS = {
    search: '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
    x: '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
    check: '<path d="M20 6 9 17l-5-5"/>',
    link: '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
    upload: '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" x2="12" y1="3" y2="15"/>',
    undo: '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/>',
    refresh: '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>',
    sliders: '<line x1="21" x2="14" y1="4" y2="4"/><line x1="10" x2="3" y1="4" y2="4"/><line x1="21" x2="12" y1="12" y2="12"/><line x1="8" x2="3" y1="12" y2="12"/><line x1="21" x2="16" y1="20" y2="20"/><line x1="12" x2="3" y1="20" y2="20"/><line x1="14" x2="14" y1="2" y2="6"/><line x1="8" x2="8" y1="10" y2="14"/><line x1="16" x2="16" y1="18" y2="22"/>',
    image: '<rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/>',
    alert: '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
    grid: '<rect width="7" height="7" x="3" y="3" rx="1"/><rect width="7" height="7" x="14" y="3" rx="1"/><rect width="7" height="7" x="14" y="14" rx="1"/><rect width="7" height="7" x="3" y="14" rx="1"/>',
    list: '<path d="M3 12h.01"/><path d="M3 18h.01"/><path d="M3 6h.01"/><path d="M8 12h13"/><path d="M8 18h13"/><path d="M8 6h13"/>',
    box: '<path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/>',
    layers: '<path d="m12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83Z"/><path d="m22 17.65-9.17 4.16a2 2 0 0 1-1.66 0L2 17.65"/><path d="m22 12.65-9.17 4.16a2 2 0 0 1-1.66 0L2 12.65"/>',
    package: '<path d="M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73z"/><path d="M12 22V12"/><path d="m3.3 7 7.703 4.734a2 2 0 0 0 1.994 0L20.7 7"/><path d="m7.5 4.27 9 5.15"/>',
    trash: '<path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/>',
    pencil: '<path d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z"/>',
    sparkles: '<path d="M9.937 15.5A2 2 0 0 0 8.5 14.063l-6.135-1.582a.5.5 0 0 1 0-.962L8.5 9.936A2 2 0 0 0 9.937 8.5l1.582-6.135a.5.5 0 0 1 .963 0L14.063 8.5A2 2 0 0 0 15.5 9.937l6.135 1.581a.5.5 0 0 1 0 .964L15.5 14.063a2 2 0 0 0-1.437 1.437l-1.582 6.135a.5.5 0 0 1-.963 0z"/>',
    clipboard: '<rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>'
  };
  function ic(name, cls) {
    return '<svg class="ik-ico' + (cls ? ' ' + cls : '') + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (ICONS[name] || '') + '</svg>';
  }

  /* ---------------------------------------------------------- helpers -- */
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function $(sel, ctx) { return (ctx || root).querySelector(sel); }
  function $$(sel, ctx) { return Array.prototype.slice.call((ctx || root).querySelectorAll(sel)); }
  function csrf() {
    if (typeof window.csrf_token === 'string' && window.csrf_token) return window.csrf_token;
    var el = document.querySelector('input[name="csrf_token"]');
    return el ? el.value : '';
  }
  function store(key, val) {
    try {
      if (val === undefined) return window.localStorage.getItem('ikony.' + key);
      window.localStorage.setItem('ikony.' + key, val);
    } catch (e) { /* storage unavailable (private mode) */ }
    return null;
  }

  function api(action, data, opts) {
    opts = opts || {};
    var init = { credentials: 'same-origin', headers: { 'Accept': 'application/json' } };
    var url = API + '?action=' + encodeURIComponent(action);
    if (data) {
      var fd = data instanceof FormData ? data : new FormData();
      if (!(data instanceof FormData)) {
        Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
      }
      fd.append('csrf_token', csrf());
      fd.append('action', action);
      init.method = 'POST';
      init.body = fd;
    }
    if (opts.signal) init.signal = opts.signal;
    return fetch(url, init).then(function (r) {
      return r.text().then(function (t) {
        var j;
        try { j = JSON.parse(t); } catch (e) {
          if (r.status === 403) throw mkErr('Odmowa dostępu (token CSRF / sesja wygasła) – odśwież stronę.');
          throw mkErr('Nieoczekiwana odpowiedź serwera (HTTP ' + r.status + ').');
        }
        if (!j.ok) { var err = mkErr(j.error || ('Błąd HTTP ' + r.status)); err.data = j; throw err; }
        return j;
      });
    }, function (e) {
      if (e && e.name === 'AbortError') throw e;
      throw mkErr('Brak połączenia z serwerem Unraid.');
    });
  }
  function mkErr(m) { var e = new Error(m); e.data = {}; return e; }

  /* ------------------------------------------------------------ toast -- */
  var toastBox = document.createElement('div');
  toastBox.className = 'ik-toasts ' + root.className.replace(/\bik-[^\s]*/g, '');
  document.body.appendChild(toastBox);
  function toast(msg, kind) {
    var t = document.createElement('div');
    t.className = 'ik-toast ik-toast-' + (kind || 'ok');
    t.setAttribute('role', kind === 'err' ? 'alert' : 'status');
    t.innerHTML = ic(kind === 'err' ? 'alert' : (kind === 'warn' ? 'alert' : 'check')) + '<span>' + esc(msg) + '</span>';
    toastBox.appendChild(t);
    setTimeout(function () { t.classList.add('ik-out'); }, kind === 'err' ? 7000 : 3800);
    setTimeout(function () { if (t.parentNode) t.parentNode.removeChild(t); }, kind === 'err' ? 7500 : 4300);
  }

  /* ------------------------------------------------------------ state -- */
  var S = {
    containers: [], orphans: [], env: null,
    filter: store('filter') || 'all',
    view: store('view') || 'grid',
    q: ''
  };
  var TYPE_LABEL = { native: 'Native', compose: 'Compose', other: 'Inny' };
  var TYPE_ICON = { native: 'box', compose: 'layers', other: 'package' };
  var SOURCE_LABEL = { search: 'wyszukiwarka', url: 'adres URL', upload: 'plik z dysku' };

  /* ----------------------------------------------------------- layout -- */
  root.innerHTML =
    '<div class="ik-bar ik-glass">' +
      '<div class="ik-title">' + ic('image') + '<div><h2>Ikony kontenerów</h2><p class="ik-sub" id="ik-stats">&nbsp;</p></div></div>' +
      '<div class="ik-tools">' +
        '<label class="ik-field ik-filter-q">' + ic('search') + '<input type="search" class="ik-input" id="ik-q" placeholder="Filtruj kontenery…" autocomplete="off"></label>' +
        '<div class="ik-seg" id="ik-filter" role="tablist">' +
          ['all:Wszystkie', 'native:Native', 'compose:Compose', 'other:Inne', 'custom:Własne'].map(function (p) {
            var a = p.split(':');
            return '<button type="button" class="ik-seg-btn" data-f="' + a[0] + '">' + a[1] + '</button>';
          }).join('') +
        '</div>' +
        '<div class="ik-seg ik-view" id="ik-view">' +
          '<button type="button" class="ik-seg-btn" data-v="grid" title="Kafelki" aria-label="Kafelki">' + ic('grid') + '</button>' +
          '<button type="button" class="ik-seg-btn" data-v="list" title="Lista" aria-label="Lista">' + ic('list') + '</button>' +
        '</div>' +
        '<button type="button" class="ik-btn ik-btn-ghost" id="ik-sync" title="Wymuś ponowne wstrzyknięcie wszystkich własnych ikon do cache Unraid">' + ic('refresh') + '<span>Synchronizuj</span></button>' +
        '<button type="button" class="ik-btn ik-btn-ghost" id="ik-settings-btn" title="Ustawienia">' + ic('sliders') + '<span>Ustawienia</span></button>' +
      '</div>' +
    '</div>' +
    '<div id="ik-notice"></div>' +
    '<div id="ik-list" class="ik-cards" aria-live="polite"></div>' +
    '<div id="ik-orphans"></div>' +
    '<p class="ik-foot" id="ik-foot"></p>';

  /* ------------------------------------------------------------ render -- */
  function load(silent) {
    if (!silent) $('#ik-list').innerHTML = '<div class="ik-empty"><span class="ik-spin"></span> Wczytywanie kontenerów…</div>';
    return api('list').then(function (j) {
      S.containers = j.containers; S.orphans = j.orphans; S.env = j.env;
      render();
    }).catch(function (e) {
      $('#ik-list').innerHTML = '<div class="ik-empty ik-error">' + ic('alert') + '<div><strong>Nie można wczytać kontenerów</strong><br>' + esc(e.message) +
        '</div><button type="button" class="ik-btn" id="ik-retry">' + ic('refresh') + '<span>Spróbuj ponownie</span></button></div>';
      var b = $('#ik-retry'); if (b) b.onclick = function () { load(); };
    });
  }

  function matches(c) {
    if (S.filter === 'custom' && !c.custom) return false;
    if (S.filter !== 'all' && S.filter !== 'custom' && c.type !== S.filter) return false;
    if (S.q) {
      var q = S.q.toLowerCase();
      return (c.name + ' ' + c.image + ' ' + (c.project || '')).toLowerCase().indexOf(q) !== -1;
    }
    return true;
  }

  function iconSrc(c) { return c.icon || (S.env && S.env.question) || ''; }

  function render() {
    var list = S.containers.filter(matches);
    var counts = { all: S.containers.length, native: 0, compose: 0, other: 0, custom: 0 };
    S.containers.forEach(function (c) { counts[c.type]++; if (c.custom) counts.custom++; });
    $('#ik-stats').textContent = counts.all + ' kontenerów · ' + counts.custom + ' z własną ikoną · ' +
      counts.native + ' native · ' + counts.compose + ' compose' + (counts.other ? ' · ' + counts.other + ' inne' : '');

    $$('#ik-filter .ik-seg-btn').forEach(function (b) {
      var f = b.getAttribute('data-f');
      b.classList.toggle('ik-on', f === S.filter);
      b.setAttribute('aria-selected', f === S.filter ? 'true' : 'false');
      b.innerHTML = b.textContent.replace(/\s*\d+$/, '') + ' <em>' + counts[f] + '</em>';
    });
    $$('#ik-view .ik-seg-btn').forEach(function (b) { b.classList.toggle('ik-on', b.getAttribute('data-v') === S.view); });

    var unsynced = S.containers.filter(function (c) { return c.custom && !c.synced; });
    $('#ik-notice').innerHTML = unsynced.length
      ? '<div class="ik-note ik-glass">' + ic('alert') + '<span>' + unsynced.length + ' ' + plural(unsynced.length, 'ikona nie jest', 'ikony nie są', 'ikon nie jest') +
        ' zsynchronizowana z cache Unraid (np. po odtworzeniu docker.img).</span><button type="button" class="ik-btn ik-btn-sm" data-act="sync">' + ic('refresh') + '<span>Napraw teraz</span></button></div>'
      : '';
    if (S.env && !S.env.caps.gd) {
      $('#ik-notice').innerHTML += '<div class="ik-note ik-glass">' + ic('alert') + '<span>Brak rozszerzenia PHP GD – obsługiwane będą tylko pliki PNG (bez skalowania).</span></div>';
    }

    var box = $('#ik-list');
    box.className = S.view === 'list' ? 'ik-rows' : 'ik-cards';
    if (!list.length) {
      box.innerHTML = '<div class="ik-empty">' + ic('search') + ' ' + (S.containers.length ? 'Brak kontenerów pasujących do filtra.' : 'Nie znaleziono żadnych kontenerów.') + '</div>';
    } else {
      box.innerHTML = list.map(card).join('');
    }

    var orph = $('#ik-orphans');
    orph.innerHTML = S.orphans.length
      ? '<details class="ik-orph ik-glass"><summary>' + S.orphans.length + ' ' + plural(S.orphans.length, 'zapisana ikona', 'zapisane ikony', 'zapisanych ikon') + ' bez istniejącego kontenera</summary><div class="ik-orph-list">' +
        S.orphans.map(function (o) {
          return '<div class="ik-orph-item"><img src="' + esc(o.icon) + '" alt="" loading="lazy"><span>' + esc(o.name) + '</span>' +
            '<button type="button" class="ik-btn ik-btn-sm ik-btn-ghost" data-act="forget" data-name="' + esc(o.name) + '" title="Usuń zapisaną ikonę">' + ic('trash') + '</button></div>';
        }).join('') + '</div><p class="ik-hint">Ikona zostanie automatycznie użyta ponownie, jeśli utworzysz kontener o tej samej nazwie.</p></details>'
      : '';

    if (S.env) {
      $('#ik-foot').innerHTML = 'Ikony v' + esc(S.env.version) + ' · ikony zapisywane na pendrive w <code>/boot/config/plugins/ikony/icons/</code>';
    }
  }

  function plural(n, one, few, many) {
    if (n === 1) return one;
    var d = n % 10, h = n % 100;
    return (d >= 2 && d <= 4 && (h < 12 || h > 14)) ? few : many;
  }

  function card(c) {
    var badges = '<span class="ik-badge ik-t-' + c.type + '" title="' + esc(typeHint(c)) + '">' + ic(TYPE_ICON[c.type]) + TYPE_LABEL[c.type] + '</span>';
    if (c.custom) badges += '<span class="ik-badge ik-custom" title="Źródło: ' + esc(SOURCE_LABEL[c.source] || 'własne') + '">' + ic('sparkles') + 'Własna</span>';
    if (c.custom && !c.synced) badges += '<span class="ik-badge ik-warn" title="Cache Unraid różni się od kopii na pendrive">' + ic('alert') + 'Brak sync.</span>';
    return '<article class="ik-card" data-name="' + esc(c.name) + '">' +
      '<div class="ik-icon"><img src="' + esc(iconSrc(c)) + '" alt="" loading="lazy" onerror="this.onerror=null;this.src=\'' + esc(S.env ? S.env.question : '') + '\'">' +
        '<i class="ik-dot ' + (c.running ? 'ik-run' : 'ik-stop') + '" title="' + (c.running ? 'Uruchomiony' : 'Zatrzymany') + '"></i></div>' +
      '<div class="ik-meta"><h3 title="' + esc(c.name) + '">' + esc(c.name) + '</h3>' +
        '<p class="ik-img" title="' + esc(c.image) + '">' + esc(c.image) + '</p>' +
        '<div class="ik-badges">' + badges + '</div></div>' +
      '<div class="ik-actions">' +
        '<button type="button" class="ik-btn ik-btn-primary" data-act="edit" data-name="' + esc(c.name) + '">' + ic('pencil') + '<span>Zmień ikonę</span></button>' +
        '<button type="button" class="ik-btn ik-btn-ghost" data-act="restore" data-name="' + esc(c.name) + '"' + (c.custom ? '' : ' disabled') +
          ' title="Przywróć domyślną ikonę">' + ic('undo') + '<span>Przywróć</span></button>' +
      '</div></article>';
  }

  function typeHint(c) {
    if (c.type === 'native') return c.template ? 'Szablon dockerMan: ' + c.template : 'Kontener dockerMan bez szablonu użytkownika';
    if (c.type === 'compose') return 'Docker Compose' + (c.project ? ' – projekt: ' + c.project : '');
    return 'Kontener utworzony poza Unraid (brak szablonu XML)';
  }

  function find(name) {
    for (var i = 0; i < S.containers.length; i++) if (S.containers[i].name === name) return S.containers[i];
    return null;
  }

  /* ------------------------------------------------------------ events -- */
  root.addEventListener('click', function (ev) {
    var t = ev.target.closest('[data-act],[data-f],[data-v]');
    if (!t || !root.contains(t) || t.disabled) return;
    if (t.hasAttribute('data-f')) { S.filter = t.getAttribute('data-f'); store('filter', S.filter); render(); return; }
    if (t.hasAttribute('data-v')) { S.view = t.getAttribute('data-v'); store('view', S.view); render(); return; }
    var act = t.getAttribute('data-act'), name = t.getAttribute('data-name');
    if (act === 'edit') openEditor(find(name));
    else if (act === 'restore') restore(name, t);
    else if (act === 'forget') forget(name, t);
    else if (act === 'sync') sync(t);
  });
  $('#ik-q').addEventListener('input', function () { S.q = this.value.trim(); render(); });
  $('#ik-sync').addEventListener('click', function () { sync(this); });
  $('#ik-settings-btn').addEventListener('click', openSettings);

  function busy(btn, on) {
    if (!btn) return;
    btn.disabled = on;
    btn.classList.toggle('ik-busy', on);
  }

  function restore(name, btn) {
    busy(btn, true);
    api('restore', { name: name }).then(function (j) {
      (j.warnings || []).forEach(function (w) { toast(w, 'warn'); });
      toast('Przywrócono domyślną ikonę: ' + name);
      return load(true);
    }).catch(function (e) { toast(e.message, 'err'); busy(btn, false); });
  }

  function forget(name, btn) {
    busy(btn, true);
    api('forget', { name: name }).then(function () {
      toast('Usunięto zapisaną ikonę: ' + name);
      return load(true);
    }).catch(function (e) { toast(e.message, 'err'); busy(btn, false); });
  }

  function sync(btn) {
    busy(btn, true);
    api('sync', {}).then(function (j) {
      var s = j.sync;
      toast(s.fixed ? 'Naprawiono ' + s.fixed + ' wpis(ów) cache (sprawdzono ' + s.checked + ').' : 'Wszystkie ikony (' + s.checked + ') są zsynchronizowane.');
      return load(true);
    }).catch(function (e) { toast(e.message, 'err'); }).then(function () { busy(btn, false); });
  }

  /* ------------------------------------------------------------- modal -- */
  var modal = null, lastFocus = null;
  function openModal(html, cls) {
    closeModal();
    lastFocus = document.activeElement;
    modal = document.createElement('div');
    modal.className = 'ik-overlay ' + root.className.replace(/\bik-[^\s]*/g, '');
    modal.innerHTML = '<div class="ik-modal ik-glass ' + (cls || '') + '" role="dialog" aria-modal="true">' + html + '</div>';
    document.body.appendChild(modal);
    document.body.classList.add('ik-noscroll');
    modal.addEventListener('mousedown', function (e) { if (e.target === modal) closeModal(); });
    $$('[data-close]', modal).forEach(function (b) { b.addEventListener('click', closeModal); });
    requestAnimationFrame(function () { modal.classList.add('ik-in'); });
    return modal;
  }
  function closeModal() {
    if (!modal) return;
    if (modal._abort) modal._abort.abort();
    document.removeEventListener('paste', onPaste);
    modal.parentNode.removeChild(modal);
    modal = null;
    document.body.classList.remove('ik-noscroll');
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && modal) closeModal(); });

  /* ----------------------------------------------------------- editor -- */
  var current = null;
  function openEditor(c) {
    if (!c) return;
    current = c;
    var tab = store('tab') || 'search';
    var m = openModal(
      '<div class="ik-mh">' +
        '<div class="ik-mh-icon"><img src="' + esc(iconSrc(c)) + '" alt=""></div>' +
        '<div class="ik-mh-t"><h3>Zmień ikonę</h3><p>' + esc(c.name) + ' <span class="ik-badge ik-t-' + c.type + '">' + TYPE_LABEL[c.type] + '</span></p></div>' +
        '<button type="button" class="ik-icon-btn" data-close aria-label="Zamknij">' + ic('x') + '</button>' +
      '</div>' +
      '<nav class="ik-tabs" role="tablist">' +
        '<button type="button" class="ik-tab" data-tab="search">' + ic('search') + '<span>Wyszukaj</span></button>' +
        '<button type="button" class="ik-tab" data-tab="url">' + ic('link') + '<span>Z adresu URL</span></button>' +
        '<button type="button" class="ik-tab" data-tab="upload">' + ic('upload') + '<span>Z dysku</span></button>' +
      '</nav>' +
      '<section class="ik-pane" data-pane="search">' +
        '<form class="ik-row" id="ik-sform"><label class="ik-field ik-grow">' + ic('search') +
          '<input type="search" class="ik-input" id="ik-sq" value="' + esc(c.app || c.name) + '" placeholder="np. plex, nextcloud, jellyfin" autocomplete="off"></label>' +
          '<button type="submit" class="ik-btn ik-btn-primary">' + ic('search') + '<span>Szukaj ikony</span></button></form>' +
        '<p class="ik-hint">Kliknij ikonę, aby ją od razu zastosować. Źródła: ' + esc((S.env.settings.SOURCES || '').split(',').map(srcLabel).join(', ') || 'brak – włącz w ustawieniach') + '.</p>' +
        '<div class="ik-results" id="ik-results"></div>' +
      '</section>' +
      '<section class="ik-pane" data-pane="url">' +
        '<form id="ik-uform"><label class="ik-field">' + ic('link') +
          '<input type="url" class="ik-input" id="ik-url" placeholder="https://example.com/logo.png" autocomplete="off" required></label>' +
          '<div class="ik-preview-row"><div class="ik-preview" id="ik-upv">' + ic('image') + '</div>' +
          '<p class="ik-hint">Bezpośredni link do pliku PNG, JPG, SVG, WEBP lub GIF (maks. 5 MB). Serwer pobierze plik, sprawdzi go i przeskaluje do ' + esc(S.env.settings.ICON_SIZE) + '×' + esc(S.env.settings.ICON_SIZE) + ' px PNG.</p></div>' +
          '<div class="ik-mfoot"><button type="submit" class="ik-btn ik-btn-primary">' + ic('check') + '<span>Pobierz i zastosuj</span></button></div></form>' +
      '</section>' +
      '<section class="ik-pane" data-pane="upload">' +
        '<label class="ik-drop" id="ik-drop" tabindex="0">' +
          '<input type="file" id="ik-file" accept=".png,.jpg,.jpeg,.gif,.webp,.bmp,.svg,image/png,image/jpeg,image/gif,image/webp,image/bmp,image/svg+xml" hidden>' +
          '<div class="ik-preview ik-preview-lg" id="ik-fpv">' + ic('upload') + '</div>' +
          '<strong id="ik-fname">Przeciągnij plik tutaj lub kliknij, aby wybrać</strong>' +
          '<span class="ik-hint">PNG, JPG, GIF, WEBP, BMP lub SVG · maks. 5 MB · możesz też wkleić obraz ze schowka (' + (navigator.platform.indexOf('Mac') === 0 ? '⌘' : 'Ctrl') + '+V)</span>' +
        '</label>' +
        '<div class="ik-mfoot"><button type="button" class="ik-btn ik-btn-primary" id="ik-fapply" disabled>' + ic('upload') + '<span>Wgraj i zastosuj</span></button></div>' +
      '</section>' +
      '<div class="ik-mstatus" id="ik-mstatus" aria-live="polite"></div>',
      'ik-editor'
    );

    $$('.ik-tab', m).forEach(function (b) { b.addEventListener('click', function () { showTab(b.getAttribute('data-tab')); }); });
    showTab(tab);

    // search
    $('#ik-sform', m).addEventListener('submit', function (e) { e.preventDefault(); runSearch(); });
    $('#ik-results', m).addEventListener('click', function (e) {
      var tile = e.target.closest('.ik-res');
      if (!tile || tile.classList.contains('ik-busy')) return;
      applyAction('apply_search', { name: c.name, url: tile.getAttribute('data-url') }, tile);
    });
    if (tab === 'search') runSearch();

    // url
    var urlIn = $('#ik-url', m), pvTimer;
    urlIn.addEventListener('input', function () {
      clearTimeout(pvTimer);
      pvTimer = setTimeout(function () { previewUrl(urlIn.value.trim()); }, 350);
    });
    $('#ik-uform', m).addEventListener('submit', function (e) {
      e.preventDefault();
      var v = urlIn.value.trim();
      if (!/^https?:\/\//i.test(v)) { status('Adres musi zaczynać się od http:// lub https://', 'err'); return; }
      applyAction('apply_url', { name: c.name, url: v }, e.submitter || $('#ik-uform button', m));
    });

    // upload
    var fileIn = $('#ik-file', m), drop = $('#ik-drop', m);
    fileIn.addEventListener('change', function () { if (fileIn.files[0]) pickFile(fileIn.files[0]); });
    ['dragenter', 'dragover'].forEach(function (t) {
      drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.add('ik-over'); });
    });
    ['dragleave', 'drop'].forEach(function (t) {
      drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.remove('ik-over'); });
    });
    drop.addEventListener('drop', function (e) {
      var f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
      if (f) pickFile(f);
    });
    drop.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fileIn.click(); } });
    $('#ik-fapply', m).addEventListener('click', function () { uploadPicked(this); });
    document.addEventListener('paste', onPaste);
  }

  function srcLabel(id) {
    var l = (S.env.sources || []).filter(function (s) { return s.id === id; })[0];
    return l ? l.label : id;
  }

  function showTab(tab) {
    if (!modal) return;
    store('tab', tab);
    $$('.ik-tab', modal).forEach(function (b) {
      var on = b.getAttribute('data-tab') === tab;
      b.classList.toggle('ik-on', on);
      b.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    $$('.ik-pane', modal).forEach(function (p) { p.hidden = p.getAttribute('data-pane') !== tab; });
    status('');
    var focus = { search: '#ik-sq', url: '#ik-url', upload: '#ik-drop' }[tab];
    var el = $(focus, modal);
    if (el) setTimeout(function () { el.focus(); }, 30);
    if (tab === 'search' && !$('#ik-results', modal).children.length) runSearch();
  }

  function status(msg, kind) {
    if (!modal) return;
    var s = $('#ik-mstatus', modal);
    s.className = 'ik-mstatus' + (kind ? ' ik-' + kind : '');
    s.innerHTML = msg ? ((kind === 'err' ? ic('alert') : (kind === 'busy' ? '<span class="ik-spin"></span>' : '')) + '<span>' + esc(msg) + '</span>') : '';
  }

  var searchCtl = null;
  function runSearch() {
    if (!modal) return;
    var q = $('#ik-sq', modal).value.trim();
    var box = $('#ik-results', modal);
    if (q.length < 2) { box.innerHTML = '<div class="ik-empty">Wpisz co najmniej 2 znaki.</div>'; return; }
    if (searchCtl && searchCtl.abort) searchCtl.abort();
    searchCtl = window.AbortController ? new AbortController() : null;
    modal._abort = searchCtl;
    box.innerHTML = skeleton(12);
    api('search', { q: q }, { signal: searchCtl && searchCtl.signal }).then(function (j) {
      if (!modal) return;
      var warn = Object.keys(j.errors || {}).map(function (k) { return j.errors[k]; });
      if (j.stale && j.stale.length) warn.push('Brak internetu – użyto zapisanego indeksu (' + j.stale.map(srcLabel).join(', ') + ').');
      if (!j.results.length) {
        box.innerHTML = '<div class="ik-empty">' + ic('search') + ' Brak wyników dla „' + esc(j.query) + '”. Spróbuj krótszej lub innej nazwy (np. nazwy aplikacji zamiast kontenera).</div>';
      } else {
        box.innerHTML = j.results.map(function (r) {
          return '<button type="button" class="ik-res" data-url="' + esc(r.url) + '" title="' + esc(r.name + ' – ' + r.label) + '">' +
            '<span class="ik-res-img"><img src="' + esc(r.url) + '" alt="" loading="lazy" onerror="this.closest(\'.ik-res\').classList.add(\'ik-broken\')"></span>' +
            '<span class="ik-res-name">' + esc(r.slug) + '</span><span class="ik-res-src ik-src-' + esc(r.source) + '">' + esc(r.source) + '</span></button>';
        }).join('');
      }
      if (warn.length) status(warn.join(' '), j.results.length ? 'warn' : 'err');
      else status('');
    }).catch(function (e) {
      if (e && e.name === 'AbortError') return;
      box.innerHTML = '<div class="ik-empty ik-error">' + ic('alert') + ' ' + esc(e.message) + '</div>';
    });
  }

  function skeleton(n) {
    var s = '';
    for (var i = 0; i < n; i++) s += '<div class="ik-res ik-skel"><span class="ik-res-img"></span><span class="ik-res-name">&nbsp;</span></div>';
    return s;
  }

  function previewUrl(v) {
    if (!modal) return;
    var pv = $('#ik-upv', modal);
    if (!/^https?:\/\/.+/i.test(v)) { pv.innerHTML = ic('image'); pv.classList.remove('ik-bad'); return; }
    var img = new Image();
    img.referrerPolicy = 'no-referrer';
    img.onload = function () { pv.innerHTML = ''; pv.appendChild(img); pv.classList.remove('ik-bad'); };
    img.onerror = function () { pv.innerHTML = ic('alert'); pv.classList.add('ik-bad'); pv.title = 'Przeglądarka nie może wyświetlić podglądu – serwer i tak spróbuje pobrać plik.'; };
    img.src = v;
  }

  /* --- upload / clipboard --- */
  var picked = null;
  function onPaste(e) {
    if (!modal) return;
    var items = (e.clipboardData && e.clipboardData.items) || [];
    for (var i = 0; i < items.length; i++) {
      if (items[i].kind === 'file' && /^image\//.test(items[i].type)) {
        var f = items[i].getAsFile();
        if (f) { showTab('upload'); pickFile(f); e.preventDefault(); return; }
      }
    }
  }
  function pickFile(f) {
    if (!modal) return;
    var ok = /\.(png|jpe?g|gif|webp|bmp|svg)$/i.test(f.name || '') || /^image\/(png|jpeg|gif|webp|bmp|svg\+xml)$/.test(f.type);
    if (!ok) { status('Nieobsługiwany format pliku. Dozwolone: PNG, JPG, GIF, WEBP, BMP, SVG.', 'err'); return; }
    if (f.size > 5 * 1048576) { status('Plik jest za duży (limit 5 MB).', 'err'); return; }
    picked = f;
    $('#ik-fname', modal).textContent = (f.name || 'obraz ze schowka') + ' · ' + Math.max(1, Math.round(f.size / 1024)) + ' KB';
    var pv = $('#ik-fpv', modal), url = URL.createObjectURL(f), img = new Image();
    img.onload = function () { pv.innerHTML = ''; pv.appendChild(img); };
    img.onerror = function () { pv.innerHTML = ic('alert'); status('Nie można odczytać obrazu – plik może być uszkodzony.', 'err'); };
    img.src = url;
    $('#ik-fapply', modal).disabled = false;
    status('');
  }
  function isSvg(f) { return /\.svg$/i.test(f.name || '') || f.type === 'image/svg+xml'; }

  function uploadPicked(btn) {
    if (!picked || !current) return;
    if (isSvg(picked)) {
      var reader = new FileReader();
      reader.onload = function () { rasterAndApply(String(reader.result), 'upload', '', btn); };
      reader.onerror = function () { status('Nie można odczytać pliku.', 'err'); };
      reader.readAsText(picked);
      return;
    }
    var fd = new FormData();
    fd.append('name', current.name);
    fd.append('icon', picked, picked.name || 'clipboard.png');
    applyAction('upload', fd, btn);
  }

  /** Rasterise SVG in the browser (used when the server has no SVG library). */
  function rasterize(svgText) {
    var size = parseInt(S.env.settings.ICON_SIZE, 10) || 256;
    return new Promise(function (resolve, reject) {
      var blob = new Blob([svgText], { type: 'image/svg+xml' });
      var url = URL.createObjectURL(blob);
      var img = new Image();
      img.onload = function () {
        try {
          var w = img.naturalWidth || size, h = img.naturalHeight || size;
          var scale = Math.min(size / w, size / h);
          var cw = Math.round(w * scale), ch = Math.round(h * scale);
          var cv = document.createElement('canvas');
          cv.width = size; cv.height = size;
          var ctx = cv.getContext('2d');
          ctx.imageSmoothingQuality = 'high';
          ctx.drawImage(img, Math.round((size - cw) / 2), Math.round((size - ch) / 2), cw, ch);
          URL.revokeObjectURL(url);
          resolve(cv.toDataURL('image/png'));
        } catch (e) { reject(mkErr('Nie udało się przekonwertować SVG w przeglądarce.')); }
      };
      img.onerror = function () { URL.revokeObjectURL(url); reject(mkErr('Plik SVG jest uszkodzony lub nieobsługiwany.')); };
      img.src = url;
    });
  }

  function rasterAndApply(svgText, source, sourceUrl, btn) {
    status('Konwersja SVG → PNG w przeglądarce…', 'busy');
    rasterize(svgText).then(function (data) {
      applyAction('apply_data', { name: current.name, data: data, source: source, source_url: sourceUrl || '' }, btn);
    }).catch(function (e) { status(e.message, 'err'); });
  }

  function b64ToText(b64) {
    var bin = atob(b64), bytes = new Uint8Array(bin.length);
    for (var i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
    return new TextDecoder('utf-8').decode(bytes);
  }

  function applyAction(action, data, btn) {
    if (!current) return;
    var name = current.name;
    busy(btn, true);
    status('Zapisywanie ikony…', 'busy');
    api(action, data).then(function (j) {
      (j.warnings || []).forEach(function (w) { toast(w, 'warn'); });
      toast('Zmieniono ikonę: ' + name);
      closeModal();
      return load(true);
    }).catch(function (e) {
      busy(btn, false);
      if (e.data && e.data.needs_raster && e.data.svg) {
        rasterAndApply(b64ToText(e.data.svg), e.data.source || 'url', e.data.source_url || '', btn);
        return;
      }
      status(e.message, 'err');
    });
  }

  /* --------------------------------------------------------- settings -- */
  function openSettings() {
    if (!S.env) return;
    var st = S.env.settings, caps = S.env.caps;
    var enabled = (st.SOURCES || '').split(',');
    var m = openModal(
      '<div class="ik-mh"><div class="ik-mh-icon">' + ic('sliders') + '</div><div class="ik-mh-t"><h3>Ustawienia</h3><p>Ikony v' + esc(S.env.version) + '</p></div>' +
      '<button type="button" class="ik-icon-btn" data-close aria-label="Zamknij">' + ic('x') + '</button></div>' +
      '<form id="ik-setf" class="ik-set">' +
        row('Rozmiar zapisywanych ikon', sel('ICON_SIZE', [['128', '128 × 128 px'], ['256', '256 × 256 px (zalecane)'], ['512', '512 × 512 px']], st.ICON_SIZE), 'Ikony są skalowane z zachowaniem proporcji i przezroczystości.') +
        row('Aktualizuj szablony XML (Native)', sel('UPDATE_TEMPLATES', [['yes', 'Tak (zalecane)'], ['no', 'Nie']], st.UPDATE_TEMPLATES), 'Zapisuje ikonę w znaczniku &lt;Icon&gt; szablonu użytkownika, dzięki czemu przetrwa edycję/aktualizację kontenera.') +
        row('Wartość &lt;Icon&gt; w szablonie', sel('TEMPLATE_ICON_MODE', [['auto', 'Automatycznie'], ['local', 'Zawsze plik lokalny (file://)'], ['remote', 'Adres źródłowy, gdy dostępny']], st.TEMPLATE_ICON_MODE), 'Automatycznie: link źródłowy dla PNG, plik z pendrive dla SVG/uploadu.') +
        row('Źródła wyszukiwania', (S.env.sources || []).map(function (s) {
          return '<label class="ik-check"><input type="checkbox" name="SOURCES[]" value="' + esc(s.id) + '"' + (enabled.indexOf(s.id) !== -1 ? ' checked' : '') + '><span>' + esc(s.label) + '</span></label>';
        }).join(''), 'Indeksy są pobierane raz na 24 h i przechowywane w RAM.') +
        row('Serwer plików ikon', sel('CDN', [['github', 'GitHub (raw.githubusercontent.com)'], ['jsdelivr', 'jsDelivr CDN']], st.CDN), '') +
        row('Liczba wyników', sel('MAX_RESULTS', [['24', '24'], ['60', '60'], ['120', '120']], st.MAX_RESULTS), '') +
        row('Okresowa kontrola cache', sel('AUTO_SYNC', [['yes', 'Włączona'], ['no', 'Wyłączona']], st.AUTO_SYNC) + ' ' +
          sel('SYNC_INTERVAL', [['10', 'co 10 min'], ['15', 'co 15 min'], ['30', 'co 30 min'], ['60', 'co 60 min']], st.SYNC_INTERVAL), 'Zadanie cron przywraca ikony, jeśli Unraid je usunie (np. po odtworzeniu docker.img lub restarcie usługi Docker).') +
        '<div class="ik-caps">Możliwości serwera: ' + cap('PHP GD', caps.gd) + cap('WEBP', caps.webp) + cap('Imagick SVG', caps.imagick) + cap('rsvg-convert', caps.rsvg) +
          (!caps.imagick && !caps.rsvg ? '<span class="ik-hint"> SVG konwertowane w przeglądarce.</span>' : '') + '</div>' +
        '<div class="ik-mfoot">' +
          '<button type="button" class="ik-btn ik-btn-ghost" id="ik-reindex">' + ic('refresh') + '<span>Odśwież indeksy ikon</span></button>' +
          '<span class="ik-grow"></span>' +
          '<button type="button" class="ik-btn ik-btn-ghost" data-close>Anuluj</button>' +
          '<button type="submit" class="ik-btn ik-btn-primary">' + ic('check') + '<span>Zapisz</span></button>' +
        '</div>' +
      '</form><div class="ik-mstatus" id="ik-mstatus"></div>',
      'ik-settings'
    );
    $('#ik-setf', m).addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(this), srcs = fd.getAll('SOURCES[]');
      fd.delete('SOURCES[]');
      fd.append('SOURCES', srcs.join(','));
      var btn = e.submitter || $('#ik-setf button[type=submit]', m);
      busy(btn, true);
      api('settings', fd).then(function (j) {
        S.env.settings = j.settings;
        toast('Zapisano ustawienia.');
        closeModal();
      }).catch(function (err) { status(err.message, 'err'); busy(btn, false); });
    });
    $('#ik-reindex', m).addEventListener('click', function () {
      var btn = this;
      busy(btn, true);
      status('Pobieranie indeksów ikon…', 'busy');
      api('refresh_index', {}).then(function (j) {
        var parts = Object.keys(j.indexes).map(function (k) {
          var v = j.indexes[k];
          return srcLabel(k) + ': ' + (typeof v === 'number' ? v + ' ikon' : v);
        });
        status(parts.join(' · '), 'ok');
      }).catch(function (err) { status(err.message, 'err'); }).then(function () { busy(btn, false); });
    });
  }
  function row(label, ctl, hint) {
    return '<div class="ik-set-row"><div class="ik-set-l">' + label + '</div><div class="ik-set-c">' + ctl + (hint ? '<p class="ik-hint">' + hint + '</p>' : '') + '</div></div>';
  }
  function sel(name, opts, val) {
    return '<select class="ik-select" name="' + name + '">' + opts.map(function (o) {
      return '<option value="' + o[0] + '"' + (String(val) === o[0] ? ' selected' : '') + '>' + o[1] + '</option>';
    }).join('') + '</select>';
  }
  function cap(label, on) {
    return '<span class="ik-cap ' + (on ? 'ik-cap-on' : 'ik-cap-off') + '">' + ic(on ? 'check' : 'x') + label + '</span>';
  }

  load();
})();
