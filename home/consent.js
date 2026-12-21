/* alach.pl cookie consent + Google Analytics 4 (Consent Mode v2, basic implementation).
   Nothing is sent to Google until the visitor presses "Allow analytics".
   Include on a page:  <script src="/consent.js?v=1" data-section="astro" data-accent="#33D1C1" defer></script>
   Footer links:       <a href="/privacy/">Privacy</a> · <a href="/privacy/#cookies" data-consent-open>Cookie settings</a>
   Page events:        window.alachTrack('event_name', {param: 'value'})  (no-op without consent) */
(function () {
  'use strict';
  var GA_ID = 'G-R16KCSWTXT';          // <- the GA4 Measurement ID goes here
  var POLICY_VERSION = 1;              // raise when the privacy policy changes in a way that needs a new answer
  var KEY = 'alach-consent';
  var MAX_AGE = 365 * 864e5;           // ask again after 12 months

  var me = document.currentScript || {};
  var ds = me.dataset || {};
  var section = ds.section || (location.pathname.split('/')[1] || 'home');
  var accent = ds.accent || '#33D1C1';
  var onSite = /(^|\.)alach\.pl$/.test(location.hostname);
  var gaReady = onSite && /^G-[A-Z0-9]{4,}$/.test(GA_ID) && GA_ID !== 'G-XXXXXXXXXX';
  var gaLoaded = false;

  window.dataLayer = window.dataLayer || [];
  function gtag() { window.dataLayer.push(arguments); }
  window.gtag = window.gtag || gtag;
  // Basic consent mode: everything denied by default; ads storage is never granted on this site.
  gtag('consent', 'default', {
    analytics_storage: 'denied', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied',
    functionality_storage: 'denied', personalization_storage: 'denied', security_storage: 'granted'
  });

  function read() {
    try {
      var c = JSON.parse(localStorage.getItem(KEY) || 'null');
      if (!c || c.v !== POLICY_VERSION || !c.t || Date.now() - c.t > MAX_AGE) return null;
      return c.a === 'granted' || c.a === 'denied' ? c : null;
    } catch (e) { return null; }
  }
  function write(a) {
    try { localStorage.setItem(KEY, JSON.stringify({ a: a, v: POLICY_VERSION, t: Date.now() })); } catch (e) {}
  }

  function loadGA() {
    if (!gaReady || gaLoaded) return;
    gaLoaded = true;
    window['ga-disable-' + GA_ID] = false;
    gtag('consent', 'update', { analytics_storage: 'granted' });
    var s = document.createElement('script');
    s.async = true;
    s.src = 'https://www.googletagmanager.com/gtag/js?id=' + GA_ID;
    document.head.appendChild(s);
    gtag('js', new Date());
    gtag('config', GA_ID, {
      content_group: section,
      page_section: section,
      allow_google_signals: false,
      allow_ad_personalization_signals: false,
      cookie_expires: 34190000          // about 13 months
    });
  }
  function stopGA() {
    if (!gaReady) return;
    window['ga-disable-' + GA_ID] = true;
    gtag('consent', 'update', { analytics_storage: 'denied' });
    // remove the _ga cookies this site may have set
    var host = location.hostname, doms = ['', host, '.' + host, '.alach.pl'];
    document.cookie.split(';').forEach(function (c) {
      var n = c.split('=')[0].trim();
      if (n === '_ga' || n.indexOf('_ga_') === 0 || n === '_gid') {
        doms.forEach(function (d) {
          document.cookie = n + '=; Max-Age=0; path=/' + (d ? '; domain=' + d : '');
        });
      }
    });
  }

  window.alachTrack = function (name, params) {
    if (!gaLoaded || !name) return;
    var p = params || {};
    p.page_section = section;
    gtag('event', name, p);
  };

  /* ---------- banner ---------- */
  var box;
  function css() {
    if (document.getElementById('ac-css')) return;
    var st = document.createElement('style');
    st.id = 'ac-css';
    st.textContent =
      '#ac-box{position:fixed;z-index:2147483000;left:16px;bottom:16px;max-width:400px;width:calc(100% - 32px);box-sizing:border-box;' +
      'padding:18px 18px 16px;border-radius:14px;border:1px solid rgba(255,255,255,.12);background:rgba(18,21,24,.94);' +
      '-webkit-backdrop-filter:blur(18px);backdrop-filter:blur(18px);color:#E7EAEC;box-shadow:0 12px 40px rgba(0,0,0,.45);' +
      'font:14px/1.5 Geist,-apple-system,BlinkMacSystemFont,system-ui,sans-serif;text-align:left;letter-spacing:0;animation:ac-in .35s ease-out}' +
      '#ac-box[hidden]{display:none}' +
      '#ac-box h2{margin:0 0 6px;font:700 15px/1.3 Geist,-apple-system,system-ui,sans-serif;letter-spacing:-.01em;color:#fff}' +
      '#ac-box p{margin:0 0 14px;color:#B7C0C6}' +
      '#ac-box a{color:var(--ac);text-decoration:underline;text-underline-offset:2px}' +
      '#ac-box .ac-row{display:flex;gap:8px}' +
      '#ac-box button{flex:1;min-height:40px;padding:8px 12px;border-radius:10px;border:1px solid rgba(255,255,255,.18);' +
      'background:rgba(255,255,255,.08);color:#fff;font:600 14px/1.2 Geist,-apple-system,system-ui,sans-serif;cursor:pointer;letter-spacing:0;text-transform:none}' +
      '#ac-box button:hover{background:rgba(255,255,255,.14);border-color:var(--ac)}' +
      '#ac-box button:focus-visible,#ac-box a:focus-visible{outline:2px solid var(--ac);outline-offset:2px}' +
      '#ac-box .ac-now{margin:-6px 0 12px;font-size:12.5px;color:#93A0A8}' +
      '@media (max-width:560px){#ac-box{left:8px;right:8px;bottom:max(8px,env(safe-area-inset-bottom,0px));width:auto;max-width:none}}' +
      '@keyframes ac-in{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:none}}' +
      '@media (prefers-reduced-motion:reduce){#ac-box{animation:none}}';
    document.head.appendChild(st);
  }
  function privacyURL() { return onSite ? '/privacy/' : 'https://www.alach.pl/privacy/'; }
  function show(reopen) {
    css();
    if (!box) {
      box = document.createElement('section');
      box.id = 'ac-box';
      box.setAttribute('role', 'region');
      box.setAttribute('aria-label', 'Cookie consent');
      box.style.setProperty('--ac', accent);
      box.innerHTML =
        '<h2>Can I count your visit?</h2>' +
        '<p>With your OK, Google Analytics shows me which pages and photos people look at. It sets cookies and sends usage data to Google. ' +
        'No ads, and nothing runs if you say no. <a href="' + privacyURL() + '">Privacy policy</a></p>' +
        '<div class="ac-now" hidden></div>' +
        '<div class="ac-row"><button type="button" data-ac="denied">Reject</button><button type="button" data-ac="granted">Allow analytics</button></div>';
      box.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('button[data-ac]');
        if (b) choose(b.getAttribute('data-ac'));
      });
      document.body.appendChild(box);
    }
    var c = read(), now = box.querySelector('.ac-now');
    if (reopen && c) { now.hidden = false; now.textContent = 'Right now analytics is ' + (c.a === 'granted' ? 'allowed.' : 'off.'); }
    else now.hidden = true;
    box.hidden = false;
    if (reopen) { var f = box.querySelector('button'); if (f) f.focus(); }
  }
  function hide() { if (box) box.hidden = true; }
  function choose(a) {
    write(a);
    hide();
    if (a === 'granted') loadGA(); else stopGA();
    try { document.dispatchEvent(new CustomEvent('alach-consent', { detail: a })); } catch (e) {}
  }

  window.alachConsent = {
    open: function () { show(true); },
    get: function () { var c = read(); return c ? c.a : null; },
    set: choose
  };

  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('[data-consent-open]');
    if (!a) return;
    e.preventDefault();
    show(true);
  });

  function start() {
    var c = read();
    if (c && c.a === 'granted') loadGA();
    else if (!c) show(false);
    try { hooks(); } catch (e) {}
  }

  /* ---------- page events (only sent after consent) ---------- */
  function T(n, p) { window.alachTrack(n, p); }
  function wrap(name, after) {
    var f = window[name];
    if (typeof f !== 'function' || f.__ac) return;
    var w = function () { var r = f.apply(this, arguments); try { after.apply(this, arguments); } catch (e) {} return r; };
    w.__ac = true;
    window[name] = w;
  }
  function onClick(sel, fn) {
    document.addEventListener('click', function (e) {
      var el = e.target.closest && e.target.closest(sel);
      if (el) try { fn(el, e); } catch (er) {}
    }, true);
  }
  function linkName(el) { return (el.textContent || el.getAttribute('aria-label') || '').replace(/\s+/g, ' ').trim().slice(0, 60); }

  function hooks() {
    if (section === 'home') {
      onClick('a.card', function (el) { T('card_click', { card: (el.className.replace('card', '').trim() || 'card'), link_url: el.href }); });
      onClick('#ctBtn', function () { T('contact_open'); });
      onClick('#cap', function () { T('background_photo_click', { link_url: document.getElementById('cap').href }); });
      onClick('a.soft:not([href^="/privacy"])', function (el) { T('card_click', { card: el.getAttribute('href'), link_url: el.href }); });
    }

    if (section === 'astro') {
      var lastPhoto = null, lastFilter = null, lastView = null;
      var items = function () { try { return ITEMS; } catch (e) { return null; } };   /* eslint-disable-line no-undef */
      wrap('openLB', function (i) {
        var L = items(), it = L && L[i];
        if (!it || it.id === lastPhoto) return;
        lastPhoto = it.id;
        T('view_photo', { photo_id: it.id, photo_target: it.target || it.t, photo_type: it.cat || '', photo_year: (it.date || '').slice(0, 4) });
      });
      lastView = document.body.classList.contains('sky-mode') ? 'sky' : 'gallery';
      wrap('setView', function (v) {
        if (v === lastView) return;
        if (v === 'sky') T('view_sky_map');
        lastView = v;
      });
      wrap('selectItem', function (i) {
        var L = items(), it = L && L[i];
        if (it) T('select_sky_object', { photo_id: it.id, photo_target: it.target || it.t });
      });
      wrap('refresh', function () {
        if (typeof window.filterQS !== 'function') return;
        var q = window.filterQS();
        if (lastFilter === null) { lastFilter = q; return; }
        if (q === lastFilter) return;
        lastFilter = q;
        var p = new URLSearchParams(q);
        T('filter_change', { filter_group: p.get('group') || 'month', filter_year: p.get('year') || 'all',
          filter_type: p.get('type') || 'all', filter_target: p.get('target') || 'all' });
      });
      try { lastFilter = window.filterQS ? window.filterQS() : null; } catch (e) {}
      wrap('shareItem', function (it) { if (it) T('share', { method: 'photo_link', item_id: it.id }); });
      onClick('#linkBtn', function () { T('share', { method: 'view_link' }); });
      onClick('#snap', function () { T('share', { method: 'map_image' }); });
      onClick('#lbMiniSave', function () { T('share', { method: 'map_save' }); });
      onClick('#tGrid,#tLines,#tNames,#tTime,#tTracks,#tlPlay', function (el) { T('sky_tool', { tool: el.id }); });
    }

    if (section === 'running') {
      var lastMode = null, lastYT = null, lastSel = null;
      try { lastMode = st.mode; lastYT = st.year + '|' + st.type; } catch (e) {}   /* eslint-disable-line no-undef */
      wrap('setMode', function (m) { if (m !== lastMode) { lastMode = m; T('map_mode', { mode: m }); } });
      wrap('openPlace', function (p) { if (p) T('open_place', { place: p.name || '', country: p.cc || '' }); });
      wrap('replayStart', function () { T('replay_start'); });
      wrap('renderInfo', function () {
        var s; try { s = st; } catch (e) { return; }   /* eslint-disable-line no-undef */
        var w = s.sel;
        if (w && w !== lastSel) T('select_run', { run_date: w.d, run_type: w.type, run_km: w.km != null ? Math.round(w.km * 10) / 10 : '', place: w.place || '', country: w.cc || '' });
        lastSel = w;
        var yt = s.year + '|' + s.type;
        if (yt !== lastYT) { lastYT = yt; T('filter_change', { filter_year: s.year == null ? 'all' : String(s.year), filter_type: s.type }); }
      });
      onClick('#tabCountries,#tabPlaces', function (el) { T('tab_select', { tab: el.id === 'tabCountries' ? 'countries' : 'places' }); });
      onClick('.tab[data-s]', function (el) { T('tab_select', { tab: el.getAttribute('data-s') }); });
      onClick('#moreBtn', function () { T('show_more_places'); });
    }

    if (section === 'astrosoft') {
      onClick('a[href*="/releases/latest/download/"]', function (el) {
        T('download_click', { file_name: el.href.split('/').pop(), link_text: linkName(el) });
      });
      onClick('a[href*="github.com/AndrzejLach/AlachAstroSoft"]:not([href*="/download/"])', function (el) {
        T('github_click', { link_url: el.href, link_text: linkName(el) });
      });
    }

    if (section === 'planets') {
      onClick('[data-open]', function (el) { T('open_dialog', { dialog: el.getAttribute('data-open') }); });
    }

    if (section === 'allsky') {
      onClick('#fs', function () { T('fullscreen_toggle'); });
      onClick('#full', function () { T('open_full_image'); });
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
