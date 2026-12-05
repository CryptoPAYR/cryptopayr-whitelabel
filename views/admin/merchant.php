<div class="row g-3">
  <div class="col-lg-4">
    <div class="wl-card mb-3">
      <div class="card-header d-flex justify-content-between align-items-center"><?= e($m->business_name ?: $m->name ?: 'Merchant') ?> <?= status_badge($m->status) ?></div>
      <div class="p-3 small">
        <dl class="row mb-0">
          <dt class="col-5">Email</dt><dd class="col-7"><?= e($m->email) ?> <?= (int) $m->email_verified ? '<i class="bi bi-patch-check-fill text-success"></i>' : '<span class="badge text-bg-warning">unverified</span>' ?></dd>
          <dt class="col-5">Name</dt><dd class="col-7"><?= e($m->name ?: '—') ?></dd>
          <dt class="col-5">Website</dt><dd class="col-7"><?= $m->website !== '' && http_url((string) $m->website) ? '<a href="' . e($m->website) . '" target="_blank" rel="noopener">' . e($m->website) . '</a>' : ($m->website !== '' ? e($m->website) : '—') ?></dd>
          <dt class="col-5">Account id</dt><dd class="col-7 mono"><?= e($m->public_id) ?></dd>
          <dt class="col-5">Role</dt><dd class="col-7"><?= e($m->role) ?></dd>
          <dt class="col-5">Joined</dt><dd class="col-7"><?= e(fmt_dt($m->created_at)) ?></dd>
          <dt class="col-5">Last login</dt><dd class="col-7"><?= e(fmt_dt($m->last_login_at)) ?> <span class="text-body-secondary"><?= e($m->last_ip) ?></span></dd>
          <dt class="col-5">Webhook</dt><dd class="col-7 text-truncate"><?= e($m->webhook_url ?: '—') ?></dd>
        </dl>
        <hr>
        <div class="d-flex justify-content-between"><span>Available</span><strong><?= e(money($bal['available'])) ?></strong></div>
        <div class="d-flex justify-content-between"><span>Pending</span><span><?= e(money($bal['pending'])) ?></span></div>
        <div class="d-flex justify-content-between"><span>Lifetime credited</span><span><?= e(money($bal['lifetime'])) ?></span></div>
        <div class="d-flex justify-content-between"><span>Volume</span><span><?= e(money($stats['volume'])) ?> · <?= (int) $stats['paid'] ?> paid</span></div>
      </div>
    </div>
    <div class="wl-card mb-3">
      <div class="card-header">Actions</div>
      <div class="p-3 d-grid gap-2">
        <form method="post" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="status" value="<?= $m->status === 'active' ? 'banned' : 'active' ?>"><button class="btn btn-sm btn-outline-<?= $m->status === 'active' ? 'danger' : 'success' ?> flex-grow-1" data-confirm="Change account status?"><?= $m->status === 'active' ? 'Ban account' : 'Reactivate account' ?></button></form>
        <form method="post" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="role" value="<?= $m->role === 'admin' ? 'merchant' : 'admin' ?>"><button class="btn btn-sm btn-outline-dark flex-grow-1" data-confirm="Change role?"><?= $m->role === 'admin' ? 'Remove admin rights' : 'Make admin' ?></button></form>
        <?php if (!(int) $m->email_verified): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="verify"><button class="btn btn-sm btn-outline-secondary w-100">Mark email verified</button></form><?php endif; ?>
        <?php if (TwoFactor::enabled($m)): ?><form method="post" class="mb-2"><?= csrf_field() ?><input type="hidden" name="action" value="reset_2fa"><button class="btn btn-sm btn-outline-warning w-100" data-confirm="Reset this user's two-factor authentication? Only do this after verifying who they are."><i class="bi bi-shield-x"></i> Reset two-factor</button></form><?php endif; ?>
        <form method="post" class="input-group input-group-sm"><?= csrf_field() ?><input type="hidden" name="action" value="password"><input type="password" name="password" class="form-control" placeholder="Set new password" minlength="8" required><button class="btn btn-outline-secondary" data-confirm="Overwrite this user's password?">Set</button></form>
      </div>
    </div>
  </div>
  <div class="col-lg-8">
    <div class="row g-3">
      <div class="col-md-6">
        <div class="wl-card h-100">
          <div class="card-header">Fees for this merchant</div>
          <div class="p-3">
            <form method="post">
              <?= csrf_field() ?><input type="hidden" name="action" value="fees">
              <p class="small text-body-secondary mb-2">Leave blank to use the site default (<?= e(setting('fee_percent')) ?>% + $<?= e(setting('fee_fixed')) ?> on payments, <?= e(setting('payout_fee_percent')) ?>% on payouts). These are <em>your</em> markups on top of CryptoPayr's <?= e(setting('upstream_fee_percent')) ?>% + $<?= e(setting('upstream_fixed_fee')) ?>.</p>
              <div class="row g-2">
                <div class="col-6"><label class="form-label small">Payment fee %</label><input type="number" step="0.001" min="0" max="50" name="fee_percent" class="form-control form-control-sm" value="<?= e($m->fee_percent ?? '') ?>" placeholder="<?= e(setting('fee_percent')) ?>"></div>
                <div class="col-6"><label class="form-label small">Fixed fee $</label><input type="number" step="0.01" min="0" name="fee_fixed" class="form-control form-control-sm" value="<?= e($m->fee_fixed ?? '') ?>" placeholder="<?= e(setting('fee_fixed')) ?>"></div>
                <div class="col-6"><label class="form-label small">Payout fee %</label><input type="number" step="0.001" min="0" max="50" name="payout_fee_percent" class="form-control form-control-sm" value="<?= e($m->payout_fee_percent ?? '') ?>" placeholder="<?= e(setting('payout_fee_percent')) ?>"></div>
                <div class="col-12"><label class="form-label small">Internal notes</label><textarea name="notes" class="form-control form-control-sm" rows="3"><?= e($m->notes ?? '') ?></textarea></div>
              </div>
              <button class="btn btn-primary btn-sm mt-3">Save</button>
            </form>
          </div>
        </div>
      </div>
      <div class="col-md-6">
        <div class="wl-card h-100">
          <div class="card-header">Balance adjustment</div>
          <div class="p-3">
            <form method="post">
              <?= csrf_field() ?><input type="hidden" name="action" value="adjust">
              <p class="small text-body-secondary mb-2">Credit (positive) or debit (negative) this merchant's available balance. A debit that would go below zero is refused. Every adjustment is written to their ledger with your note.</p>
              <div class="mb-2"><label class="form-label small">Amount (USD)</label><input type="number" step="0.01" name="delta" class="form-control form-control-sm" required placeholder="e.g. 25.00 or -10.00"></div>
              <div class="mb-3"><label class="form-label small">Note (visible to the merchant)</label><input name="note" class="form-control form-control-sm" required maxlength="255"></div>
              <button class="btn btn-outline-primary btn-sm" data-confirm="Apply this balance adjustment?">Apply</button>
            </form>
          </div>
        </div>
      </div>
      <div class="col-12">
        <div class="wl-card">
          <div class="card-header d-flex justify-content-between">Payments <a class="small fw-normal" href="<?= e(url('/admin/payments?merchant=' . $m->id)) ?>">all</a></div>
          <div class="table-responsive"><table class="table table-sm mb-0 align-middle">
            <tbody>
            <?php foreach ($payments as $r): ?><tr><td><a href="<?= e(url('/admin/payments/' . $r->public_id)) ?>" class="mono"><?= e($r->public_id) ?></a></td><td><?= e(number_format((float) $r->amount, 2) . ' ' . $r->currency) ?></td><td><?= status_badge($r->status) ?></td><td class="text-end small text-body-secondary"><?= e(time_ago($r->created_at)) ?></td></tr><?php endforeach; ?>
            <?php if (!$payments): ?><tr><td class="text-center text-body-secondary py-3">No payments.</td></tr><?php endif; ?>
            </tbody></table></div>
        </div>
      </div>
      <div class="col-md-6">
        <div class="wl-card">
          <div class="card-header">Payouts</div>
          <ul class="list-group list-group-flush small">
            <?php foreach ($payouts as $po): ?><li class="list-group-item d-flex justify-content-between"><span><?= e(money((float) $po->amount)) ?> → <?= e($po->currency) ?></span><?= status_badge($po->status) ?></li><?php endforeach; ?>
            <?php if (!$payouts): ?><li class="list-group-item text-body-secondary">No payouts.</li><?php endif; ?>
          </ul>
        </div>
      </div>
      <div class="col-md-6">
        <div class="wl-card">
          <div class="card-header">Ledger</div>
          <ul class="list-group list-group-flush small">
            <?php foreach ($ledger as $l): $a = (float) $l->amount; ?><li class="list-group-item d-flex justify-content-between"><span><span class="badge text-bg-light border"><?= e($l->type) ?></span> <?= e(mb_strimwidth($l->note, 0, 40, '…')) ?></span><span class="<?= $a > 0 ? 'text-success' : ($a < 0 ? 'text-danger' : '') ?>"><?= $a > 0 ? '+' : '' ?><?= e(number_format($a, 2)) ?></span></li><?php endforeach; ?>
            <?php if (!$ledger): ?><li class="list-group-item text-body-secondary">Empty.</li><?php endif; ?>
          </ul>
        </div>
      </div>
    </div>
  </div>
</div>
