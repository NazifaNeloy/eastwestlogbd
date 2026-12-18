/* East West sites: behaviour. Vanilla JS, no dependencies. Shared by logistics and shipping. */
(function () {
  'use strict';
  var doc = document, win = window;
  var reduce = win.matchMedia && win.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var $ = function (s, r) { return (r || doc).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || doc).querySelectorAll(s)); };

  /* ---------- Header + mobile menu ---------- */
  var header = $('.site-header');
  function onScroll() { if (header) header.classList.toggle('scrolled', win.scrollY > 16); }
  onScroll(); win.addEventListener('scroll', onScroll, { passive: true });

  var menuBtn = $('.menu-btn'), navLinks = $('#nav-links');
  var topbar = $('.topbar');
  function setMenu(open) {
    doc.body.classList.toggle('menu-open', open);
    if (menuBtn) {
      menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      menuBtn.setAttribute('aria-label', open ? menuBtn.getAttribute('data-close') : menuBtn.getAttribute('data-open'));
    }
  }
  if (menuBtn && navLinks) {
    menuBtn.addEventListener('click', function () { setMenu(!doc.body.classList.contains('menu-open')); });
    navLinks.addEventListener('click', function (e) { if (e.target.closest('a')) setMenu(false); });
    doc.addEventListener('keydown', function (e) { if (e.key === 'Escape') setMenu(false); });
    win.addEventListener('resize', function () { if (win.innerWidth > 980) setMenu(false); });
  }

  /* ---------- Scroll reveal ---------- */
  var revealEls = $$('.reveal');
  if ('IntersectionObserver' in win && !reduce) {
    var io = new IntersectionObserver(function (es) {
      es.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); } });
    }, { threshold: 0.12, rootMargin: '0px 0px -5% 0px' });
    revealEls.forEach(function (el) { io.observe(el); });
  } else { revealEls.forEach(function (el) { el.classList.add('in'); }); }

  var yr = $('#year'); if (yr) yr.textContent = new Date().getFullYear();

  /* ---------- Hero film (shipping site): loads after the poster, skipped for reduced motion / data saver ---------- */
  var hv = $('.hero-media');
  var saveData = navigator.connection && navigator.connection.saveData;
  if (hv && !reduce && !saveData && hv.canPlayType('video/mp4')) {
    var reel = $('.reel'), reelT = reel && $('.reel-t', reel);
    hv.src = win.matchMedia('(min-width: 760px)').matches ? hv.getAttribute('data-src') : hv.getAttribute('data-src-sm');
    hv.addEventListener('playing', function () { hv.classList.add('on'); if (reel) reel.hidden = false; }, { once: true });
    var setReel = function (paused) {
      if (!reel) return;
      reel.setAttribute('aria-pressed', paused ? 'true' : 'false');
      reel.classList.toggle('paused', paused);
      reelT.textContent = reel.getAttribute(paused ? 'data-play' : 'data-pause');
    };
    if (reel) reel.addEventListener('click', function () {
      if (hv.paused) { var pr = hv.play(); if (pr && pr.catch) pr.catch(function () {}); setReel(false); }
      else { hv.pause(); setReel(true); }
    });
    var start = function () { var pr = hv.play(); if (pr && pr.catch) pr.catch(function () {}); };
    if (doc.readyState === 'complete') start(); else win.addEventListener('load', start, { once: true });
  }

  /* ---------- Quote finder: Ocean / Air / Road tabs set the service ---------- */
  var finder = $('.finder');
  if (finder) {
    var svcField = $('input[name="service"]', finder);
    $$('.finder-tabs button', finder).forEach(function (b) {
      b.addEventListener('click', function () {
        $$('.finder-tabs button', finder).forEach(function (x) { x.setAttribute('aria-selected', x === b ? 'true' : 'false'); });
        if (svcField) svcField.value = b.getAttribute('data-service');
      });
    });
  }

  /* ---------- World map: tabs highlight routes and zoom the view ---------- */
  var map = $('#wm');
  if (map) {
    var views = JSON.parse(map.getAttribute('data-views'));
    var routes = $$('.rt', map);
    var current = views.all.slice(), anim = 0;
    var tween = function (to) {
      win.cancelAnimationFrame(anim);
      var scaleLabels = function (v) { map.style.setProperty('--ls', (v[2] / 1000).toFixed(3)); };
      if (reduce) { map.setAttribute('viewBox', to.join(' ')); current = to.slice(); scaleLabels(current); return; }
      var from = current.slice(), t0 = null;
      var step = function (ts) {
        if (t0 === null) t0 = ts;
        var k = Math.min((ts - t0) / 800, 1), e = 1 - Math.pow(1 - k, 3);
        current = from.map(function (v, i) { return v + (to[i] - v) * e; });
        map.setAttribute('viewBox', current.join(' ')); scaleLabels(current);
        if (k < 1) anim = win.requestAnimationFrame(step);
      };
      anim = win.requestAnimationFrame(step);
    };
    var select = function (key) {
      routes.forEach(function (r) {
        var on = key === 'all' || r.getAttribute('data-region') === key;
        r.classList.toggle('dim', !on);
      });
      tween(views[key] || views.all);
    };
    $$('[data-map-tab]').forEach(function (b) {
      b.addEventListener('click', function () {
        $$('[data-map-tab]').forEach(function (x) { x.setAttribute('aria-selected', x === b ? 'true' : 'false'); });
        select(b.getAttribute('data-map-tab'));
      });
    });
    if (reduce) { $$('svg', map.parentNode).forEach(function (s) { if (s.pauseAnimations) s.pauseAnimations(); }); }
  }

  /* ---------- Port picker (shipping site) ---------- */
  var portData = $('#port-data');
  if (portData) {
    var P = JSON.parse(portData.textContent);
    var showPort = function (k) {
      var p = P[k]; if (!p) return;
      var set = function (id, v) { var el = $('#' + id); if (el) el.textContent = v; };
      set('pname', p.name); set('pdesc', p.desc); set('pkind', p.kind);
      var link = $('#plink'); if (link) link.href = 'https://www.google.com/maps/search/?api=1&query=' + p.q;
      $$('[data-port]').forEach(function (e) {
        var on = e.getAttribute('data-port') === k;
        e.classList.toggle('on', on);
        if (e.getAttribute('role') === 'tab') e.setAttribute('aria-selected', on ? 'true' : 'false');
      });
    };
    $$('[data-port]').forEach(function (e) {
      e.addEventListener('click', function () { showPort(e.getAttribute('data-port')); });
      if (e.tagName !== 'BUTTON') e.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); showPort(e.getAttribute('data-port')); }
      });
    });
    showPort(portData.getAttribute('data-first'));
  }

  /* ---------- Track band: shipment check <-> quick quote ---------- */
  var track = $('.track');
  if (track) {
    var tabs = $$('.switch .lbl', track);
    var apply = function (key) {
      tabs.forEach(function (l) {
        var on = l.getAttribute('data-for') === key;
        l.classList.toggle('on', on); l.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      $$('[data-pane]', track).forEach(function (el) { el.hidden = el.getAttribute('data-pane') !== key; });
    };
    tabs.forEach(function (l) { l.addEventListener('click', function () { apply(l.getAttribute('data-for')); }); });
  }

  /* ---------- "Check my shipment" opens WhatsApp with the reference filled in ---------- */
  var wa = $('.waform');
  if (wa) {
    wa.addEventListener('submit', function (e) {
      e.preventDefault();
      var ref = (wa.elements.ref.value || '').trim().slice(0, 60);
      var svc = wa.elements.svc ? wa.elements.svc.value : '';
      var msg = wa.getAttribute('data-msg').replace('{ref}', ref).replace('{svc}', svc);
      win.open('https://wa.me/' + wa.getAttribute('data-wa') + '?text=' + encodeURIComponent(msg), '_blank', 'noopener');
    });
  }

  /* ---------- Forms (quotation, contact, agency enquiry) ---------- */
  var form = $('#quoteForm') || $('#contactForm') || $('#enquiryForm');
  if (form) {
    var params = new URLSearchParams(win.location.search);
    var fill = { from: 'pickup', to: 'destination', service: 'service', port: 'port' };
    Object.keys(fill).forEach(function (k) {
      var v = params.get(k), f = v && form.elements[fill[k]];
      if (!f) return;
      if (f.tagName === 'SELECT') {
        for (var i = 0; i < f.options.length; i++) {
          if (f.options[i].value.toLowerCase() === v.toLowerCase()) { f.selectedIndex = i; break; }
        }
      } else { f.value = v.slice(0, 120); }
    });
    var started = Date.now(), statusEl = $('#formStatus');
    var say = function (msg, ok) {
      if (!statusEl) return;
      statusEl.textContent = msg; statusEl.className = 'status show ' + (ok ? 'ok' : 'err');
      if (statusEl.focus) statusEl.focus();
    };
    form.addEventListener('submit', function (e) {
      if (!win.fetch || !win.FormData) return;
      e.preventDefault();
      if (!form.reportValidity()) return;
      var btn = form.querySelector('button[type="submit"]'), label = btn ? btn.innerHTML : '';
      if (btn) { btn.disabled = true; btn.textContent = form.getAttribute('data-sending'); }
      var data = new FormData(form); data.set('elapsed', String(Date.now() - started));
      fetch(form.getAttribute('action'), { method: 'POST', body: data, headers: { 'Accept': 'application/json', 'X-Requested-With': 'fetch' } })
        .then(function (r) { return r.json().catch(function () { return { ok: false }; }); })
        .then(function (j) {
          if (j && j.ok) { win.location.href = form.getAttribute('data-thanks'); return; }
          say((j && j.message) || form.getAttribute('data-fail'), false);
          if (btn) { btn.disabled = false; btn.innerHTML = label; }
        })
        .catch(function () {
          say(form.getAttribute('data-net'), false);
          if (btn) { btn.disabled = false; btn.innerHTML = label; }
        });
    });
  }

  /* ---------- Count-up numbers (used only when real figures are added) ---------- */
  var counters = $$('[data-count]');
  if (counters.length) {
    var run = function (el) {
      var target = parseFloat(el.getAttribute('data-count')) || 0;
      if (reduce) { el.textContent = target.toLocaleString('en-US'); return; }
      var t0 = null;
      (function tick(ts) {
        if (t0 === null) t0 = ts;
        var k = Math.min((ts - t0) / 1600, 1), e = 1 - Math.pow(1 - k, 3);
        el.textContent = Math.round(target * e).toLocaleString('en-US');
        if (k < 1) win.requestAnimationFrame(tick);
      })(win.performance.now());
    };
    if ('IntersectionObserver' in win) {
      var co = new IntersectionObserver(function (es) {
        es.forEach(function (en) { if (en.isIntersecting) { run(en.target); co.unobserve(en.target); } });
      }, { threshold: 0.4 });
      counters.forEach(function (c) { co.observe(c); });
    } else { counters.forEach(run); }
  }
})();
