/* Hosted checkout: coin picker, QR, countdown, status polling. The browser
   only *displays* state — settlement is decided server-side. */
(function () {
  'use strict';
  var d = document, root = d.getElementById('checkout');
  if (!root) return;
  var csrf = (d.querySelector('meta[name=csrf-token]') || {}).content || '';
  var status = root.getAttribute('data-status');
  var L = {};
  try { L = JSON.parse(root.getAttribute('data-i18n') || '{}'); } catch (e) {}
  var t = function (k, fallback, vars) {
    var s = L[k] || fallback;
    Object.keys(vars || {}).forEach(function (v) { s = s.split(':' + v).join(vars[v]); });
    return s;
  };

  // ── Completed page: auto-return after a short pause ─────────────────────
  if (status === 'COMPLETED') {
    var to = root.getAttribute('data-redirect');
    if (to) setTimeout(function () { window.location.href = to; }, 4000);
    return;
  }

  // ── Coin picker ─────────────────────────────────────────────────────────
  var grid = d.getElementById('coin-grid');
  if (grid) {
    var form = d.getElementById('coin-form'), fCoin = d.getElementById('f-coin'), fNet = d.getElementById('f-network');
    var np = d.getElementById('network-pick'), npCoin = d.getElementById('np-coin'), nl = d.getElementById('network-list');
    var busy = d.getElementById('coin-busy'), err = d.getElementById('coin-error'), search = d.getElementById('coin-search');

    var submit = function (coin, network) {
      fCoin.value = coin; fNet.value = network || '';
      busy.style.display = ''; err.classList.add('d-none'); np.classList.add('d-none');
      var body = new FormData(form); body.append('ajax', '1');
      fetch(form.action, { method: 'POST', body: body, headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (j.status === 'success' && j.data && j.data.redirect) { window.location.href = j.data.redirect; return; }
          busy.style.display = 'none'; err.textContent = j.error || t('js.pick_failed', 'Could not prepare that coin. Try another.'); err.classList.remove('d-none');
        })
        .catch(function () { busy.style.display = 'none'; err.textContent = t('js.network_error', 'Network error, please try again.'); err.classList.remove('d-none'); });
    };

    grid.querySelectorAll('.wl-coin-btn').forEach(function (b) {
      b.addEventListener('click', function () {
        grid.querySelectorAll('.wl-coin-btn').forEach(function (x) { x.classList.remove('active'); });
        b.classList.add('active');
        var nets = [];
        try { nets = JSON.parse(b.getAttribute('data-networks') || '[]'); } catch (e) {}
        if (nets.length <= 1) { submit(b.getAttribute('data-coin'), nets[0] ? nets[0].network : ''); return; }
        npCoin.textContent = b.getAttribute('data-coin') + ' (' + b.getAttribute('data-name') + ')';
        nl.innerHTML = '';
        nets.forEach(function (n) {
          var x = d.createElement('button'); x.type = 'button'; x.className = 'btn btn-outline-primary btn-sm'; x.textContent = n.label || n.network;
          x.addEventListener('click', function () { submit(b.getAttribute('data-coin'), n.network); });
          nl.appendChild(x);
        });
        np.classList.remove('d-none'); np.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      });
    });
    if (search) search.addEventListener('input', function () {
      var q = search.value.trim().toLowerCase();
      grid.querySelectorAll('.wl-coin-btn').forEach(function (b) {
        var hit = !q || b.getAttribute('data-coin').toLowerCase().indexOf(q) >= 0 || (b.getAttribute('data-name') || '').toLowerCase().indexOf(q) >= 0;
        b.classList.toggle('d-none', !hit);
      });
    });
    return;
  }

  // ── Deposit page ────────────────────────────────────────────────────────
  var qr = d.getElementById('qr');
  if (qr && window.QRCode) {
    try { new QRCode(qr, { text: qr.getAttribute('data-qr'), width: 184, height: 184, correctLevel: QRCode.CorrectLevel.M }); } catch (e) {}
  }

  var left = parseInt(root.getAttribute('data-expires'), 10) || 0, timerEl = d.getElementById('timer');
  var stDeposit = d.getElementById('state-deposit'), stDone = d.getElementById('state-completed'), stExp = d.getElementById('state-expired');
  var partial = d.getElementById('partial'), msg = d.getElementById('recheck-msg');
  var finished = false;

  var show = function (el) { [stDeposit, stDone, stExp].forEach(function (x) { if (x) x.classList.add('d-none'); }); if (el) el.classList.remove('d-none'); };
  var tick = function () {
    if (finished) return;
    if (left <= 0) { timerEl.textContent = '00:00'; show(stExp); return; }
    left--; var m = Math.floor(left / 60), s = left % 60;
    timerEl.textContent = (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
  };
  tick(); setInterval(tick, 1000);

  var apply = function (data) {
    if (data.partial) { partial.textContent = t('js.partial', 'Partial payment received: :received of :expected :coin. Send the remaining :remaining :coin to the same address.', { received: data.received, expected: data.expected, coin: data.coin, remaining: data.remaining }); partial.classList.remove('d-none'); }
    if (data.status === 'COMPLETED') {
      finished = true; show(stDone);
      var btn = d.getElementById('btn-return');
      if (data.redirect && btn) { btn.href = data.redirect; btn.classList.remove('d-none'); setTimeout(function () { window.location.href = data.redirect; }, 4000); }
      try { if (window.opener) window.opener.postMessage({ type: 'payment', status: 'COMPLETED', id: data.id }, '*'); } catch (e) {}
    } else if (data.status === 'EXPIRED' || data.status === 'CANCELLED') {
      finished = true; show(stExp);
    } else if (typeof data.expires_in === 'number' && data.expires_in > 0) { left = data.expires_in; }
  };

  var poll = function () {
    if (finished) return;
    fetch(root.getAttribute('data-status-url'), { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
      .then(function (r) { return r.json(); }).then(function (j) { if (j.status === 'success') apply(j.data); }).catch(function () {});
  };
  setInterval(poll, 5000);

  var recheck = function (btn) {
    if (finished) return;
    btn.disabled = true; var h = btn.innerHTML; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> ' + t('js.checking', 'Checking…');
    fetch(root.getAttribute('data-recheck-url'), { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf, 'Content-Type': 'application/x-www-form-urlencoded' }, body: '_csrf=' + encodeURIComponent(csrf) })
      .then(function (r) { return r.json(); })
      .then(function (j) { if (j.status === 'success') { apply(j.data); if (msg && !finished) msg.textContent = j.data.message || t('js.none_yet', 'No payment detected yet. Confirmations can take a few minutes.'); } })
      .catch(function () { if (msg) msg.textContent = t('js.check_failed', 'Could not check right now.'); })
      .finally(function () { btn.disabled = false; btn.innerHTML = h; });
  };
  ['btn-recheck', 'btn-recheck-2'].forEach(function (id) { var b = d.getElementById(id); if (b) b.addEventListener('click', function () { recheck(b); }); });
})();
