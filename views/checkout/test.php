<?php
$final = in_array($p->status, ['COMPLETED', 'EXPIRED', 'CANCELLED'], true);
$merchantName = $merchant ? ($merchant->business_name ?: $merchant->name ?: setting('site_title')) : setting('site_title');
?>
<div class="wl-test-ribbon"><i class="bi bi-cone-striped"></i> <?= te('tx.ribbon') ?></div>
<div class="card wl-checkout">
  <div class="card-body">
    <div class="wl-cx-head">
      <div class="min-w-0">
        <div class="wl-cx-to"><?= te('cx.pay_to') ?></div>
        <div class="wl-cx-merchant"><?= e($merchantName) ?></div>
        <?php if ($p->description !== ''): ?><div class="wl-cx-meta"><?= e($p->description) ?></div><?php endif; ?>
        <?php if ($p->order_id !== ''): ?><div class="wl-cx-meta"><?= te('cx.order', ['id' => $p->order_id]) ?></div><?php endif; ?>
      </div>
      <div class="wl-cx-amount"><strong><?= e(number_format((float) $p->amount, 2)) ?></strong><span><?= e($p->currency) ?></span></div>
    </div>
    <div class="wl-cx-sep"></div>

    <?php if ($p->status === 'COMPLETED'): ?>
      <div class="wl-cx-result">
        <div class="wl-check"><i class="bi bi-check-lg"></i></div>
        <h2><?= te('tx.paid') ?></h2>
        <p class="mb-3"><?= te('tx.paid_help') ?></p>
        <?php if ($p->success_url !== ''): ?><a href="<?= e(TestPayment::returnUrl($p, 'completed')) ?>" class="btn btn-primary w-100"><?= te('cx.return_to', ['name' => $merchantName]) ?> <i class="bi bi-arrow-right"></i></a><?php endif; ?>
        <div class="wl-cx-ref"><?= te('cx.reference', ['id' => $p->public_id]) ?></div>
      </div>
    <?php elseif ($final): ?>
      <div class="wl-cx-result">
        <div class="wl-bad"><i class="bi bi-x-lg"></i></div>
        <h2><?= te($p->status === 'EXPIRED' ? 'cx.status_expired' : 'cx.status_cancelled') ?></h2>
        <p><?= te('tx.final_help') ?></p>
      </div>
    <?php else: ?>
      <p class="small text-body-secondary mb-3"><?= te('tx.intro') ?></p>
      <form method="post" action="<?= e(url('/checkout/' . $p->public_id . '/simulate')) ?>" class="d-grid gap-2">
        <?= csrf_field() ?>
        <button name="outcome" value="paid" class="btn btn-primary btn-lg"><i class="bi bi-check2-circle"></i> <?= te('tx.sim_paid') ?></button>
        <button name="outcome" value="expired" class="btn btn-outline-secondary"><i class="bi bi-hourglass-bottom"></i> <?= te('tx.sim_expired') ?></button>
        <button name="outcome" value="cancelled" class="btn btn-link"><?= te('tx.sim_cancelled') ?></button>
      </form>
    <?php endif; ?>
  </div>
</div>
