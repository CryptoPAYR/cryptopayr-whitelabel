<div class="wl-pos" id="pos" data-currency="<?= e($currency) ?>" data-create="<?= e(url('/portal/pos')) ?>">
  <div class="wl-card wl-pos-pad" id="pos-pad">
    <div class="p-4">
      <div class="wl-pos-display"><span id="pos-amount">0.00</span> <small><?= e($currency) ?></small></div>
      <input class="form-control form-control-sm mt-2" id="pos-note" maxlength="120" placeholder="Note for this sale (optional)">
      <div class="wl-pos-keys mt-3">
        <?php foreach (['1', '2', '3', '4', '5', '6', '7', '8', '9', 'C', '0', '⌫'] as $k): ?><button type="button" class="btn btn-outline-secondary" data-key="<?= e($k) ?>"><?= e($k) ?></button><?php endforeach; ?>
      </div>
      <button type="button" class="btn btn-primary btn-lg w-100 mt-3" id="pos-charge"><i class="bi bi-qr-code"></i> Charge</button>
      <div class="alert alert-danger mt-3 mb-0 d-none" id="pos-error"></div>
    </div>
  </div>
  <div class="wl-card wl-pos-qr d-none" id="pos-show">
    <div class="p-4 text-center">
      <div class="wl-cx-to">Scan to pay</div>
      <div class="wl-pos-display mt-1" id="pos-show-amount"></div>
      <div class="wl-qr-wrap"><div class="wl-qr" id="pos-qr"></div></div>
      <div class="wl-cx-wait" id="pos-wait"><span class="wl-pulse"></span> Waiting for payment…</div>
      <div class="wl-cx-result d-none" id="pos-done"><div class="wl-check"><i class="bi bi-check-lg"></i></div><h2>Paid</h2></div>
      <div class="d-flex gap-2 mt-3 justify-content-center">
        <a class="btn btn-sm btn-outline-secondary" id="pos-open" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i> Open checkout</a>
        <button type="button" class="btn btn-sm btn-primary" id="pos-new"><i class="bi bi-plus-lg"></i> New sale</button>
      </div>
    </div>
  </div>
</div>
<?php View::$foot .= '<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>' . <<<'JS'
<script>
(function () {
  var d = document, root = d.getElementById('pos'); if (!root) return;
  var csrf = (d.querySelector('meta[name=csrf-token]') || {}).content || '';
  var cents = '', disp = d.getElementById('pos-amount'), err = d.getElementById('pos-error'), timer = null;
  var show = function () { var v = (parseInt(cents || '0', 10) / 100).toFixed(2); disp.textContent = v; return v; };
  d.querySelectorAll('[data-key]').forEach(function (b) {
    b.addEventListener('click', function () {
      var k = b.getAttribute('data-key');
      if (k === 'C') cents = ''; else if (k === '⌫') cents = cents.slice(0, -1); else if (cents.length < 9) cents = (cents + k).replace(/^0+/, '');
      show();
    });
  });
  d.addEventListener('keydown', function (e) {
    if (d.getElementById('pos-pad').classList.contains('d-none') || e.target.id === 'pos-note') return;
    if (/^[0-9]$/.test(e.key) && cents.length < 9) { cents = (cents + e.key).replace(/^0+/, ''); show(); }
    else if (e.key === 'Backspace') { cents = cents.slice(0, -1); show(); }
    else if (e.key === 'Enter') d.getElementById('pos-charge').click();
  });
  d.getElementById('pos-charge').addEventListener('click', function () {
    var amt = show(); if (parseFloat(amt) <= 0) return;
    err.classList.add('d-none');
    var body = new URLSearchParams({ amount: amt, currency: root.getAttribute('data-currency'), note: d.getElementById('pos-note').value, _csrf: csrf });
    fetch(root.getAttribute('data-create'), { method: 'POST', body: body, headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.status !== 'success') { err.textContent = j.error || 'Could not create the payment.'; err.classList.remove('d-none'); return; }
        d.getElementById('pos-pad').classList.add('d-none'); d.getElementById('pos-show').classList.remove('d-none');
        d.getElementById('pos-show-amount').textContent = j.data.amount;
        d.getElementById('pos-open').href = j.data.checkout_url;
        var q = d.getElementById('pos-qr'); q.innerHTML = '';
        if (window.QRCode) new QRCode(q, { text: j.data.checkout_url, width: 184, height: 184, correctLevel: QRCode.CorrectLevel.M });
        d.getElementById('pos-done').classList.add('d-none'); d.getElementById('pos-wait').classList.remove('d-none');
        clearInterval(timer);
        timer = setInterval(function () {
          fetch(j.data.status_url, { headers: { 'Accept': 'application/json' }, cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (s) {
            if (s.status === 'success' && s.data.status === 'COMPLETED') { clearInterval(timer); d.getElementById('pos-wait').classList.add('d-none'); d.getElementById('pos-done').classList.remove('d-none'); }
          }).catch(function () {});
        }, 4000);
      }).catch(function () { err.textContent = 'Network error.'; err.classList.remove('d-none'); });
  });
  d.getElementById('pos-new').addEventListener('click', function () {
    clearInterval(timer); cents = ''; show(); d.getElementById('pos-note').value = '';
    d.getElementById('pos-show').classList.add('d-none'); d.getElementById('pos-pad').classList.remove('d-none');
  });
})();
</script>
JS; ?>
