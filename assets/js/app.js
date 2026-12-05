/* Shared UI behaviour: theme toggle, sidebar, copy buttons, confirm dialogs. */
(function () {
  'use strict';
  var d = document;

  // Theme
  d.querySelectorAll('[data-wl-theme-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      var cur = d.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
      d.documentElement.setAttribute('data-bs-theme', cur);
      d.cookie = 'wl_theme=' + cur + ';path=/;max-age=31536000;samesite=lax';
    });
  });

  // Sidebar (mobile)
  d.querySelectorAll('[data-wl-sidebar-open]').forEach(function (b) { b.addEventListener('click', function () { d.body.classList.add('wl-sidebar-open'); }); });
  d.querySelectorAll('[data-wl-sidebar-close]').forEach(function (b) { b.addEventListener('click', function () { d.body.classList.remove('wl-sidebar-open'); }); });

  // Public site: mobile menu + header border once scrolled
  var menuBtn = d.querySelector('[data-wl-menu]'), menu = d.getElementById('mobmenu');
  if (menuBtn && menu) menuBtn.addEventListener('click', function () {
    var open = menu.classList.toggle('open');
    menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
  if (menu) menu.querySelectorAll('a').forEach(function (a) { a.addEventListener('click', function () { menu.classList.remove('open'); }); });
  var topnav = d.getElementById('topnav');
  if (topnav) {
    var onScroll = function () { topnav.classList.toggle('scrolled', window.scrollY > 8); };
    window.addEventListener('scroll', onScroll, { passive: true }); onScroll();
  }

  // Copy-to-clipboard
  d.querySelectorAll('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var sel = b.getAttribute('data-copy'), t = null;
      try { t = sel ? d.querySelector(sel) : null; } catch (e) {}
      var text = t ? (t.value !== undefined ? t.value : t.textContent) : b.getAttribute('data-copy-text');
      if (!text) return;
      var done = function () { var h = b.innerHTML; b.innerHTML = '<i class="bi bi-check-lg"></i>'; setTimeout(function () { b.innerHTML = h; }, 1200); };
      if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, done);
      else { var ta = d.createElement('textarea'); ta.value = text; d.body.appendChild(ta); ta.select(); try { d.execCommand('copy'); } catch (e) {} d.body.removeChild(ta); done(); }
    });
  });

  // Confirm dialogs on forms/buttons
  d.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (ev) { if (!window.confirm(el.getAttribute('data-confirm'))) { ev.preventDefault(); ev.stopImmediatePropagation(); } });
  });

  // Auto-submit selects
  d.querySelectorAll('[data-autosubmit]').forEach(function (el) { el.addEventListener('change', function () { el.form && el.form.submit(); }); });

  // Payout fee preview
  var po = d.getElementById('payout-form');
  if (po) {
    var amt = po.querySelector('[name=amount]'), cur = po.querySelector('[name=currency]'), net = po.querySelector('[name=network]'), out = d.getElementById('payout-preview');
    var timer = null;
    var networks = {};
    try { networks = JSON.parse(po.getAttribute('data-networks') || '{}'); } catch (e) {}
    var fillNetworks = function () {
      var list = networks[cur.value] || [];
      net.innerHTML = '';
      list.forEach(function (n) { var o = d.createElement('option'); o.value = n.network; o.textContent = n.label || n.network; net.appendChild(o); });
    };
    var preview = function () {
      var a = parseFloat(amt.value);
      if (!(a > 0) || !cur.value) { out.innerHTML = ''; return; }
      out.innerHTML = '<span class="text-body-secondary">Calculating…</span>';
      fetch(po.getAttribute('data-estimate') + '?amount=' + encodeURIComponent(a) + '&currency=' + encodeURIComponent(cur.value) + '&network=' + encodeURIComponent(net.value), { headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (j.status !== 'success') { out.innerHTML = '<span class="text-danger">' + (j.error || 'Could not estimate') + '</span>'; return; }
          out.innerHTML = 'Fee <strong>$' + Number(j.data.fee).toFixed(2) + '</strong> · You receive approx. <strong>$' + Number(j.data.receive_estimate).toFixed(2) + '</strong> in ' + j.data.currency;
        }).catch(function () { out.innerHTML = ''; });
    };
    var schedule = function () { clearTimeout(timer); timer = setTimeout(preview, 400); };
    cur.addEventListener('change', function () { fillNetworks(); schedule(); });
    net.addEventListener('change', schedule);
    amt.addEventListener('input', schedule);
    if (!net.options.length) fillNetworks();
    po.querySelectorAll('[data-max]').forEach(function (b) { b.addEventListener('click', function () { amt.value = b.getAttribute('data-max'); schedule(); }); });
    schedule();
  }

  // Admin → Appearance: live preview + shuffle. Mirrors app/Theme.php (tokens for a custom colour are computed here).
  var ap = d.getElementById('wl-appearance');
  if (ap) {
    var cfg = {};
    try { cfg = JSON.parse(ap.getAttribute('data-theme-config') || '{}'); } catch (e) {}
    var root = d.documentElement, vars = d.getElementById('wl-brand-vars'), colorIn = ap.querySelector('[data-wl-custom-color]');
    var ch = function (h) { return [1, 3, 5].map(function (i) { return parseInt(h.substr(i, 2), 16); }); };
    var hex = function (c) { return '#' + c.map(function (v) { return ('0' + Math.round(v).toString(16)).slice(-2); }).join(''); };
    var mix = function (a, b, t) { var x = ch(a), y = ch(b); return hex(x.map(function (v, i) { return v + (y[i] - v) * t; })); };
    var lum = function (h) { var c = ch(h).map(function (v) { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }); return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2]; };
    var onWcag = function (h) { var l = lum(h); return (l + 0.05) / (lum('#0b0f1a') + 0.05) > 1.05 / (l + 0.05) ? '#0b0f1a' : '#ffffff'; };
    var onLight = function (h) { var c = ch(h); return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2] > 170 ? '#0b0f1a' : '#ffffff'; };
    var customCss = function (c) {
      if (!/^#[0-9a-f]{6}$/i.test(c)) return '';
      var dk = mix(c, '#ffffff', 0.16), hover = mix(c, '#000000', 0.14);
      var decl = function (o) { return Object.keys(o).map(function (k) { return k + ':' + o[k]; }).join(';'); };
      return ':root,[data-bs-theme=light]{' + decl({ '--wl-brand': c, '--wl-brand-rgb': ch(c).join(','), '--wl-brand-dark': hover, '--wl-on-brand': onLight(c), '--wl-accent': hover, '--wl-accent-rgb': ch(hover).join(',') }) + '}'
        + '[data-bs-theme=dark]{' + decl({ '--wl-brand': dk, '--wl-brand-rgb': ch(dk).join(','), '--wl-brand-dark': c, '--wl-on-brand': onWcag(dk), '--wl-accent': c, '--wl-accent-rgb': ch(c).join(',') }) + '}';
    };
    var loadFont = function (pack) {
      var url = (cfg.fonts || {})[pack]; if (!url) return;
      if (d.querySelector('link[data-wl-font-pack="' + pack + '"]')) return;
      var cur = d.getElementById('wl-fonts'); if (cur && cur.getAttribute('href') === url) return;
      var l = d.createElement('link'); l.rel = 'stylesheet'; l.href = url; l.setAttribute('data-wl-font-pack', pack); d.head.appendChild(l);
    };
    var apply = function () {
      ap.querySelectorAll('input[data-wl-knob]:checked').forEach(function (i) {
        var k = i.getAttribute('data-wl-knob'), v = i.value;
        root.setAttribute('data-wl-' + k, v);
        if (k === 'preset') {
          root.setAttribute('data-wl-tone', (cfg.tones || {})[v] || 'slate');
          if (vars) vars.textContent = v === 'custom' ? customCss(colorIn ? colorIn.value : '') : ((cfg.css || {})[v] || '');
        }
        if (k === 'font') loadFont(v);
      });
    };
    ap.addEventListener('change', apply);
    if (colorIn) colorIn.addEventListener('input', function () {
      var c = ap.querySelector('input[name=theme_preset][value=custom]'); if (c) c.checked = true;
      apply();
    });
    ap.addEventListener('reset', function () { setTimeout(apply, 0); });
    d.querySelectorAll('[data-wl-shuffle]').forEach(function (b) {
      b.addEventListener('click', function () {
        var groups = {};
        ap.querySelectorAll('input[data-wl-knob]').forEach(function (i) {
          if (i.name === 'theme_preset' && i.value === 'custom') return;
          (groups[i.name] = groups[i.name] || []).push(i);
        });
        Object.keys(groups).forEach(function (n) { var g = groups[n]; g[Math.floor(Math.random() * g.length)].checked = true; });
        apply();
      });
    });
  }
})();
