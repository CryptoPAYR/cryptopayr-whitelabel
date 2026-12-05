<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <ul class="nav nav-pills small">
    <?php foreach (['' => 'All', 'draft' => 'Drafts', 'open' => 'Open', 'paid' => 'Paid', 'partial' => 'Part-paid', 'void' => 'Void'] as $k => $lb): ?>
      <li class="nav-item"><a class="nav-link<?= $status === $k ? ' active' : '' ?>" href="?status=<?= e($k) ?>"><?= e($lb) ?></a></li>
    <?php endforeach; ?>
  </ul>
  <a href="<?= e(url('/portal/invoices/new')) ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> New invoice</a>
</div>
<div class="wl-card">
  <?php if (!$rows): ?>
    <div class="wl-empty"><i class="bi bi-file-earmark-text"></i>No invoices here yet.</div>
  <?php else: ?>
  <div class="table-responsive"><table class="table align-middle">
    <thead><tr><th>Number</th><th>Customer</th><th>Total</th><th>Due</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $inv): ?>
      <tr>
        <td><a class="mono" href="<?= e(url('/portal/invoices/' . $inv->public_id)) ?>"><?= e($inv->number) ?></a><?= $inv->subscription_id ? ' <i class="bi bi-arrow-repeat text-body-secondary" title="From a subscription"></i>' : '' ?></td>
        <td><?= e($inv->customer_name ?: $inv->customer_email ?: '—') ?></td>
        <td><?= e(number_format((float) $inv->total, 2) . ' ' . $inv->currency) ?></td>
        <td><?= e($inv->due_date ?: '—') ?></td>
        <td><?= invoice_badge($inv->status) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="p-2"><?= View::pagerHtml($pg) ?></div>
  <?php endif; ?>
</div>
