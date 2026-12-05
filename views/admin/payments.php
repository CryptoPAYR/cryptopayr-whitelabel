<form class="d-flex flex-wrap gap-2 mb-3" method="get">
  <input type="search" name="q" class="form-control form-control-sm w-auto" placeholder="Payment id, order, email, upstream tid" value="<?= e($f['q']) ?>">
  <select name="status" class="form-select form-select-sm w-auto" data-autosubmit><option value="">All statuses</option><?php foreach (['COMPLETED', 'PENDING', 'CREATED', 'EXPIRED', 'CANCELLED'] as $s): ?><option <?= $f['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
  <?php if ($f['merchant']): ?><input type="hidden" name="merchant" value="<?= (int) $f['merchant'] ?>"><span class="badge text-bg-secondary align-self-center">merchant #<?= (int) $f['merchant'] ?> <a href="<?= e(url('/admin/payments')) ?>" class="text-white">×</a></span><?php endif; ?>
  <button class="btn btn-sm btn-outline-secondary">Filter</button>
</form>
<div class="wl-card">
  <div class="table-responsive"><table class="table table-sm table-hover mb-0 align-middle">
    <thead><tr><th>Payment</th><th>Merchant</th><th>Amount</th><th>Paid in</th><th>Our fee</th><th>Status</th><th class="text-end">Created</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a href="<?= e(url('/admin/payments/' . $r->public_id)) ?>" class="mono"><?= e($r->public_id) ?></a><?= $r->order_id !== '' ? '<div class="small text-body-secondary">' . e($r->order_id) . '</div>' : '' ?></td>
        <td class="small"><a href="<?= e(url('/admin/merchants/' . $r->user_id)) ?>"><?= e($r->business_name ?: $r->merchant_email) ?></a></td>
        <td><?= e(number_format((float) $r->amount, 2) . ' ' . $r->currency) ?></td>
        <td class="small"><?= $r->coin !== '' ? e(crypto_fmt($r->received_crypto ?: $r->crypto_amount) . ' ' . $r->coin) : '—' ?></td>
        <td class="small"><?= $r->status === 'COMPLETED' ? e(money((float) $r->fee_platform)) : '—' ?></td>
        <td><?= status_badge($r->status) ?></td>
        <td class="text-end small text-body-secondary"><?= e(fmt_dt($r->created_at)) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-body-secondary py-4">No payments.</td></tr><?php endif; ?>
    </tbody></table></div>
  <div class="p-2 d-flex justify-content-between align-items-center small text-body-secondary"><span><?= (int) $pg['total'] ?> payments</span><?= View::pagerHtml($pg) ?></div>
</div>
