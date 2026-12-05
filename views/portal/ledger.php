<div class="d-flex justify-content-between align-items-center mb-3">
  <div class="small text-body-secondary">Available <strong class="text-body"><?= e(money($bal['available'])) ?></strong> · Pending <strong class="text-body"><?= e(money($bal['pending'])) ?></strong> · Lifetime credited <strong class="text-body"><?= e(money($bal['lifetime'])) ?></strong></div>
  <a href="?export=csv" class="btn btn-sm btn-outline-secondary"><i class="bi bi-download"></i> CSV</a>
</div>
<div class="wl-card">
  <div class="table-responsive"><table class="table table-sm mb-0 align-middle">
    <thead><tr><th>Date</th><th>Type</th><th>Note</th><th class="text-end">Amount</th><th class="text-end">Balance</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="5" class="text-center text-body-secondary py-4">No movements yet.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r): $a = (float) $r->amount; ?>
      <tr>
        <td class="small text-body-secondary"><?= e(fmt_dt($r->created_at)) ?></td>
        <td><span class="badge text-bg-light border"><?= e($r->type) ?></span></td>
        <td class="small"><?= e($r->note) ?></td>
        <td class="text-end <?= $a > 0 ? 'text-success' : ($a < 0 ? 'text-danger' : 'text-body-secondary') ?>"><?= $a > 0 ? '+' : '' ?><?= e(number_format($a, 2)) ?></td>
        <td class="text-end"><?= e(number_format((float) $r->balance_after, 2)) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <div class="p-2 d-flex justify-content-end"><?= View::pagerHtml($pg) ?></div>
</div>
