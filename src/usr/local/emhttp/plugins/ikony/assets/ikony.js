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
    pulse: '<path d="M22 12h-2.48a2 2 0 0 0-1.93 1.46l-2.35 8.36a.25.25 0 0 1-.48 0L9.24 2.18a.25.25 0 0 0-.48 0l-2.35 8.36A2 2 0 0 1 4.49 12H2"/>',
    database: '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5V19A9 3 0 0 0 21 19V5"/><path d="M3 12A9 3 0 0 0 21 12"/>',
    info: '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
    copy: '<rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/>',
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
      // JSON, never multipart/form-data: on Unraid 7.4.x a multipart POST hangs in nginx's
      // auth_request (php-fpm waits for a body that is never forwarded) and ends in a 504.
      var body = {};
      Object.keys(data).forEach(function (k) { body[k] = data[k]; });
      body.action = action;
      init.method = 'POST';
      init.headers['Content-Type'] = 'application/json';
      init.headers['X-CSRF-Token'] = csrf();
      init.body = JSON.stringify(body);
    }
    // Client-side timeout: never leave the user looking at a spinner forever.
    var timer = null, timedOut = false;
    if (opts.timeout && window.AbortController) {
      var ctl = new AbortController();
      if (opts.signal) {
        if (opts.signal.aborted) ctl.abort();
        else opts.signal.addEventListener('abort', function () { ctl.abort(); });
      }
      timer = setTimeout(function () { timedOut = true; ctl.abort(); }, opts.timeout);
      init.signal = ctl.signal;
    } else if (opts.signal) {
      init.signal = opts.signal;
    }
    function done() { if (timer) clearTimeout(timer); }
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
    }).then(function (j) { done(); return j; }, function (e) {
      done();
      if (e && e.name === 'AbortError') {
        if (!timedOut) throw e;
        var te = mkErr('Serwer Unraid nie odpowiedział w ciągu ' + Math.round(opts.timeout / 1000) + ' s.');
        te.timeout = true;
        te.data = { network: true };
        throw te;
      }
      if (e && e.ik) throw e;
      throw mkErr('Brak połączenia z serwerem Unraid.');
    });
  }
  function mkErr(m) { var e = new Error(m); e.data = {}; e.ik = true; return e; }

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
  var SOURCE_LABEL = { search: 'wyszukiwarka', url: 'adres URL', upload: 'plik z dysku', auto: 'dobrana automatycznie', repair: 'naprawiony plik ikony' };
  var VIA_LABEL = { label: 'etykieta kontenera', template: 'szablon XML', svg: 'SVG', jpeg: 'JPEG', gif: 'GIF', webp: 'WEBP', bmp: 'BMP' };
  function viaText(c) {
    var v = c.via || '';
    if (v.indexOf('catalog:') === 0) return 'katalog ' + v.slice(8);
    return VIA_LABEL[v] || v;
  }

  /* ----------------------------------------------------------- layout -- */
  root.innerHTML =
    '<div class="ik-head">' +
      '<div class="ik-title">' + ic('image') + '<div><h2>Ikony kontenerów</h2><p class="ik-sub" id="ik-stats">&nbsp;</p></div></div>' +
      '<nav class="ik-nav" id="ik-nav" role="tablist">' +
        '<button type="button" class="ik-nav-btn" data-page="containers">' + ic('grid') + '<span>Kontenery</span></button>' +
        '<button type="button" class="ik-nav-btn" data-page="settings">' + ic('sliders') + '<span>Ustawienia</span></button>' +
        '<button type="button" class="ik-nav-btn" data-page="diag">' + ic('pulse') + '<span>Diagnostyka</span></button>' +
      '</nav>' +
    '</div>' +
    '<section class="ik-page" data-page="containers">' +
      '<div class="ik-bar ik-glass">' +
        '<label class="ik-field ik-filter-q">' + ic('search') + '<input type="search" class="ik-input" id="ik-q" placeholder="Filtruj kontenery…" autocomplete="off"></label>' +
        '<div class="ik-seg" id="ik-filter" role="tablist">' +
          ['all:Wszystkie', 'native:Native', 'compose:Compose', 'other:Inne', 'custom:Własne'].map(function (p) {
            var a = p.split(':');
            return '<button type="button" class="ik-seg-btn" data-f="' + a[0] + '">' + a[1] + '</button>';
          }).join('') +
        '</div>' +
        '<span class="ik-grow"></span>' +
        '<div class="ik-seg ik-view" id="ik-view">' +
          '<button type="button" class="ik-seg-btn" data-v="grid" title="Kafelki" aria-label="Kafelki">' + ic('grid') + '</button>' +
          '<button type="button" class="ik-seg-btn" data-v="list" title="Lista" aria-label="Lista">' + ic('list') + '</button>' +
        '</div>' +
        '<button type="button" class="ik-btn ik-btn-ghost" id="ik-sync" title="Wymuś ponowne wstrzyknięcie wszystkich własnych ikon do cache Unraid">' + ic('refresh') + '<span>Synchronizuj</span></button>' +
      '</div>' +
      '<div id="ik-notice"></div>' +
      '<div id="ik-list" class="ik-cards" aria-live="polite"></div>' +
      '<div id="ik-orphans"></div>' +
    '</section>' +
    '<section class="ik-page" data-page="settings" hidden><div id="ik-settings"></div></section>' +
    '<section class="ik-page" data-page="diag" hidden><div id="ik-diag"></div></section>' +
    '<p class="ik-foot" id="ik-foot"></p>';

  var page = store('page') || 'containers';
  if (['containers', 'settings', 'diag'].indexOf(page) === -1) page = 'containers';
  function showPage(p) {
    page = p;
    store('page', p);
    $$('#ik-nav .ik-nav-btn').forEach(function (b) {
      var on = b.getAttribute('data-page') === p;
      b.classList.toggle('ik-on', on);
      b.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    $$('.ik-page').forEach(function (sec) { sec.hidden = sec.getAttribute('data-page') !== p; });
    if (p === 'settings') renderSettings();
    if (p === 'diag') renderDiag(false);
  }
  $('#ik-nav').addEventListener('click', function (e) {
    var b = e.target.closest('.ik-nav-btn');
    if (!b) return;
    var target = b.getAttribute('data-page');
    if (page === 'settings' && target !== 'settings' && settingsDirty()) {
      confirmBox('Niezapisane zmiany', 'Masz niezapisane zmiany w ustawieniach. Porzucić je?', 'Porzuć zmiany', false).then(function (ok) {
        if (ok) showPage(target);
      });
      return;
    }
    showPage(target);
  });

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
    var broken = S.containers.filter(function (c) { return c.broken; });
    if (broken.length) {
      $('#ik-notice').innerHTML += '<div class="ik-note ik-glass">' + ic('alert') + '<span>' + broken.length + ' ' + plural(broken.length, 'kontener ma', 'kontenery mają', 'kontenerów ma') +
        ' uszkodzony plik ikony w cache Unraid (np. SVG zapisany jako PNG), przeglądarka pokazuje wtedy zepsuty obrazek.</span>' +
        '<button type="button" class="ik-btn ik-btn-sm" data-act="repair">' + ic('refresh') + '<span>Napraw</span></button></div>';
    }
    var missingN = S.containers.filter(function (c) { return c.missing; }).length;
    if (missingN) {
      $('#ik-notice').innerHTML += '<div class="ik-note ik-glass">' + ic('sparkles') + '<span>' + missingN + ' ' + plural(missingN, 'kontener nie ma', 'kontenery nie mają', 'kontenerów nie ma') +
        ' ikony. Wtyczka może dobrać ją z katalogów, ale tylko gdy nazwa pasuje dokładnie.</span>' +
        '<button type="button" class="ik-btn ik-btn-sm" data-act="autofill">' + ic('sparkles') + '<span>Uzupełnij brakujące</span></button></div>';
    }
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
    if (c.custom) badges += '<span class="ik-badge ik-custom" title="Źródło: ' + esc(SOURCE_LABEL[c.source] || 'własne') + (c.via ? ' (' + esc(viaText(c)) + ')' : '') + '">' + ic('sparkles') +
      (c.source === 'auto' ? 'Auto' : (c.source === 'repair' ? 'Naprawiona' : 'Własna')) + '</span>';
    if (c.broken) badges += '<span class="ik-badge ik-warn" title="Plik ikony w cache Unraid nie jest PNG (wykryty format: ' + esc(c.broken) + ')">' + ic('alert') + 'Uszkodzony plik (' + esc(c.broken) + ')</span>';
    if (c.missing) badges += '<span class="ik-badge ik-warn" title="Unraid nie ma dla tego kontenera żadnej ikony">' + ic('alert') + 'Bez ikony</span>';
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
    else if (act === 'autofill') autofill(t);
    else if (act === 'repair') repair(t);
  });
  $('#ik-q').addEventListener('input', function () { S.q = this.value.trim(); render(); });
  $('#ik-sync').addEventListener('click', function () { sync(this); });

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

  /** Give containers without an icon an exact match from the catalogues. */
  function autofill(btn) {
    busy(btn, true);
    api('autofill', {}, { timeout: 60000 }).then(function (j) {
      var r = j.autofill, a = r.applied.length, f = r.failed.length;
      if (a) toast('Dodano ' + a + ' ' + plural(a, 'ikonę', 'ikony', 'ikon') + (f ? '; bez dokładnego dopasowania: ' + f : '') + (r.pending ? '; pozostało do sprawdzenia: ' + r.pending : '') + '.');
      else if (r.missing) toast('Brak dokładnych dopasowań dla ' + r.missing + ' ' + plural(r.missing, 'kontenera', 'kontenerów', 'kontenerów') + '. Ikonę można wybrać ręcznie.', 'warn');
      else toast('Wszystkie kontenery mają ikony.');
      return load(true);
    }).catch(function (e) { toast(e.message, 'err'); }).then(function () { busy(btn, false); });
  }

  /** Fix icon files that are not PNGs. What the server cannot rasterize (SVG) is converted here, in the browser. */
  function repair(btn) {
    busy(btn, true);
    var fixed = 0, failed = 0;
    api('repair', {}, { timeout: 60000 }).then(function (j) {
      var r = j.repair;
      fixed = r.fixed.length + r.removed.length;
      failed = Object.keys(r.failed || {}).length;
      var todo = (r.needs_browser || []).slice();
      function next() {
        if (!todo.length) return Promise.resolve();
        var name = todo.shift();
        return api('repair_svg', { name: name }).then(function (s) {
          return rasterize(b64ToText(s.svg));
        }).then(function (dataUrl) {
          return api('apply_data', { name: name, data: dataUrl, source: 'repair' }, { timeout: 60000 });
        }).then(function () { fixed++; }, function (e) { failed++; toast(name + ': ' + e.message, 'err'); }).then(next);
      }
      return next();
    }).then(function () {
      toast(fixed ? 'Naprawiono ' + fixed + ' ' + plural(fixed, 'ikonę', 'ikony', 'ikon') + (failed ? ', nie udało się: ' + failed : '') + '.' : (failed ? 'Nie udało się naprawić ' + failed + ' ikon.' : 'Nie znaleziono uszkodzonych ikon.'), failed ? 'warn' : undefined);
      return load(true);
    }).catch(function (e) { toast(e.message, 'err'); }).then(function () { busy(btn, false); });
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
    modal.id = 'ikony-overlay';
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
    // (the first search is started by showTab() above)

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

  var searchCtl = null, slowTimer = null;
  function enabledSources() {
    var v = (S.env && S.env.settings && S.env.settings.SOURCES) || '';
    return v ? v.split(',') : [];
  }
  function runSearch(retried) {
    if (!modal) return;
    var q = $('#ik-sq', modal).value.trim();
    var box = $('#ik-results', modal);
    if (q.length < 2) { box.innerHTML = '<div class="ik-empty">Wpisz co najmniej 2 znaki.</div>'; return; }
    if (searchCtl && searchCtl.abort) searchCtl.abort();
    searchCtl = window.AbortController ? new AbortController() : null;
    modal._abort = searchCtl;
    box.innerHTML = skeleton(12);
    clearTimeout(slowTimer);
    status('');
    slowTimer = setTimeout(function () {
      if (modal) status('Pobieram indeksy ikon (tylko przy pierwszym wyszukiwaniu)…', 'busy');
    }, 2500);
    var mine = searchCtl;
    api('search', { q: q }, { signal: searchCtl && searchCtl.signal, timeout: 30000 }).then(function (j) {
      clearTimeout(slowTimer);
      if (!modal || mine !== searchCtl) return;
      var failed = Object.keys(j.errors || {});
      if (failed.length && !retried) {
        // The server could not download an index (no internet / DNS / proxy on Unraid).
        // Try from the browser instead and hand the index to the server.
        return browserIndexes(failed, q, function () {
          showResults(j, failed.map(function (k) { return j.errors[k]; }), box);
        });
      }
      showResults(j, failed.map(function (k) { return j.errors[k]; }), box);
    }).catch(function (e) {
      clearTimeout(slowTimer);
      if (e && e.name === 'AbortError') return;
      if (!modal || mine !== searchCtl) return;
      if (!retried) {
        // Server timed out or crashed (e.g. no route to the internet): let the browser fetch indexes.
        return browserIndexes(enabledSources(), q, function () { searchError(box, e.message); });
      }
      searchError(box, e.message);
    });
  }
  function browserIndexes(ids, q, onFail) {
    status('Serwer nie może pobrać indeksu ikon – pobieram go przez przeglądarkę…', 'busy');
    var mine = searchCtl;
    return importIndexesFromBrowser(ids).then(function (okIds) {
      if (!modal || mine !== searchCtl || $('#ik-sq', modal).value.trim() !== q) return;
      if (okIds.length) { runSearch(true); return; }
      onFail();
    });
  }
  function searchError(box, msg) {
    box.innerHTML = '<div class="ik-empty ik-error">' + ic('alert') + '<span>' + esc(msg) +
      ' Przeglądarka też nie mogła pobrać indeksu ikon. Sprawdź zakładkę <b>Diagnostyka</b> albo użyj zakładek „Adres URL” / „Z dysku”.</span></div>';
    status('');
  }

  function showResults(j, warn, box) {
    if (!modal) return;
    {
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
    }
  }

  /** Fetch from the browser with a timeout (an unreachable CDN must not hang the UI). */
  function fetchTimed(url, ms) {
    var init = { mode: 'cors', credentials: 'omit', referrerPolicy: 'no-referrer' }, t = null;
    if (window.AbortController) {
      var c = new AbortController();
      init.signal = c.signal;
      t = setTimeout(function () { c.abort(); }, ms || 20000);
    }
    return fetch(url, init).then(function (r) {
      if (!r.ok) throw mkErr('HTTP ' + r.status);
      return r;
    }).then(function (r) { clearTimeout(t); return r; }, function (e) { clearTimeout(t); throw e; });
  }
  function fetchText(url) {
    return fetchTimed(url, 20000).then(function (r) { return r.text(); });
  }
  function importIndexesFromBrowser(ids) {
    var ix = (S.env && S.env.indexes) || {};
    return Promise.all(ids.map(function (id) {
      if (!ix[id]) return null;
      return fetchText(ix[id].url).catch(function () { return fetchText(ix[id].mirror); }).then(function (txt) {
        return api('import_index', { source: id, index: txt }, { timeout: 60000 }).then(function () { return id; });
      }).catch(function () { return null; });
    })).then(function (r) { return r.filter(Boolean); });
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
    // Raster files go as a data: URL in JSON to apply_data (the server checks and converts them to PNG).
    var file = picked, rd = new FileReader();
    status('Wczytywanie pliku…', 'busy');
    rd.onload = function () {
      applyAction('apply_data', { name: current.name, data: String(rd.result), source: 'upload', source_url: '' }, btn);
    };
    rd.onerror = function () { status('Nie można odczytać pliku.', 'err'); };
    rd.readAsDataURL(file);
  }

  /** Rasterise SVG in the browser (used when the server has no SVG library). */
  function rasterize(svgText) {
    return rasterizeUrl(URL.createObjectURL(new Blob([svgText], { type: 'image/svg+xml' })), true);
  }
  function rasterizeUrl(url, revoke) {
    var size = parseInt(S.env.settings.ICON_SIZE, 10) || 256;
    return new Promise(function (resolve, reject) {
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
          if (revoke) URL.revokeObjectURL(url);
          resolve(cv.toDataURL('image/png'));
        } catch (e) { reject(mkErr('Nie udało się przekonwertować obrazu w przeglądarce.')); }
      };
      img.onerror = function () { if (revoke) URL.revokeObjectURL(url); reject(mkErr('Plik graficzny jest uszkodzony lub nieobsługiwany.')); };
      img.src = url;
    });
  }

  /** Server has no internet access: download in the browser, convert on a canvas, upload as PNG. */
  function browserApply(url, source, btn, serverError) {
    status('Serwer nie może pobrać pliku – pobieram go przez przeglądarkę…', 'busy');
    fetchTimed(url, 20000).then(function (r) {
      return r.blob();
    }).then(function (blob) {
      if (/svg/.test(blob.type) || /\.svg(\?|$)/i.test(url)) {
        return blob.text().then(function (t) { return rasterize(t); });
      }
      return rasterizeUrl(URL.createObjectURL(blob), true);
    }).then(function (dataUrl) {
      applyAction('apply_data', { name: current.name, data: dataUrl, source: source, source_url: url }, btn);
    }).catch(function () {
      status(serverError + ' Przeglądarka też nie mogła pobrać pliku (brak internetu albo serwer z ikoną blokuje CORS). Zapisz plik na dysku i użyj zakładki „Z dysku”.', 'err');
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
    var remote = action === 'apply_search' || action === 'apply_url';
    api(action, data, { timeout: remote ? 35000 : 60000 }).then(function (j) {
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
      if (e.data && e.data.network && data && data.url && remote) {
        browserApply(data.url, action === 'apply_search' ? 'search' : 'url', btn, e.message);
        return;
      }
      status(e.message, 'err');
    });
  }

  /* ---------------------------------------------------------- confirm -- */
  function confirmBox(title, text, okLabel, danger) {
    return new Promise(function (resolve) {
      var done = false;
      var m = openModal(
        '<div class="ik-mh"><div class="ik-mh-icon">' + ic(danger ? 'alert' : 'info') + '</div><div class="ik-mh-t"><h3>' + esc(title) + '</h3></div></div>' +
        '<p class="ik-confirm-text">' + esc(text) + '</p>' +
        '<div class="ik-mfoot"><button type="button" class="ik-btn ik-btn-ghost" data-close>Anuluj</button>' +
        '<button type="button" class="ik-btn ' + (danger ? 'ik-btn-danger' : 'ik-btn-primary') + '" id="ik-ok">' + esc(okLabel) + '</button></div>',
        'ik-confirm'
      );
      var observer = new MutationObserver(function () {
        if (!document.body.contains(m)) { observer.disconnect(); if (!done) resolve(false); }
      });
      observer.observe(document.body, { childList: true });
      $('#ik-ok', m).addEventListener('click', function () { done = true; closeModal(); resolve(true); });
      setTimeout(function () { var b = $('#ik-ok', m); if (b) b.focus(); }, 30);
    });
  }

  /* --------------------------------------------------------- settings -- */
  var savedSettings = null;

  function readSettingsForm() {
    var f = $('#ik-setf');
    if (!f) return null;
    var out = {};
    $$('[data-key]', f).forEach(function (el) {
      var k = el.getAttribute('data-key');
      if (el.type === 'checkbox' && el.hasAttribute('data-src')) {
        out[k] = out[k] || [];
        if (el.checked) out[k].push(el.value);
      } else if (el.type === 'checkbox') {
        out[k] = el.checked ? 'yes' : 'no';
      } else if (el.type === 'radio') {
        if (el.checked) out[k] = el.value;
      } else {
        out[k] = el.value;
      }
    });
    if (Array.isArray(out.SOURCES)) out.SOURCES = out.SOURCES.join(',');
    return out;
  }
  function settingsDirty() {
    var cur = readSettingsForm();
    if (!cur || !savedSettings) return false;
    return Object.keys(cur).some(function (k) { return String(cur[k]) !== String(savedSettings[k]); });
  }
  function updateDirty() {
    var dirty = settingsDirty();
    var bar = $('#ik-savebar');
    if (!bar) return;
    bar.classList.toggle('ik-dirty', dirty);
    $('#ik-save').disabled = !dirty;
    $('#ik-discard').disabled = !dirty;
    $('#ik-savestate').textContent = dirty ? 'Masz niezapisane zmiany' : 'Wszystkie zmiany zapisane';
  }

  function fmtBytes(b) {
    if (b < 1024) return b + ' B';
    if (b < 1048576) return (b / 1024).toFixed(1).replace('.', ',') + ' KB';
    return (b / 1048576).toFixed(2).replace('.', ',') + ' MB';
  }

  function renderSettings() {
    if (!S.env) return;
    var st = S.env.settings, caps = S.env.caps, stats = S.env.stats || { custom: 0, bytes: 0, flash: '' };
    savedSettings = st;
    var enabled = (st.SOURCES || '').split(',');

    function seg(key, opts) {
      return '<div class="ik-seg ik-seg-form">' + opts.map(function (o) {
        return '<label class="ik-seg-opt"><input type="radio" name="' + key + '" data-key="' + key + '" value="' + o[0] + '"' + (String(st[key]) === o[0] ? ' checked' : '') + '><span>' + o[1] + '</span></label>';
      }).join('') + '</div>';
    }
    function sw(key, label) {
      return '<label class="ik-switch"><input type="checkbox" data-key="' + key + '"' + (st[key] === 'yes' ? ' checked' : '') + '><span class="ik-switch-ui"></span><span>' + label + '</span></label>';
    }
    function sel(key, opts) {
      return '<select class="ik-select" data-key="' + key + '">' + opts.map(function (o) {
        return '<option value="' + o[0] + '"' + (String(st[key]) === o[0] ? ' selected' : '') + '>' + o[1] + '</option>';
      }).join('') + '</select>';
    }
    function row(label, hint, ctl) {
      return '<div class="ik-set-row"><div class="ik-set-l"><strong>' + label + '</strong>' + (hint ? '<p class="ik-hint">' + hint + '</p>' : '') + '</div><div class="ik-set-c">' + ctl + '</div></div>';
    }
    function card(icon, title, body) {
      return '<section class="ik-set-card"><h3>' + ic(icon) + '<span>' + title + '</span></h3>' + body + '</section>';
    }

    $('#ik-settings').innerHTML =
      '<form id="ik-setf" class="ik-set-grid" autocomplete="off">' +
        card('image', 'Format ikon',
          row('Rozmiar zapisywanych ikon', 'Kwadratowy PNG z przezroczystością. Unraid wyświetla ikony w małym rozmiarze, 256 px wystarcza nawet na ekranach Retina.',
            seg('ICON_SIZE', [['128', '128 px'], ['256', '256 px'], ['512', '512 px']]))) +
        card('box', 'Kontenery natywne (szablony XML)',
          row('Zapisuj ikonę w szablonie', 'Aktualizuje znacznik &lt;Icon&gt; w /boot/config/plugins/dockerMan/templates-user, dzięki czemu ikona przetrwa edycję i aktualizację kontenera. Kopia szablonu jest robiona automatycznie.',
            sw('UPDATE_TEMPLATES', 'Włączone')) +
          row('Wartość znacznika &lt;Icon&gt;', 'Automatycznie: adres źródłowy dla plików PNG z sieci, plik z pendrive dla SVG i przesłanych plików.',
            sel('TEMPLATE_ICON_MODE', [['auto', 'Automatycznie (zalecane)'], ['local', 'Zawsze plik z pendrive (file://)'], ['remote', 'Adres źródłowy, gdy dostępny']]))) +
        card('search', 'Wyszukiwarka ikon',
          row('Kolekcje', 'Indeksy są pobierane raz na dobę i trzymane w RAM. Gdy serwer nie ma internetu, pobiera je przeglądarka.',
            (S.env.sources || []).map(function (s) {
              return '<label class="ik-switch"><input type="checkbox" data-key="SOURCES" data-src value="' + esc(s.id) + '"' + (enabled.indexOf(s.id) !== -1 ? ' checked' : '') + '><span class="ik-switch-ui"></span><span>' + esc(s.label) + '</span></label>';
            }).join('')) +
          row('Serwer plików', 'Skąd pobierać podglądy i pliki ikon. Przy błędzie wtyczka sama spróbuje drugiego.',
            seg('CDN', [['github', 'GitHub'], ['jsdelivr', 'jsDelivr']])) +
          row('Liczba wyników', '', seg('MAX_RESULTS', [['24', '24'], ['60', '60'], ['120', '120']])) +
          '<div class="ik-set-actions"><button type="button" class="ik-btn ik-btn-ghost ik-btn-sm" id="ik-reindex">' + ic('refresh') + '<span>Pobierz indeksy teraz</span></button>' +
          '<button type="button" class="ik-btn ik-btn-ghost ik-btn-sm" id="ik-clearcache">' + ic('trash') + '<span>Wyczyść cache wyszukiwarki</span></button><span class="ik-hint" id="ik-idxstate"></span></div>') +
        card('sparkles', 'Automatyczne ikony',
          row('Uzupełniaj brakujące ikony', 'Dla kontenera bez żadnej ikony wtyczka próbuje po kolei: etykiety <code>net.unraid.docker.icon</code>, znacznika &lt;Icon&gt; z szablonu i katalogów (tylko dokładna nazwa, nigdy zgadywanie). Nie rusza szablonów XML. Przywrócenie ikony automatycznej wyłącza dla niej to uzupełnianie.',
            sw('AUTO_FILL', 'Włączone')) +
          row('Naprawiaj uszkodzone pliki ikon', 'Unraid zapisuje ikonę dokładnie tak, jak ją dostał, także SVG, JPEG albo stronę z błędem, pod nazwą .png. Wtyczka wykrywa to po zawartości pliku i zamienia na prawdziwy PNG.',
            sw('AUTO_REPAIR', 'Włączone')) +
          row('Adresy w sieci lokalnej', 'Dotyczy adresów z etykiet kontenerów, szablonów XML i automatycznego uzupełniania: domyślnie serwer pobiera je tylko spod adresów publicznych (nie 192.168.x.x ani 10.x.x.x). Adres wpisany ręcznie w oknie zmiany ikony może wskazywać sieć lokalną zawsze. Adresy zarezerwowane (127.0.0.1, metadane chmury) są blokowane zawsze.',
            sw('ALLOW_LAN_URLS', 'Zezwalaj'))) +
        card('refresh', 'Automatyczna synchronizacja',
          row('Okresowa kontrola cache', 'Zadanie cron sprawdza sumy kontrolne i przywraca ikony, jeśli Unraid je usunie (np. po odtworzeniu docker.img). Ikony są też przywracane przy starcie Dockera i macierzy.',
            sw('AUTO_SYNC', 'Włączona') + '<div class="ik-inline">' + sel('SYNC_INTERVAL', [['10', 'co 10 minut'], ['15', 'co 15 minut'], ['30', 'co 30 minut'], ['60', 'co godzinę']]) + '</div>')) +
        card('database', 'Dane i konserwacja',
          '<div class="ik-stats">' +
            '<div><strong>' + stats.custom + '</strong><span>własnych ikon</span></div>' +
            '<div><strong>' + fmtBytes(stats.bytes) + '</strong><span>na pendrive</span></div>' +
            '<div><strong>v' + esc(S.env.version) + '</strong><span>wersja wtyczki</span></div>' +
          '</div>' +
          '<p class="ik-hint">Kopie ikon: <code>' + esc(stats.flash) + '/icons</code>, oryginały: <code>' + esc(stats.flash) + '/originals</code>, kopie szablonów: <code>' + esc(stats.flash) + '/backup</code>.</p>' +
          '<div class="ik-caps">Serwer: ' + cap('PHP GD', caps.gd) + cap('WEBP', caps.webp) + cap('Imagick SVG', caps.imagick) + cap('rsvg-convert', caps.rsvg) + '</div>' +
          '<div class="ik-set-actions">' +
            '<button type="button" class="ik-btn ik-btn-ghost ik-btn-sm" id="ik-syncnow">' + ic('refresh') + '<span>Synchronizuj teraz</span></button>' +
            '<button type="button" class="ik-btn ik-btn-danger-ghost ik-btn-sm" id="ik-restoreall"' + (stats.custom ? '' : ' disabled') + '>' + ic('undo') + '<span>Przywróć wszystkie domyślne ikony</span></button>' +
          '</div>') +
      '</form>' +
      '<div class="ik-savebar ik-glass" id="ik-savebar">' +
        '<span class="ik-savestate" id="ik-savestate"></span><span class="ik-grow"></span>' +
        '<button type="button" class="ik-btn ik-btn-ghost ik-btn-sm" id="ik-defaults">Ustawienia domyślne</button>' +
        '<button type="button" class="ik-btn ik-btn-ghost" id="ik-discard">Cofnij</button>' +
        '<button type="button" class="ik-btn ik-btn-primary" id="ik-save">' + ic('check') + '<span>Zapisz</span></button>' +
      '</div>';

    var f = $('#ik-setf');
    f.addEventListener('change', updateDirty);
    f.addEventListener('submit', function (e) { e.preventDefault(); });
    updateDirty();

    $('#ik-save').addEventListener('click', function () {
      var btn = this, vals = readSettingsForm();
      busy(btn, true);
      api('settings', vals).then(function (j) {
        S.env.settings = j.settings;
        toast('Zapisano ustawienia.');
        renderSettings();
      }).catch(function (e) { toast(e.message, 'err'); busy(btn, false); });
    });
    $('#ik-discard').addEventListener('click', renderSettings);
    $('#ik-defaults').addEventListener('click', function () {
      var btn = this;
      confirmBox('Ustawienia domyślne', 'Przywrócić domyślne ustawienia wtyczki? Ikony kontenerów nie zostaną zmienione.', 'Przywróć ustawienia', false).then(function (ok) {
        if (!ok) return;
        busy(btn, true);
        api('settings_reset', {}).then(function (j) {
          S.env.settings = j.settings;
          toast('Przywrócono ustawienia domyślne.');
          renderSettings();
        }).catch(function (e) { toast(e.message, 'err'); busy(btn, false); });
      });
    });
    $('#ik-reindex').addEventListener('click', function () {
      var btn = this, out = $('#ik-idxstate');
      busy(btn, true);
      out.textContent = 'Pobieranie…';
      api('refresh_index', {}, { timeout: 60000 }).catch(function (e) {
        if (!e.timeout) throw e;
        var ix = {};
        enabledSources().forEach(function (k) { ix[k] = e.message; });
        return { indexes: ix };
      }).then(function (j) {
        var failed = Object.keys(j.indexes).filter(function (k) { return typeof j.indexes[k] !== 'number'; });
        var p = failed.length ? importIndexesFromBrowser(failed) : Promise.resolve([]);
        return p.then(function (viaBrowser) {
          out.textContent = Object.keys(j.indexes).map(function (k) {
            var v = j.indexes[k];
            if (typeof v === 'number') return srcLabel(k) + ': ' + v;
            return srcLabel(k) + ': ' + (viaBrowser.indexOf(k) !== -1 ? 'pobrano przez przeglądarkę' : 'błąd');
          }).join(' · ');
          if (failed.length && viaBrowser.length < failed.length) toast('Nie udało się pobrać części indeksów – sprawdź zakładkę Diagnostyka.', 'warn');
        });
      }).catch(function (e) { out.textContent = ''; toast(e.message, 'err'); }).then(function () { busy(btn, false); });
    });
    $('#ik-clearcache').addEventListener('click', function () {
      var btn = this;
      busy(btn, true);
      api('clear_cache', {}).then(function (j) {
        $('#ik-idxstate').textContent = 'Usunięto ' + j.removed + ' indeks(y) z cache.';
      }).catch(function (e) { toast(e.message, 'err'); }).then(function () { busy(btn, false); });
    });
    $('#ik-syncnow').addEventListener('click', function () { sync(this); });
    $('#ik-restoreall').addEventListener('click', function () {
      var btn = this;
      confirmBox('Przywrócić wszystkie ikony?', 'Wszystkie własne ikony (' + stats.custom + ') zostaną usunięte, a kontenery dostaną z powrotem swoje domyślne ikony. Tej operacji nie można cofnąć.', 'Przywróć wszystkie', true).then(function (ok) {
        if (!ok) return;
        busy(btn, true);
        api('restore_all', {}).then(function (j) {
          (j.warnings || []).forEach(function (w) { toast(w, 'warn'); });
          toast('Przywrócono domyślne ikony: ' + j.restored.length);
          return load(true).then(renderSettings);
        }).catch(function (e) { toast(e.message, 'err'); busy(btn, false); });
      });
    });
  }
  function cap(label, on) {
    return '<span class="ik-cap ' + (on ? 'ik-cap-on' : 'ik-cap-off') + '">' + ic(on ? 'check' : 'x') + label + '</span>';
  }
  window.addEventListener('beforeunload', function (e) {
    if (page === 'settings' && settingsDirty()) { e.preventDefault(); e.returnValue = ''; }
  });

  /* ------------------------------------------------------ diagnostics -- */
  var diagData = null;
  function renderDiag(force) {
    var box = $('#ik-diag');
    if (diagData && !force) { drawDiag(); return; }
    box.innerHTML = '<div class="ik-empty"><span class="ik-spin"></span> Trwa test: Docker, zapis plików, DNS, połączenia HTTPS…</div>';
    var browser = browserNetTest();
    api('diag', {}, { timeout: 75000 }).then(function (j) {
      return browser.then(function (b) {
        diagData = j.checks.concat(b);
        drawDiag();
      });
    }).catch(function (e) {
      box.innerHTML = '<div class="ik-empty ik-error">' + ic('alert') + ' ' + esc(e.message) + '</div>';
    });
  }
  function browserNetTest() {
    var url = 'https://raw.githubusercontent.com/selfhst/icons/main/png/docker.png';
    var t0 = Date.now();
    return fetch(url, { mode: 'cors', credentials: 'omit', cache: 'no-store' }).then(function (r) {
      return [{ group: 'Przeglądarka', label: 'Dostęp przeglądarki do GitHub', status: r.ok ? 'ok' : 'warn', detail: r.ok ? (Date.now() - t0) + ' ms (używane jako zapas, gdy serwer nie ma internetu)' : 'HTTP ' + r.status }];
    }).catch(function () {
      return [{ group: 'Przeglądarka', label: 'Dostęp przeglądarki do GitHub', status: 'warn', detail: 'brak – zapasowe pobieranie przez przeglądarkę nie zadziała' }];
    });
  }
  function drawDiag() {
    var box = $('#ik-diag'), groups = {}, order = [];
    var counts = { ok: 0, warn: 0, error: 0, info: 0 };
    diagData.forEach(function (c) {
      if (!groups[c.group]) { groups[c.group] = []; order.push(c.group); }
      groups[c.group].push(c);
      counts[c.status] = (counts[c.status] || 0) + 1;
    });
    var verdict = counts.error ? ['error', 'Wykryto problemy (' + counts.error + '). Szczegóły poniżej.'] :
      counts.warn ? ['warn', 'Wszystko działa, ale są ostrzeżenia (' + counts.warn + ').'] : ['ok', 'Wszystko działa poprawnie.'];
    var mark = { ok: 'check', warn: 'alert', error: 'x', info: 'info' };
    box.innerHTML =
      '<div class="ik-diag-head ik-glass ik-st-' + verdict[0] + '">' + ic(mark[verdict[0]]) + '<strong>' + esc(verdict[1]) + '</strong><span class="ik-grow"></span>' +
        '<button type="button" class="ik-btn ik-btn-ghost ik-btn-sm" id="ik-diagcopy">' + ic('copy') + '<span>Kopiuj raport</span></button>' +
        '<button type="button" class="ik-btn ik-btn-sm" id="ik-diagrun">' + ic('refresh') + '<span>Uruchom ponownie</span></button></div>' +
      '<div class="ik-set-grid">' + order.map(function (g) {
        return '<section class="ik-set-card"><h3>' + esc(g) + '</h3><ul class="ik-diag-list">' + groups[g].map(function (c) {
          return '<li class="ik-st-' + c.status + '">' + ic(mark[c.status] || 'info') + '<div><strong>' + esc(c.label) + '</strong><span>' + esc(c.detail) + '</span></div></li>';
        }).join('') + '</ul></section>';
      }).join('') + '</div>';
    $('#ik-diagrun').addEventListener('click', function () { renderDiag(true); });
    $('#ik-diagcopy').addEventListener('click', function () {
      var txt = 'Ikony v' + (S.env ? S.env.version : '?') + ' – diagnostyka\n' + diagData.map(function (c) {
        return '[' + c.status.toUpperCase() + '] ' + c.group + ' / ' + c.label + ': ' + c.detail;
      }).join('\n');
      var done = function () { toast('Skopiowano raport do schowka.'); };
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(txt).then(done, function () { fallbackCopy(txt); done(); });
      } else { fallbackCopy(txt); done(); }
    });
  }
  function fallbackCopy(txt) {
    var ta = document.createElement('textarea');
    ta.value = txt; ta.style.position = 'fixed'; ta.style.opacity = '0';
    document.body.appendChild(ta); ta.select();
    try { document.execCommand('copy'); } catch (e) { /* ignore */ }
    document.body.removeChild(ta);
  }

  load().then(function () { showPage(page); });
})();
