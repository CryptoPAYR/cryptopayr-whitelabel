<div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
  <form class="d-flex gap-2" method="get">
    <input type="search" name="q" class="form-control form-control-sm" placeholder="Search id, order, email" value="<?= e($f['q']) ?>">
    <select name="status" class="form-select form-select-sm w-auto" data-autosubmit>
      <option value="">All statuses</option>
      <?php foreach (['COMPLETED', 'PENDING', 'CREATED', 'EXPIRED', 'CANCELLED'] as $s): ?><option <?= $f['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-sm btn-outline-secondary">Filter</button>
  </form>
</div>
<div class="wl-card">
  <div class="table-responsive"><table class="table table-sm table-hover mb-0 align-middle">
    <thead><tr><th>Payment</th><th>Order</th><th>Amount</th><th>Paid in</th><th>Net</th><th>Status</th><th class="text-end">Created</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-body-secondary py-4">Nothing here.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a href="<?= e(url('/portal/payments/' . $r->public_id)) ?>" class="mono"><?= e($r->public_id) ?></a></td>
        <td class="small"><?= e($r->order_id) ?><?= $r->customer_email !== '' ? '<div class="text-body-secondary">' . e($r->customer_email) . '</div>' : '' ?></td>
        <td><?= e(number_format((float) $r->amount, 2)) ?> <?= e($r->currency) ?></td>
        <td class="small"><?= $r->coin !== '' ? e(crypto_fmt($r->received_crypto ?: $r->crypto_amount) . ' ' . $r->coin) : '<span class="text-body-secondary">—</span>' ?></td>
        <td><?= $r->status === 'COMPLETED' ? e(money((float) $r->net_amount)) : '<span class="text-body-secondary">—</span>' ?></td>
        <td><?= status_badge($r->status) ?></td>
        <td class="text-end small text-body-secondary"><?= e(fmt_dt($r->created_at)) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <div class="p-2 d-flex justify-content-between align-items-center small text-body-secondary"><span><?= (int) $pg['total'] ?> payments</span><?= View::pagerHtml($pg) ?></div>
</div>
