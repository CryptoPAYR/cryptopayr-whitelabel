<div class="row g-3">
  <div class="col-lg-6">
    <div class="wl-card mb-3">
      <div class="card-header">API key</div>
      <div class="p-3">
        <p class="small text-body-secondary">Authenticate every API call with <code>Authorization: Bearer &lt;key&gt;</code>. The same key signs the webhooks we send you.</p>
        <div class="input-group mb-2"><input class="form-control wl-key" readonly value="<?= e($user->api_key) ?>" id="apikey"><button class="btn btn-outline-secondary" data-copy="#apikey" type="button"><i class="bi bi-clipboard"></i></button></div>
        <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="rotate_api"><button class="btn btn-sm btn-outline-danger" data-confirm="Rotate the API key? Your current integration will stop working until you update it.">Rotate key</button></form>
        <a href="<?= e(url('/docs')) ?>" class="btn btn-sm btn-outline-primary">Read the docs</a>
      </div>
    </div>
    <div class="wl-card mb-3">
      <div class="card-header">Withdrawal key</div>
      <div class="p-3">
        <p class="small text-body-secondary">A separate key for <code>POST /api/v1/payout/create</code>. Keep it off any server that doesn't need to move money. Shown once when generated.</p>
        <?php if ($newWk): ?>
          <div class="alert alert-success"><div class="small">Copy it now — it will not be shown again.</div><div class="input-group mt-2"><input class="form-control wl-key" readonly value="<?= e($newWk) ?>" id="wk"><button class="btn btn-outline-secondary" data-copy="#wk" type="button"><i class="bi bi-clipboard"></i></button></div></div>
        <?php elseif ($user->withdrawal_key): ?>
          <div class="wl-key text-body-secondary mb-2">wl_wk_••••••••••••••••••••••••<?= e(substr($user->withdrawal_key, -6)) ?></div>
        <?php else: ?>
          <div class="text-body-secondary small mb-2">No withdrawal key yet.</div>
        <?php endif; ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="rotate_wk"><button class="btn btn-sm btn-outline-<?= $user->withdrawal_key ? 'danger' : 'primary' ?>" <?= $user->withdrawal_key ? 'data-confirm="Generate a new withdrawal key? The old one stops working."' : '' ?>><?= $user->withdrawal_key ? 'Regenerate' : 'Generate withdrawal key' ?></button></form>
      </div>
    </div>
  </div>
  <div class="col-lg-6">
    <?php if (feature('test_mode')): ?>
    <div class="wl-card mb-3">
      <div class="card-header d-flex justify-content-between align-items-center">Test mode <span class="wl-badge wl-badge-warning">no real money</span></div>
      <div class="p-3">
        <p class="small text-body-secondary">Use this key instead of your live key while you build. Test payments get a checkout where you pick the outcome, and fire the same webhooks as live — with <code>"test": true</code> and signed with <strong>this</strong> key. Works for <code>payment/create</code>, <code>lookup</code>, <code>cancel</code>, <code>payments</code> and <code>payment/test-complete</code>.</p>
        <div class="input-group mb-2"><input class="form-control wl-key" readonly value="<?= e($testKey) ?>" id="testkey"><button class="btn btn-outline-secondary" data-copy="#testkey" type="button"><i class="bi bi-clipboard"></i></button></div>
        <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="rotate_test"><button class="btn btn-sm btn-outline-secondary" data-confirm="Rotate the test key?">Rotate test key</button></form>
        <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="test_payment"><button class="btn btn-sm btn-outline-primary"><i class="bi bi-plus-lg"></i> Create a $10 test payment</button></form>
        <?php if ($tests): ?>
          <div class="table-responsive mt-3"><table class="table table-sm align-middle">
            <thead><tr><th>Test payment</th><th>Amount</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($tests as $tp): ?>
              <tr>
                <td><a class="mono" href="<?= e(url('/checkout/' . $tp->public_id)) ?>" target="_blank" rel="noopener"><?= e($tp->public_id) ?></a></td>
                <td><?= e(number_format((float) $tp->amount, 2) . ' ' . $tp->currency) ?></td>
                <td><?= status_badge($tp->status) ?></td>
                <td class="text-end">
                  <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="test_complete"><input type="hidden" name="id" value="<?= e($tp->public_id) ?>"><select name="status" class="form-select form-select-sm d-inline-block w-auto" data-autosubmit aria-label="Set status"><option value="">Set status…</option><?php foreach (TestPayment::STATUSES as $st): ?><option><?= e($st) ?></option><?php endforeach; ?></select></form>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
    <div class="wl-card mb-3">
      <div class="card-header">Default URLs</div>
      <div class="p-3">
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="action" value="urls">
          <div class="mb-2"><label class="form-label">Webhook URL</label><input name="webhook_url" class="form-control" placeholder="https://yourshop.com/webhooks/crypto" value="<?= e($user->webhook_url) ?>"><div class="form-text">We POST a signed JSON event here when a payment completes and when a payout settles.</div></div>
          <div class="mb-2"><label class="form-label">Success URL</label><input name="success_url" class="form-control" placeholder="https://yourshop.com/thank-you" value="<?= e($user->success_url) ?>"></div>
          <div class="mb-3"><label class="form-label">Cancel URL</label><input name="cancel_url" class="form-control" placeholder="https://yourshop.com/cart" value="<?= e($user->cancel_url) ?>"></div>
          <button class="btn btn-primary btn-sm">Save</button>
        </form>
      </div>
    </div>
    <div class="wl-card">
      <div class="card-header">Recent webhook deliveries</div>
      <ul class="list-group list-group-flush small">
        <?php if (!$hooks): ?><li class="list-group-item text-body-secondary">No deliveries yet.</li><?php endif; ?>
        <?php foreach ($hooks as $h): ?>
          <li class="list-group-item d-flex justify-content-between align-items-center">
            <span><span class="mono"><?= e($h->event) ?></span> <span class="text-body-secondary"><?= e(time_ago($h->created_at)) ?></span></span>
            <span class="badge text-bg-<?= $h->delivered_at ? 'success' : ((int) $h->attempts >= WebhookOut::MAX_ATTEMPTS ? 'danger' : 'warning') ?>"><?= $h->delivered_at ? 'delivered' : 'HTTP ' . (int) $h->last_status ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>
