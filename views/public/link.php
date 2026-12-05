<?php $merchantName = $merchant ? ($merchant->business_name ?: $merchant->name ?: setting('site_title')) : setting('site_title'); ?>
<div class="card wl-checkout">
  <div class="card-body">
    <div class="wl-cx-head">
      <div class="min-w-0">
        <div class="wl-cx-to"><?= te('cx.pay_to') ?></div>
        <div class="wl-cx-merchant"><?= e($merchantName) ?></div>
        <div class="wl-cx-meta"><?= e($l->title) ?></div>
      </div>
      <?php if ($l->amount !== null): ?><div class="wl-cx-amount"><strong><?= e(number_format((float) $l->amount, 2)) ?></strong><span><?= e($l->currency) ?></span></div><?php endif; ?>
    </div>
    <div class="wl-cx-sep"></div>
    <?php if ($l->description !== ''): ?><p class="small text-body-secondary" style="white-space:pre-line"><?= e($l->description) ?></p><?php endif; ?>
    <?php if (!$active): ?>
      <div class="alert alert-warning mb-0"><?= te('lk.inactive') ?></div>
    <?php else: ?>
      <?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <?php if ($l->amount === null): ?>
          <div class="mb-3">
            <label class="form-label" for="amount"><?= te('lk.amount') ?></label>
            <div class="input-group input-group-lg">
              <input id="amount" name="amount" class="form-control" inputmode="decimal" required placeholder="0.00" value="<?= e($old['amount'] ?? '') ?>" autofocus>
              <span class="input-group-text"><?= e($l->currency) ?></span>
            </div>
            <?php if ((float) $l->min_amount > 0): ?><div class="form-text"><?= te('lk.min', ['amount' => number_format((float) $l->min_amount, 2) . ' ' . $l->currency]) ?></div><?php endif; ?>
          </div>
        <?php endif; ?>
        <?php if ((int) $l->collect_email): ?>
          <div class="mb-3">
            <label class="form-label" for="email"><?= te('lk.email') ?></label>
            <input id="email" type="email" name="email" class="form-control" autocomplete="email" value="<?= e($old['email'] ?? '') ?>">
            <div class="form-text"><?= te('lk.email_hint') ?></div>
          </div>
        <?php endif; ?>
        <button class="btn btn-primary btn-lg w-100"><?= $l->amount !== null ? te('lk.pay', ['amount' => number_format((float) $l->amount, 2) . ' ' . $l->currency]) : te('lk.continue') ?> <i class="bi bi-arrow-right"></i></button>
      </form>
    <?php endif; ?>
  </div>
</div>
