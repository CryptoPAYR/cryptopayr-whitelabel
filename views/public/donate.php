<?php
$merchantName = $merchant ? ($merchant->business_name ?: $merchant->name ?: setting('site_title')) : setting('site_title');
$sugg = PaymentLink::suggestions($l);
$sel = (string) ($old['amount'] ?? (string) ($sugg[1] ?? $sugg[0]));
$fmt = fn($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
?>
<div class="card wl-checkout wl-donate">
  <div class="card-body">
    <div class="text-center mb-3">
      <div class="wl-donate-icon"><i class="bi bi-heart-fill"></i></div>
      <div class="wl-cx-to mt-3"><?= te('lk.donate_to', ['name' => $merchantName]) ?></div>
      <h1 class="h4 mt-1 mb-0"><?= e($l->title) ?></h1>
    </div>
    <?php if ($l->description !== ''): ?><p class="small text-body-secondary text-center" style="white-space:pre-line"><?= e($l->description) ?></p><?php endif; ?>
    <div class="wl-cx-sep"></div>
    <?php if (!$active): ?>
      <div class="alert alert-warning mb-0"><?= te('lk.inactive') ?></div>
    <?php else: ?>
      <?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
      <form method="post" novalidate id="donate-form">
        <?= csrf_field() ?>
        <label class="form-label"><?= te('lk.amount') ?> (<?= e($l->currency) ?>)</label>
        <div class="wl-amounts mb-2">
          <?php foreach ($sugg as $v): ?>
            <input type="radio" class="btn-check" name="amount" id="amt-<?= e($fmt($v)) ?>" value="<?= e($fmt($v)) ?>" <?= $sel === $fmt($v) ? 'checked' : '' ?>>
            <label class="btn btn-outline-primary" for="amt-<?= e($fmt($v)) ?>"><?= e($fmt($v)) ?></label>
          <?php endforeach; ?>
          <input type="radio" class="btn-check" name="amount" id="amt-custom" value="custom" <?= $sel === 'custom' || ($sel !== '' && !in_array($sel, array_map($fmt, $sugg), true)) ? 'checked' : '' ?>>
          <label class="btn btn-outline-primary" for="amt-custom"><?= te('lk.custom') ?></label>
        </div>
        <div class="mb-3"><input name="custom_amount" class="form-control" inputmode="decimal" placeholder="<?= te('lk.enter_amount') ?>" value="<?= e($old['custom_amount'] ?? '') ?>" aria-label="<?= te('lk.enter_amount') ?>"
          onfocus="document.getElementById('amt-custom').checked=true"></div>
        <div class="row g-2 mb-2">
          <div class="col-sm-6"><input name="name" class="form-control" maxlength="60" placeholder="<?= te('lk.name') ?>" value="<?= e($old['name'] ?? '') ?>" aria-label="<?= te('lk.name') ?>"></div>
          <?php if ((int) $l->collect_email): ?><div class="col-sm-6"><input type="email" name="email" class="form-control" placeholder="<?= te('lk.email') ?>" value="<?= e($old['email'] ?? '') ?>" aria-label="<?= te('lk.email') ?>" autocomplete="email"></div><?php endif; ?>
        </div>
        <div class="mb-3"><textarea name="message" class="form-control" rows="2" maxlength="120" placeholder="<?= te('lk.message') ?>" aria-label="<?= te('lk.message') ?>"><?= e($old['message'] ?? '') ?></textarea></div>
        <button class="btn btn-primary btn-lg w-100"><i class="bi bi-heart"></i> <?= te('lk.donate') ?></button>
      </form>
    <?php endif; ?>
  </div>
</div>
