<?php $url = Invoice::url($inv); ?>
<div class="row g-3">
  <div class="col-xl-8">
    <div class="wl-card">
      <div class="card-header d-flex justify-content-between align-items-center"><span class="mono"><?= e($inv->number) ?></span> <?= invoice_badge($inv->status) ?></div>
      <div class="p-3">
        <div class="row small mb-3">
          <div class="col-6"><div class="text-body-secondary">Billed to</div><div class="text-body"><?= e($inv->customer_name ?: '—') ?></div><div class="text-body-secondary"><?= e($inv->customer_email) ?></div></div>
          <div class="col-6 text-end"><div class="text-body-secondary">Due</div><div class="text-body"><?= e($inv->due_date ?: '—') ?></div></div>
        </div>
        <div class="table-responsive"><table class="table table-sm">
          <thead><tr><th>Item</th><th class="text-end">Qty</th><th class="text-end">Price</th><th class="text-end">Amount</th></tr></thead>
          <tbody><?php foreach ($items as $it): ?><tr><td><?= e($it->description) ?></td><td class="text-end"><?= e(rtrim(rtrim($it->quantity, '0'), '.')) ?></td><td class="text-end"><?= e(number_format((float) $it->unit_price, 2)) ?></td><td class="text-end"><?= e(number_format((float) $it->amount, 2)) ?></td></tr><?php endforeach; ?></tbody>
          <tfoot><tr><th colspan="3" class="text-end">Total</th><th class="text-end"><?= e(number_format((float) $inv->total, 2) . ' ' . $inv->currency) ?></th></tr></tfoot>
        </table></div>
        <?php if ($inv->notes !== ''): ?><p class="small text-body-secondary mb-0" style="white-space:pre-line"><?= e($inv->notes) ?></p><?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-xl-4">
    <div class="wl-card mb-3">
      <div class="card-header">Share</div>
      <div class="p-3">
        <?php if ($inv->status === 'draft'): ?>
          <p class="small text-body-secondary">Drafts are private. Send it to finalise — the customer gets an email with a link to pay.</p>
          <div class="d-grid gap-2">
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="send"><button class="btn btn-primary w-100"><i class="bi bi-send"></i> <?= $inv->customer_email !== '' ? 'Send to ' . e($inv->customer_email) : 'Finalise' ?></button></form>
            <a class="btn btn-outline-secondary" href="?edit=1"><i class="bi bi-pencil"></i> Edit</a>
          </div>
        <?php else: ?>
          <div class="input-group input-group-sm mb-2"><input class="form-control mono" readonly value="<?= e($url) ?>" id="invurl"><button class="btn btn-outline-secondary" type="button" data-copy="#invurl"><i class="bi bi-clipboard"></i></button><a class="btn btn-outline-secondary" href="<?= e($url) ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i></a></div>
          <?php if ($inv->status === 'open'): ?>
            <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="send"><button class="btn btn-sm btn-outline-primary" <?= $inv->customer_email === '' ? 'disabled' : '' ?>><i class="bi bi-envelope"></i> Email again</button></form>
          <?php endif; ?>
          <?php if ($inv->sent_at): ?><div class="small text-body-secondary mt-2">Sent <?= e(fmt_dt($inv->sent_at)) ?></div><?php endif; ?>
          <?php if ($inv->paid_at): ?><div class="small text-body-secondary"><?= $inv->status === 'partial' ? 'Part-paid' : 'Paid' ?> <?= e(fmt_dt($inv->paid_at)) ?></div><?php endif; ?>
          <?php if ($inv->status === 'partial'): ?><div class="alert alert-warning small mt-2 mb-0">Paid short: received <?= e(number_format(Invoice::amountPaid($inv), 2) . ' ' . $inv->currency) ?> of <?= e(number_format((float) $inv->total, 2) . ' ' . $inv->currency) ?>. You were credited what arrived. Collect the rest from the customer separately.</div><?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
    <?php if ($payment): ?>
    <div class="wl-card mb-3">
      <div class="card-header">Payment</div>
      <div class="p-3 small d-flex justify-content-between align-items-center"><a class="mono" href="<?= e(url('/portal/payments/' . $payment->public_id)) ?>"><?= e($payment->public_id) ?></a><?= status_badge($payment->status) ?></div>
    </div>
    <?php endif; ?>
    <?php if (!Invoice::settled($inv) && $inv->status !== 'void'): ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="void"><button class="btn btn-sm btn-outline-danger" data-confirm="Void this invoice? The customer can no longer pay it.">Void invoice</button></form>
    <?php endif; ?>
  </div>
</div>
