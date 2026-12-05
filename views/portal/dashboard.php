<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3"><div class="wl-stat accent"><span class="wl-tile"><i class="bi bi-wallet2"></i></span><div class="label">Available balance</div><div class="value"><?= e(money($bal['available'])) ?></div><a href="<?= e(url('/portal/payouts')) ?>" class="small">Withdraw <i class="bi bi-arrow-right"></i></a></div></div>
  <div class="col-6 col-lg-3"><div class="wl-stat"><span class="wl-tile"><i class="bi bi-hourglass-split"></i></span><div class="label">Pending payouts</div><div class="value"><?= e(money($bal['pending'])) ?></div><span class="small">reserved while sending</span></div></div>
  <div class="col-6 col-lg-3"><div class="wl-stat"><span class="wl-tile"><i class="bi bi-graph-up-arrow"></i></span><div class="label">Volume · 30 days</div><div class="value"><?= e(money($vol['month'])) ?></div><span class="small">today <?= e(money($vol['today'])) ?></span></div></div>
  <div class="col-6 col-lg-3"><div class="wl-stat"><span class="wl-tile"><i class="bi bi-receipt"></i></span><div class="label">Paid payments</div><div class="value"><?= (int) $stats['paid'] ?></div><span class="small">of <?= (int) $stats['payments'] ?> created</span></div></div>
</div>

<?php if ((int) $stats['payments'] === 0): ?>
<div class="wl-card mb-4">
  <div class="p-4">
    <div class="d-flex gap-3 align-items-start mb-3">
      <span class="wl-tile solid"><i class="bi bi-rocket-takeoff"></i></span>
      <div><h2 class="h5 mb-1">Get started</h2><p class="text-body-secondary small mb-0">Three steps and you're taking crypto.</p></div>
    </div>
    <ol class="wl-checklist mb-3">
      <li><span>Create a payment from the dashboard and share the checkout link.</span></li>
      <li><span>Or grab your API key under <a href="<?= e(url('/portal/developers')) ?>">Developers</a> and integrate with the <a href="<?= e(url('/docs')) ?>">REST API</a>.</span></li>
      <li><span>Set a webhook URL so you're notified the moment a payment is confirmed.</span></li>
    </ol>
    <a href="<?= e(url('/portal/payments/new')) ?>" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Create your first payment</a>
  </div>
</div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="wl-card mb-3">
      <div class="card-header d-flex justify-content-between align-items-center">Volume · last 30 days <span class="small fw-normal text-body-secondary">USD</span></div>
      <div class="p-3"><?php include WL_ROOT . '/views/layout/_chart.php'; ?></div>
    </div>
    <div class="wl-card">
      <div class="card-header d-flex justify-content-between align-items-center">Recent payments <a href="<?= e(url('/portal/payments')) ?>" class="small">View all <i class="bi bi-arrow-right"></i></a></div>
      <?php if (!$recent): ?>
        <div class="wl-empty"><i class="bi bi-receipt"></i>No payments yet. <a href="<?= e(url('/portal/payments/new')) ?>">Create one</a></div>
      <?php else: ?>
      <div class="table-responsive"><table class="table table-sm table-hover mb-0 align-middle">
        <thead><tr><th>Payment</th><th>Amount</th><th>Status</th><th class="text-end">Created</th></tr></thead>
        <tbody>
        <?php foreach ($recent as $r): ?>
          <tr>
            <td><a href="<?= e(url('/portal/payments/' . $r->public_id)) ?>" class="mono"><?= e($r->public_id) ?></a><?= $r->order_id !== '' ? '<div class="small text-body-secondary">' . e($r->order_id) . '</div>' : '' ?></td>
            <td><span class="fw-semibold text-body"><?= e(number_format((float) $r->amount, 2)) ?></span> <?= e($r->currency) ?><?= $r->coin !== '' ? '<div class="small text-body-secondary">' . e($r->coin) . '</div>' : '' ?></td>
            <td><?= status_badge($r->status) ?></td>
            <td class="text-end small text-body-secondary"><?= e(time_ago($r->created_at)) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="wl-card mb-3">
      <div class="card-header">Your fees</div>
      <div class="p-3">
        <div class="wl-metric"><span class="k"><i class="bi bi-percent"></i> Processing fee</span><span class="v"><?= e(rtrim(rtrim(number_format(User::totalFeePercent($user), 3), '0'), '.')) ?>%<?= User::totalFeeFixed($user) > 0 ? ' + $' . number_format(User::totalFeeFixed($user), 2) : '' ?></span></div>
        <div class="wl-metric"><span class="k"><i class="bi bi-send"></i> Payouts</span><span class="v small fw-normal text-body-secondary">shown before you confirm</span></div>
      </div>
    </div>
    <div class="wl-card mb-3">
      <div class="card-header d-flex justify-content-between align-items-center">Recent payouts <a href="<?= e(url('/portal/payouts')) ?>" class="small">All</a></div>
      <ul class="list-group list-group-flush">
        <?php if (!$payouts): ?><li class="list-group-item wl-empty py-4"><i class="bi bi-send"></i>No payouts yet.</li><?php endif; ?>
        <?php foreach ($payouts as $po): ?>
          <li class="list-group-item d-flex justify-content-between align-items-center small">
            <span class="d-flex align-items-center gap-2"><?= coin_icon((string) $po->currency, 'sm') ?><span><strong class="text-body"><?= e(money((float) $po->amount)) ?></strong> <span class="text-body-secondary">→ <?= e($po->currency) ?></span></span></span><?= status_badge($po->status) ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div class="wl-card">
      <div class="p-3 d-flex align-items-center gap-3">
        <span class="wl-tile"><i class="bi bi-code-slash"></i></span>
        <div class="flex-grow-1"><div class="fw-bold text-body">Integrate the API</div><div class="small text-body-secondary">Keys, webhooks and docs</div></div>
        <a href="<?= e(url('/portal/developers')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-right"></i></a>
      </div>
    </div>
  </div>
</div>
