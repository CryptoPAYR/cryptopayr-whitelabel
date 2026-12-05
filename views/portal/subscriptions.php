<?php $active = array_values(array_filter($plans, fn($p) => (int) $p->active === 1)); $cur = setting('default_currency', 'USD'); ?>
<div class="alert alert-light border small"><i class="bi bi-info-circle"></i> Crypto can't be charged automatically, so each billing period we email your subscriber an invoice they pay in one click. Paid invoices show up under <a href="<?= e(url('/portal/invoices')) ?>">Invoices</a>.</div>
<div class="row g-3">
  <div class="col-xl-7">
    <div class="wl-card mb-3">
      <div class="card-header">Subscribers</div>
      <?php if (!$subs): ?>
        <div class="wl-empty"><i class="bi bi-arrow-repeat"></i>No subscribers yet.</div>
      <?php else: ?>
      <div class="table-responsive"><table class="table align-middle">
        <thead><tr><th>Customer</th><th>Plan</th><th>Next invoice</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($subs as $s): ?>
          <tr>
            <td><?= e($s->customer_name ?: $s->customer_email) ?><?php if ($s->customer_name !== ''): ?><div class="small text-body-secondary"><?= e($s->customer_email) ?></div><?php endif; ?></td>
            <td><?= e($s->plan_name) ?><div class="small text-body-secondary"><?= e(Subscription::describe($s)) ?></div></td>
            <td><?= $s->status === 'active' ? e(substr($s->next_billing_at, 0, 10)) : '—' ?></td>
            <td><?= $s->status === 'active' ? '<span class="wl-badge wl-badge-success">Active</span>' : '<span class="wl-badge wl-badge-muted">Cancelled</span>' ?></td>
            <td class="text-end"><?php if ($s->status === 'active'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= e($s->public_id) ?>"><button class="btn btn-sm btn-outline-danger" data-confirm="Cancel this subscription? No more invoices will be sent.">Cancel</button></form><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </div>
    <div class="wl-card">
      <div class="card-header">Plans</div>
      <?php if (!$plans): ?>
        <div class="wl-empty"><i class="bi bi-collection"></i>Create a plan on the right first.</div>
      <?php else: ?>
      <ul class="list-group list-group-flush">
        <?php foreach ($plans as $pl): ?>
          <li class="list-group-item d-flex justify-content-between align-items-center">
            <span><strong class="text-body"><?= e($pl->name) ?></strong> <span class="small text-body-secondary"><?= e(Subscription::describe($pl)) ?></span> <?= $pl->active ? '' : '<span class="wl-badge wl-badge-muted">Archived</span>' ?></span>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="plan_toggle"><input type="hidden" name="id" value="<?= e($pl->public_id) ?>"><button class="btn btn-sm btn-ghost"><?= $pl->active ? 'Archive' : 'Restore' ?></button></form>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-xl-5">
    <div class="wl-card mb-3">
      <div class="card-header">Add a subscriber</div>
      <div class="p-3">
        <?php if (!$active): ?><p class="small text-body-secondary mb-0">Create a plan first.</p><?php else: ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="subscribe">
          <div class="mb-2"><label class="form-label">Plan</label><select name="plan" class="form-select"><?php foreach ($active as $pl): ?><option value="<?= e($pl->public_id) ?>"><?= e($pl->name . ' — ' . Subscription::describe($pl)) ?></option><?php endforeach; ?></select></div>
          <div class="row g-2 mb-2">
            <div class="col-6"><label class="form-label">Name</label><input name="customer_name" class="form-control" maxlength="120"></div>
            <div class="col-6"><label class="form-label">Email</label><input type="email" name="customer_email" class="form-control" required></div>
          </div>
          <div class="mb-3"><label class="form-label">First invoice on</label><input type="date" name="start_date" class="form-control" value="<?= e(gmdate('Y-m-d')) ?>" min="<?= e(gmdate('Y-m-d')) ?>"></div>
          <button class="btn btn-primary w-100">Add subscriber</button>
        </form>
        <?php endif; ?>
      </div>
    </div>
    <div class="wl-card">
      <div class="card-header">New plan</div>
      <div class="p-3">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="plan">
          <div class="mb-2"><label class="form-label">Name</label><input name="name" class="form-control" maxlength="120" required placeholder="Pro membership"></div>
          <div class="row g-2 mb-2">
            <div class="col-7"><label class="form-label">Price</label><input name="amount" class="form-control" inputmode="decimal" required placeholder="29.00"></div>
            <div class="col-5"><label class="form-label">Currency</label><select name="currency" class="form-select"><?php foreach (array_unique([$cur, 'USD', 'EUR', 'GBP', 'CAD', 'AUD']) as $c): ?><option><?= e($c) ?></option><?php endforeach; ?></select></div>
          </div>
          <div class="row g-2 mb-3">
            <div class="col-5"><label class="form-label">Every</label><input type="number" name="interval_count" class="form-control" min="1" max="24" value="1"></div>
            <div class="col-7"><label class="form-label">Period</label><select name="interval_unit" class="form-select"><?php foreach (Subscription::UNITS as $k => $v): ?><option value="<?= e($k) ?>" <?= $k === 'month' ? 'selected' : '' ?>><?= e(ucfirst($v)) ?>(s)</option><?php endforeach; ?></select></div>
          </div>
          <button class="btn btn-outline-primary w-100">Create plan</button>
        </form>
      </div>
    </div>
  </div>
</div>
