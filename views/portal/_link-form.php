<?php
/** Create / edit form for a payment link or donation page. $f = current values, $isNew = creating. */
$kind = (string) ($f['kind'] ?? 'link');
$open = $kind === 'donation' || ($f['amount_type'] ?? (($f['amount'] ?? null) === null ? 'open' : 'fixed')) === 'open';
$cur = (string) ($f['currency'] ?? setting('default_currency', 'USD'));
$currencies = array_unique([$cur, 'USD', 'EUR', 'GBP', 'CAD', 'AUD', 'CHF', 'JPY', 'INR', 'BRL', 'TRY', 'NGN', 'ZAR']);
?>
<div data-link-form data-kind="<?= e($kind) ?>" data-open="<?= $open ? '1' : '0' ?>">
  <?php if (!empty($isNew)): ?>
    <div class="mb-3">
      <label class="form-label">Type</label>
      <div class="d-flex gap-2 flex-wrap">
        <?php if (feature('links')): ?><input type="radio" class="btn-check" name="kind" id="k-link" value="link" <?= $kind === 'link' ? 'checked' : '' ?>><label class="btn btn-sm btn-outline-secondary" for="k-link"><i class="bi bi-link-45deg"></i> Payment link</label><?php endif; ?>
        <?php if (feature('donations')): ?><input type="radio" class="btn-check" name="kind" id="k-don" value="donation" <?= $kind === 'donation' ? 'checked' : '' ?>><label class="btn btn-sm btn-outline-secondary" for="k-don"><i class="bi bi-heart"></i> Donation page</label><?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
  <div class="row g-3">
    <div class="col-md-8"><label class="form-label">Title</label><input name="title" class="form-control" maxlength="120" required value="<?= e($f['title'] ?? '') ?>" placeholder="Consulting hour · Support our project"></div>
    <div class="col-md-4"><label class="form-label">Currency</label><select name="currency" class="form-select"><?php foreach ($currencies as $c): ?><option <?= $c === $cur ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></div>
    <div class="col-12"><label class="form-label">Description <span class="text-body-secondary">(optional)</span></label><textarea name="description" class="form-control" rows="2" maxlength="1000"><?= e($f['description'] ?? '') ?></textarea></div>
    <div class="col-12 lf-link">
      <label class="form-label">Amount</label>
      <div class="d-flex gap-3 mb-2 small">
        <label class="form-check"><input class="form-check-input" type="radio" name="amount_type" value="fixed" <?= !$open ? 'checked' : '' ?>> <span class="form-check-label">Fixed amount</span></label>
        <label class="form-check"><input class="form-check-input" type="radio" name="amount_type" value="open" <?= $open ? 'checked' : '' ?>> <span class="form-check-label">Customer enters the amount</span></label>
      </div>
    </div>
    <div class="col-md-6 lf-fixed"><label class="form-label">Price</label><input name="amount" class="form-control" inputmode="decimal" value="<?= e(isset($f['amount']) && $f['amount'] !== null ? $f['amount'] : '') ?>" placeholder="49.00"></div>
    <div class="col-md-6 lf-open"><label class="form-label">Minimum <span class="text-body-secondary">(optional)</span></label><input name="min_amount" class="form-control" inputmode="decimal" value="<?= e((float) ($f['min_amount'] ?? 0) > 0 ? $f['min_amount'] : '') ?>" placeholder="0.00"></div>
    <div class="col-md-6 lf-donation"><label class="form-label">Suggested amounts</label><input name="suggested" class="form-control" value="<?= e($f['suggested'] ?? '5,10,25,50') ?>" placeholder="5, 10, 25, 50"><div class="form-text">Up to six, comma separated. Donors can always enter their own.</div></div>
    <div class="col-md-6"><label class="form-label">After payment, send buyers to <span class="text-body-secondary">(optional)</span></label><input name="success_url" class="form-control" value="<?= e($f['success_url'] ?? '') ?>" placeholder="https://yoursite.com/thanks"></div>
    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="collect_email" id="lf-email" value="1" <?= !empty($f['collect_email']) ? 'checked' : '' ?>><label class="form-check-label" for="lf-email">Ask for the buyer's email (for receipts and your records)</label></div></div>
  </div>
</div>
<?php View::$foot .= <<<'JS'
<script>
(function () {
  document.querySelectorAll('[data-link-form]').forEach(function (f) {
    var sync = function () {
      var k = (f.querySelector('[name=kind]:checked') || {}).value || f.getAttribute('data-kind');
      var open = k === 'donation' || ((f.querySelector('[name=amount_type]:checked') || {}).value === 'open');
      f.querySelectorAll('.lf-link').forEach(function (el) { el.style.display = k === 'donation' ? 'none' : ''; });
      f.querySelectorAll('.lf-fixed').forEach(function (el) { el.style.display = open ? 'none' : ''; });
      f.querySelectorAll('.lf-open').forEach(function (el) { el.style.display = open && k !== 'donation' ? '' : 'none'; });
      f.querySelectorAll('.lf-donation').forEach(function (el) { el.style.display = k === 'donation' ? '' : 'none'; });
    };
    f.addEventListener('change', sync); sync();
  });
})();
</script>
JS;
