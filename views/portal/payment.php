<?php $open = !in_array($p->status, Payment::FINAL, true); $link = Payment::checkoutUrl($p); ?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="wl-card mb-3">
      <div class="card-header d-flex justify-content-between align-items-center"><span class="mono"><?= e($p->public_id) ?></span><?= status_badge($p->status) ?></div>
      <div class="p-3">
        <div class="input-group mb-3">
          <input class="form-control mono" readonly value="<?= e($link) ?>" id="link">
          <button class="btn btn-outline-secondary" data-copy="#link" type="button"><i class="bi bi-clipboard"></i> Copy</button>
          <a class="btn btn-outline-primary" href="<?= e($link) ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i> Open</a>
        </div>
        <dl class="row small mb-0">
          <dt class="col-4">Amount</dt><dd class="col-8"><?= e(number_format((float) $p->amount, 2) . ' ' . $p->currency) ?><?= (float) $p->amount_usd > 0 && $p->currency !== 'USD' ? ' <span class="text-body-secondary">(≈ ' . e(money((float) $p->amount_usd)) . ')</span>' : '' ?></dd>
          <?php if ($p->status === 'COMPLETED'): ?>
          <dt class="col-4">Fee</dt><dd class="col-8"><?= e(money((float) $p->fee_upstream + (float) $p->fee_platform)) ?></dd>
          <dt class="col-4">Credited</dt><dd class="col-8 fw-semibold text-success"><?= e(money((float) $p->net_amount)) ?></dd>
          <?php endif; ?>
          <?php if ($p->coin !== ''): ?>
          <dt class="col-4">Paid in</dt><dd class="col-8"><?= e(crypto_fmt($p->crypto_amount) . ' ' . $p->coin) ?> on <?= e($p->network) ?><?= (float) $p->received_crypto > 0 ? '<div class="text-body-secondary">received ' . e(crypto_fmt($p->received_crypto)) . '</div>' : '' ?></dd>
          <dt class="col-4">Address</dt><dd class="col-8 mono"><?= e($p->address) ?></dd>
          <?php endif; ?>
          <dt class="col-4">Order</dt><dd class="col-8"><?= e($p->order_id ?: '—') ?></dd>
          <dt class="col-4">Description</dt><dd class="col-8"><?= e($p->description ?: '—') ?></dd>
          <dt class="col-4">Customer</dt><dd class="col-8"><?= e($p->customer_email ?: '—') ?></dd>
          <dt class="col-4">Metadata</dt><dd class="col-8"><?= e($p->metadata ?: '—') ?></dd>
          <dt class="col-4">Created</dt><dd class="col-8"><?= e(fmt_dt($p->created_at)) ?> · via <?= e($p->source) ?></dd>
          <?php if ($p->completed_at): ?><dt class="col-4">Completed</dt><dd class="col-8"><?= e(fmt_dt($p->completed_at)) ?></dd><?php endif; ?>
          <?php if ($open && $p->expires_at): ?><dt class="col-4">Expires</dt><dd class="col-8"><?= e(fmt_dt($p->expires_at)) ?></dd><?php endif; ?>
        </dl>
      </div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="wl-card mb-3">
      <div class="card-header">Actions</div>
      <div class="p-3 d-grid gap-2">
        <?php if ($p->customer_email !== ''): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="email"><button class="btn btn-outline-primary w-100"><i class="bi bi-envelope"></i> Email link to <?= e($p->customer_email) ?></button></form><?php endif; ?>
        <?php if ($p->status === 'COMPLETED' && $p->webhook_url !== ''): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="resend_webhook"><button class="btn btn-outline-secondary w-100"><i class="bi bi-arrow-repeat"></i> Resend webhook</button></form><?php endif; ?>
        <?php if ($open): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-outline-danger w-100" data-confirm="Cancel this payment? The customer will no longer be able to pay it."><i class="bi bi-x-circle"></i> Cancel payment</button></form><?php endif; ?>
      </div>
    </div>
    <div class="wl-card">
      <div class="card-header">Webhook deliveries</div>
      <ul class="list-group list-group-flush small">
        <?php if (!$hooks): ?><li class="list-group-item text-body-secondary"><?= $p->webhook_url !== '' ? 'Nothing sent yet.' : 'No webhook URL on this payment.' ?></li><?php endif; ?>
        <?php foreach ($hooks as $h): ?>
          <li class="list-group-item">
            <div class="d-flex justify-content-between"><span class="mono"><?= e($h->event) ?></span><span class="badge text-bg-<?= $h->delivered_at ? 'success' : ((int) $h->attempts >= WebhookOut::MAX_ATTEMPTS ? 'danger' : 'warning') ?>"><?= $h->delivered_at ? 'delivered' : 'HTTP ' . (int) $h->last_status ?></span></div>
            <div class="text-body-secondary text-truncate"><?= e($h->url) ?> · <?= (int) $h->attempts ?> attempt(s)<?= $h->last_error !== '' ? ' · ' . e($h->last_error) : '' ?></div>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>
