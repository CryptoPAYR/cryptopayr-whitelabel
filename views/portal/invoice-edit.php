<?php
$cur = (string) ($old['currency'] ?? setting('default_currency', 'USD'));
$currencies = array_unique([$cur, 'USD', 'EUR', 'GBP', 'CAD', 'AUD', 'CHF', 'JPY', 'INR', 'BRL', 'TRY', 'NGN', 'ZAR']);
$desc = array_values((array) ($old['item_desc'] ?? [''])); $qty = array_values((array) ($old['item_qty'] ?? ['1'])); $price = array_values((array) ($old['item_price'] ?? ['']));
if (!$desc) { $desc = ['']; $qty = ['1']; $price = ['']; }
?>
<form method="post" id="inv-form">
  <?= csrf_field() ?>
  <?php if ($inv): ?><input type="hidden" name="action" value="save"><?php endif; ?>
  <?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
  <div class="row g-3">
    <div class="col-xl-8">
      <div class="wl-card">
        <div class="card-header">Lines</div>
        <div class="p-3">
          <div id="inv-lines">
            <?php foreach ($desc as $i => $d): ?>
              <div class="row g-2 mb-2 inv-line">
                <div class="col-md-6"><input name="item_desc[]" class="form-control form-control-sm" placeholder="Description" value="<?= e($d) ?>" maxlength="255"></div>
                <div class="col-3 col-md-2"><input name="item_qty[]" class="form-control form-control-sm text-end" inputmode="decimal" value="<?= e(rtrim(rtrim((string) ($qty[$i] ?? '1'), '0'), '.') ?: '1') ?>" aria-label="Quantity"></div>
                <div class="col-6 col-md-3"><input name="item_price[]" class="form-control form-control-sm text-end" inputmode="decimal" placeholder="Unit price" value="<?= e((string) ($price[$i] ?? '')) ?>" aria-label="Unit price"></div>
                <div class="col-3 col-md-1 text-end"><button type="button" class="btn btn-sm btn-ghost inv-del" aria-label="Remove line"><i class="bi bi-x-lg"></i></button></div>
              </div>
            <?php endforeach; ?>
          </div>
          <button type="button" class="btn btn-sm btn-outline-secondary" id="inv-add"><i class="bi bi-plus-lg"></i> Add line</button>
          <div class="d-flex justify-content-end mt-3 fs-5 fw-bold text-body">Total&nbsp;<span id="inv-total">0.00</span>&nbsp;<span id="inv-cur"><?= e($cur) ?></span></div>
        </div>
      </div>
    </div>
    <div class="col-xl-4">
      <div class="wl-card">
        <div class="card-header">Details</div>
        <div class="p-3">
          <div class="mb-2"><label class="form-label">Customer name</label><input name="customer_name" class="form-control" maxlength="120" value="<?= e($old['customer_name'] ?? '') ?>"></div>
          <div class="mb-2"><label class="form-label">Customer email</label><input type="email" name="customer_email" class="form-control" value="<?= e($old['customer_email'] ?? '') ?>"><div class="form-text">The invoice is emailed here when you send it.</div></div>
          <div class="row g-2 mb-2">
            <div class="col-6"><label class="form-label">Currency</label><select name="currency" class="form-select" id="inv-currency"><?php foreach ($currencies as $c): ?><option <?= $c === $cur ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></div>
            <div class="col-6"><label class="form-label">Due date</label><input type="date" name="due_date" class="form-control" value="<?= e($old['due_date'] ?? '') ?>"></div>
          </div>
          <div class="mb-3"><label class="form-label">Notes</label><textarea name="notes" class="form-control" rows="3" maxlength="2000" placeholder="Payment terms, thank-you note…"><?= e($old['notes'] ?? '') ?></textarea></div>
          <?php if (!$inv): ?>
            <div class="d-grid gap-2">
              <button class="btn btn-primary" name="then" value="send"><i class="bi bi-send"></i> Create &amp; send</button>
              <button class="btn btn-outline-secondary" name="then" value="draft">Save as draft</button>
            </div>
          <?php else: ?>
            <button class="btn btn-primary w-100">Save draft</button>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</form>
<?php View::$foot .= <<<'JS'
<script>
(function () {
  var box = document.getElementById('inv-lines'), total = document.getElementById('inv-total');
  if (!box) return;
  var num = function (v) { v = parseFloat(String(v || '').replace(',', '.')); return isNaN(v) ? 0 : v; };
  var sum = function () {
    var t = 0;
    box.querySelectorAll('.inv-line').forEach(function (l) { t += num(l.querySelector('[name="item_qty[]"]').value) * num(l.querySelector('[name="item_price[]"]').value); });
    total.textContent = t.toFixed(2);
  };
  var wire = function (l) { l.querySelector('.inv-del').addEventListener('click', function () { if (box.querySelectorAll('.inv-line').length > 1) { l.remove(); sum(); } }); };
  box.querySelectorAll('.inv-line').forEach(wire);
  document.getElementById('inv-add').addEventListener('click', function () {
    var c = box.querySelector('.inv-line').cloneNode(true);
    c.querySelectorAll('input').forEach(function (i) { i.value = i.name === 'item_qty[]' ? '1' : ''; });
    box.appendChild(c); wire(c); c.querySelector('input').focus();
  });
  box.addEventListener('input', sum);
  document.getElementById('inv-currency').addEventListener('change', function (e) { document.getElementById('inv-cur').textContent = e.target.value; });
  sum();
})();
</script>
JS;
