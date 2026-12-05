<div class="alert alert-light border small">
  <strong>Your CryptoPayr webhook URL:</strong> <code><?= e($url) ?></code><br>
  Every payment we create carries this URL, so no dashboard configuration is needed on CryptoPayr's side. If you prefer, also set it as the account default under CryptoPayr → Developers.
</div>
<div class="row g-3">
  <div class="col-xl-6">
    <div class="wl-card">
      <div class="card-header">Inbound (from CryptoPayr)</div>
      <div class="table-responsive"><table class="table table-sm mb-0 small align-middle">
        <thead><tr><th>When</th><th>Upstream tid</th><th>Status</th><th>Signature</th><th>Outcome</th></tr></thead>
        <tbody>
        <?php foreach ($inbound as $w): ?>
          <tr><td class="text-body-secondary text-nowrap"><?= e(fmt_dt($w->created_at)) ?></td><td class="mono"><?= e(mb_strimwidth($w->upstream_tid, 0, 14, '…')) ?></td><td><?= e($w->status) ?></td><td><span class="badge text-bg-<?= (int) $w->sig_valid ? 'success' : 'danger' ?>"><?= (int) $w->sig_valid ? 'valid' : 'invalid' ?></span></td><td><?= e($w->outcome) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$inbound): ?><tr><td colspan="5" class="text-center text-body-secondary py-4">None received yet.</td></tr><?php endif; ?>
        </tbody></table></div>
      <div class="p-2 d-flex justify-content-end"><?= View::pagerHtml($pg) ?></div>
    </div>
  </div>
  <div class="col-xl-6">
    <div class="wl-card">
      <div class="card-header">Outbound (to merchants)</div>
      <div class="table-responsive"><table class="table table-sm mb-0 small align-middle">
        <thead><tr><th>When</th><th>Merchant</th><th>Event</th><th>Result</th><th>Attempts</th></tr></thead>
        <tbody>
        <?php foreach ($outbound as $w): ?>
          <tr><td class="text-body-secondary text-nowrap"><?= e(fmt_dt($w->created_at)) ?></td><td><a href="<?= e(url('/admin/merchants/' . $w->user_id)) ?>"><?= e($w->email) ?></a></td><td class="mono"><?= e($w->event) ?></td><td><span class="badge text-bg-<?= $w->delivered_at ? 'success' : ((int) $w->attempts >= WebhookOut::MAX_ATTEMPTS ? 'danger' : 'warning') ?>"><?= $w->delivered_at ? 'delivered' : 'HTTP ' . (int) $w->last_status ?></span></td><td><?= (int) $w->attempts ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$outbound): ?><tr><td colspan="5" class="text-center text-body-secondary py-4">None sent yet.</td></tr><?php endif; ?>
        </tbody></table></div>
    </div>
  </div>
</div>
