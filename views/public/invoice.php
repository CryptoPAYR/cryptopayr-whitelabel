<?php
$merchantName = $merchant ? ($merchant->business_name ?: $merchant->name ?: setting('site_title')) : setting('site_title');
$money = fn($v) => number_format((float) $v, 2);
$badge = ['open' => 'warning', 'paid' => 'success', 'partial' => 'warning', 'void' => 'muted'][$inv->status] ?? 'muted';
?>
<div class="card wl-checkout wl-invoice">
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
      <div>
        <div class="wl-cx-to"><?= te('inv.invoice') ?></div>
        <div class="wl-cx-merchant mono"><?= e($inv->number) ?></div>
        <div class="wl-cx-meta"><?= te('inv.from', ['name' => $merchantName]) ?></div>
      </div>
      <span class="wl-badge wl-badge-<?= $badge ?>"><?= te('inv.status_' . $inv->status) ?></span>
    </div>
    <div class="row g-2 small mt-3">
      <?php if ($inv->customer_name !== '' || $inv->customer_email !== ''): ?><div class="col-6"><div class="text-body-secondary"><?= te('inv.billed_to') ?></div><div class="text-body"><?= e($inv->customer_name ?: $inv->customer_email) ?></div><?php if ($inv->customer_name !== '' && $inv->customer_email !== ''): ?><div class="text-body-secondary"><?= e($inv->customer_email) ?></div><?php endif; ?></div><?php endif; ?>
      <div class="col-6 text-end"><div class="text-body-secondary"><?= te('inv.issued') ?></div><div class="text-body"><?= e(substr((string) ($inv->sent_at ?: $inv->created_at), 0, 10)) ?></div>
        <?php if ($inv->due_date): ?><div class="text-body-secondary mt-1"><?= te('inv.due', ['date' => $inv->due_date]) ?></div><?php endif; ?></div>
    </div>
    <div class="table-responsive mt-3"><table class="table table-sm">
      <thead><tr><th><?= te('inv.item') ?></th><th class="text-end"><?= te('inv.qty') ?></th><th class="text-end"><?= te('inv.price') ?></th><th class="text-end"><?= te('inv.amount') ?></th></tr></thead>
      <tbody>
        <?php foreach ($items as $it): ?>
          <tr><td><?= e($it->description) ?></td><td class="text-end"><?= e(rtrim(rtrim($it->quantity, '0'), '.')) ?></td><td class="text-end"><?= e($money($it->unit_price)) ?></td><td class="text-end"><?= e($money($it->amount)) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot><tr><th colspan="3" class="text-end"><?= te('inv.total') ?></th><th class="text-end"><?= e($money($inv->total) . ' ' . $inv->currency) ?></th></tr></tfoot>
    </table></div>
    <?php if ($inv->notes !== ''): ?><p class="small text-body-secondary" style="white-space:pre-line"><?= e($inv->notes) ?></p><?php endif; ?>
    <?php if ($inv->status === 'open'): ?>
      <form method="post" action="<?= e(url('/i/' . $inv->token . '/pay')) ?>" class="wl-noprint"><?= csrf_field() ?>
        <button class="btn btn-primary btn-lg w-100"><?= te('inv.pay', ['amount' => $money($inv->total) . ' ' . $inv->currency]) ?> <i class="bi bi-arrow-right"></i></button>
      </form>
    <?php elseif ($inv->status === 'paid'): ?>
      <div class="alert alert-success mb-0 d-flex gap-2 align-items-center"><i class="bi bi-check-circle-fill"></i> <?= te('inv.paid_on', ['date' => substr((string) $inv->paid_at, 0, 10)]) ?></div>
    <?php elseif ($inv->status === 'partial'): ?>
      <div class="alert alert-warning mb-0"><?= te('inv.partial_note', ['paid' => $money(Invoice::amountPaid($inv)) . ' ' . $inv->currency, 'total' => $money($inv->total) . ' ' . $inv->currency, 'name' => $merchantName]) ?></div>
    <?php else: ?>
      <div class="alert alert-secondary mb-0"><?= te('inv.void_help') ?></div>
    <?php endif; ?>
    <div class="text-center mt-3 wl-noprint"><button type="button" class="btn btn-link btn-sm" onclick="window.print()"><i class="bi bi-printer"></i> <?= te('inv.print') ?></button></div>
  </div>
</div>
