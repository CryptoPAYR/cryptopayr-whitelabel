<?php $open = !in_array($p->status, Payment::FINAL, true); ?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="wl-card mb-3">
      <div class="card-header d-flex justify-content-between align-items-center"><span class="mono"><?= e($p->public_id) ?></span><?= status_badge($p->status) ?></div>
      <div class="p-3">
        <dl class="row small mb-0">
          <dt class="col-4">Merchant</dt><dd class="col-8"><a href="<?= e(url('/admin/merchants/' . $p->user_id)) ?>"><?= e($m ? ($m->business_name ?: $m->email) : '#' . $p->user_id) ?></a></dd>
          <dt class="col-4">Amount</dt><dd class="col-8"><?= e(number_format((float) $p->amount, 2) . ' ' . $p->currency) ?> <span class="text-body-secondary">(≈ <?= e(money((float) $p->amount_usd)) ?>)</span></dd>
          <dt class="col-4">CryptoPayr fee</dt><dd class="col-8"><?= e(money((float) $p->fee_upstream)) ?></dd>
          <dt class="col-4">Our fee</dt><dd class="col-8"><?= e(money((float) $p->fee_platform)) ?></dd>
          <dt class="col-4">Merchant net</dt><dd class="col-8 fw-semibold"><?= e(money((float) $p->net_amount)) ?><?= (int) $p->credited ? ' <span class="badge text-bg-success">credited</span>' : '' ?></dd>
          <dt class="col-4">Upstream tid</dt><dd class="col-8 mono"><?= e($p->upstream_tid ?: '—') ?></dd>
          <?php if ($p->coin !== ''): ?>
          <dt class="col-4">Deposit</dt><dd class="col-8"><?= e(crypto_fmt($p->crypto_amount) . ' ' . $p->coin) ?> on <?= e($p->network) ?><div class="text-body-secondary">received <?= e(crypto_fmt($p->received_crypto)) ?></div><div class="mono"><?= e($p->address) ?></div></dd>
          <?php endif; ?>
          <dt class="col-4">Order / meta</dt><dd class="col-8"><?= e($p->order_id ?: '—') ?> / <?= e($p->metadata ?: '—') ?></dd>
          <dt class="col-4">Customer</dt><dd class="col-8"><?= e($p->customer_email ?: '—') ?></dd>
          <dt class="col-4">Webhook URL</dt><dd class="col-8 text-break"><?= e($p->webhook_url ?: '—') ?></dd>
          <dt class="col-4">Source / IP</dt><dd class="col-8"><?= e($p->source) ?> · <?= e($p->ip) ?></dd>
          <dt class="col-4">Created</dt><dd class="col-8"><?= e(fmt_dt($p->created_at)) ?></dd>
          <dt class="col-4">Completed</dt><dd class="col-8"><?= e(fmt_dt($p->completed_at)) ?></dd>
          <dt class="col-4">Last checked</dt><dd class="col-8"><?= e(fmt_dt($p->last_checked_at)) ?></dd>
        </dl>
      </div>
    </div>
    <div class="wl-card">
      <div class="card-header">Inbound CryptoPayr webhooks</div>
      <ul class="list-group list-group-flush small">
        <?php if (!$inbound): ?><li class="list-group-item text-body-secondary">None received.</li><?php endif; ?>
        <?php foreach ($inbound as $w): ?><li class="list-group-item"><span class="badge text-bg-<?= (int) $w->sig_valid ? 'success' : 'danger' ?>"><?= (int) $w->sig_valid ? 'signed' : 'BAD SIG' ?></span> <?= e($w->status) ?> → <?= e($w->outcome) ?> <span class="text-body-secondary"><?= e(fmt_dt($w->created_at)) ?></span></li><?php endforeach; ?>
      </ul>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="wl-card mb-3">
      <div class="card-header">Actions</div>
      <div class="p-3 d-grid gap-2">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="sync"><button class="btn btn-outline-primary w-100"><i class="bi bi-arrow-repeat"></i> Sync from CryptoPayr</button></form>
        <?php if ($open): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="recheck"><button class="btn btn-outline-primary w-100"><i class="bi bi-search"></i> Re-scan chain (recheck)</button></form>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-outline-danger w-100" data-confirm="Cancel this payment?">Cancel payment</button></form>
        <?php endif; ?>
        <?php if ($p->status === 'COMPLETED' && $p->webhook_url !== ''): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="resend_webhook"><button class="btn btn-outline-secondary w-100">Resend merchant webhook</button></form><?php endif; ?>
        <a href="<?= e(Payment::checkoutUrl($p)) ?>" target="_blank" rel="noopener" class="btn btn-outline-secondary">Open checkout page</a>
      </div>
    </div>
    <div class="wl-card">
      <div class="card-header">Outbound webhooks (to merchant)</div>
      <ul class="list-group list-group-flush small">
        <?php if (!$hooks): ?><li class="list-group-item text-body-secondary">None.</li><?php endif; ?>
        <?php foreach ($hooks as $h): ?><li class="list-group-item"><div class="d-flex justify-content-between"><span class="mono"><?= e($h->event) ?></span><span class="badge text-bg-<?= $h->delivered_at ? 'success' : 'warning' ?>"><?= $h->delivered_at ? 'delivered' : 'HTTP ' . (int) $h->last_status ?></span></div><div class="text-body-secondary"><?= (int) $h->attempts ?> attempt(s)<?= $h->last_error !== '' ? ' · ' . e($h->last_error) : '' ?></div></li><?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>
