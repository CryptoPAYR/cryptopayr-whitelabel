<div class="row justify-content-center"><div class="col-lg-7">
<div class="wl-card">
  <div class="card-header">Create a payment</div>
  <div class="p-4">
    <?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <div class="row g-3">
        <div class="col-7"><label class="form-label">Amount</label><input type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-lg" required value="<?= e($old['amount'] ?? '') ?>" autofocus></div>
        <div class="col-5"><label class="form-label">Currency</label><select name="currency" class="form-select form-select-lg"><?php foreach ($currencies as $c): ?><option <?= ($old['currency'] ?? 'USD') === $c ? 'selected' : '' ?>><?= $c ?></option><?php endforeach; ?></select></div>
        <div class="col-12"><label class="form-label">Description <span class="text-body-secondary">(shown to the customer)</span></label><input name="description" class="form-control" maxlength="255" value="<?= e($old['description'] ?? '') ?>"></div>
        <div class="col-md-6"><label class="form-label">Your order reference</label><input name="order_id" class="form-control" maxlength="120" value="<?= e($old['order_id'] ?? '') ?>"></div>
        <div class="col-md-6"><label class="form-label">Customer email</label><input type="email" name="customer_email" class="form-control" value="<?= e($old['customer_email'] ?? '') ?>"></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="send_email" id="send_email" value="1" <?= !empty($old['send_email']) ? 'checked' : '' ?>><label class="form-check-label" for="send_email">Email the payment link to the customer</label></div></div>
        <div class="col-12">
          <a class="small" data-bs-toggle="collapse" href="#adv">Advanced: redirect &amp; webhook URLs</a>
          <div class="collapse mt-2" id="adv">
            <div class="row g-2">
              <div class="col-12"><input name="success_url" class="form-control form-control-sm" placeholder="Success URL (https://…)" value="<?= e($old['success_url'] ?? '') ?>"></div>
              <div class="col-12"><input name="cancel_url" class="form-control form-control-sm" placeholder="Cancel URL" value="<?= e($old['cancel_url'] ?? '') ?>"></div>
              <div class="col-12"><input name="webhook_url" class="form-control form-control-sm" placeholder="Webhook URL (defaults to your account webhook)" value="<?= e($old['webhook_url'] ?? '') ?>"></div>
              <div class="col-12"><input name="metadata" class="form-control form-control-sm" placeholder="Metadata (returned in the webhook)" maxlength="255" value="<?= e($old['metadata'] ?? '') ?>"></div>
            </div>
          </div>
        </div>
      </div>
      <button class="btn btn-primary btn-lg w-100 mt-4">Create payment link</button>
    </form>
  </div>
</div>
</div></div>
