<?php if (!$upstream['ok']): ?><div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> Cannot reach CryptoPayr with the configured API key: <?= e($upstream['error']) ?>. Check <code>CP_API_KEY</code> in config.php.</div><?php endif; ?>
<?php if (!$cronOk): ?><div class="alert alert-warning"><i class="bi bi-clock-history"></i> The cron has not run in the last 15 minutes<?= $cronLast ? ' (last: ' . e(time_ago(gmdate('Y-m-d H:i:s', $cronLast))) . ')' : ' (never)' ?>. Payments still settle via webhook, but expiries, payout confirmations and webhook retries depend on it. <a href="<?= e(url('/admin/settings?tab=cryptopayr')) ?>">Set it up</a>.</div><?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3"><div class="wl-stat accent"><span class="wl-tile"><i class="bi bi-bank"></i></span><div class="label">CryptoPayr balance</div><div class="value"><?= $upAvail !== null ? e(money($upAvail)) : '—' ?></div><span class="small text-body-secondary">pending <?= $upPending !== null ? e(money($upPending)) : '—' ?></span></div></div>
  <div class="col-6 col-xl-3"><div class="wl-stat"><span class="wl-tile"><i class="bi bi-people"></i></span><div class="label">Owed to merchants</div><div class="value"><?= e(money($owed['available'])) ?></div><span class="small text-body-secondary">+ <?= e(money($owed['pending'])) ?> in flight</span></div></div>
  <div class="col-6 col-xl-3"><div class="wl-stat"><span class="wl-tile"><i class="bi bi-safe"></i></span><div class="label">Your float / margin</div><div class="value <?= $float !== null && $float < 0 ? 'text-danger' : 'text-success' ?>"><?= $float !== null ? e(money($float)) : '—' ?></div><span class="small text-body-secondary">upstream balance − merchant balances</span></div></div>
  <div class="col-6 col-xl-3"><div class="wl-stat"><span class="wl-tile"><i class="bi bi-coin"></i></span><div class="label">Fees earned (lifetime)</div><div class="value"><?= e(money($earned['payments'] + $earned['payouts'])) ?></div><span class="small text-body-secondary">payments <?= e(money($earned['payments'])) ?> · payouts <?= e(money($earned['payouts'])) ?></span></div></div>
</div>
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3"><div class="wl-stat"><span class="wl-tile"><i class="bi bi-lightning-charge"></i></span><div class="label">Volume today</div><div class="value"><?= e(money($vol['today'])) ?></div></div></div>
  <div class="col-6 col-xl-3"><div class="wl-stat"><span class="wl-tile"><i class="bi bi-graph-up-arrow"></i></span><div class="label">Volume · 30 days</div><div class="value"><?= e(money($vol['month'])) ?></div><span class="small text-body-secondary">all time <?= e(money($vol['all'])) ?></span></div></div>
  <div class="col-6 col-xl-3"><div class="wl-stat"><span class="wl-tile"><i class="bi bi-shop"></i></span><div class="label">Merchants</div><div class="value"><?= (int) $merchants ?></div><span class="small text-body-secondary">+<?= (int) $newToday ?> today</span></div></div>
  <div class="col-6 col-xl-3"><div class="wl-stat"><span class="wl-tile"><i class="bi bi-send"></i></span><div class="label">Payouts in progress</div><div class="value"><?= (int) $openPayouts ?></div><a href="<?= e(url('/admin/payouts?status=PROCESSING')) ?>" class="small">Review <i class="bi bi-arrow-right"></i></a></div></div>
</div>

<div class="row g-3">
  <div class="col-xl-8">
    <div class="wl-card mb-3"><div class="card-header">Volume · last 30 days</div><div class="p-3"><?php include WL_ROOT . '/views/layout/_chart.php'; ?></div></div>
    <div class="wl-card">
      <div class="card-header">Latest payments</div>
      <div class="table-responsive"><table class="table table-sm table-hover mb-0 align-middle">
        <thead><tr><th>Payment</th><th>Merchant</th><th>Amount</th><th>Status</th><th class="text-end">When</th></tr></thead>
        <tbody>
        <?php foreach ($recent as $r): ?>
          <tr>
            <td><a href="<?= e(url('/admin/payments/' . $r->public_id)) ?>" class="mono"><?= e($r->public_id) ?></a></td>
            <td class="small"><a href="<?= e(url('/admin/merchants/' . $r->user_id)) ?>"><?= e($r->business_name ?: $r->merchant_email) ?></a></td>
            <td><?= e(number_format((float) $r->amount, 2) . ' ' . $r->currency) ?></td>
            <td><?= status_badge($r->status) ?></td>
            <td class="text-end small text-body-secondary"><?= e(time_ago($r->created_at)) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$recent): ?><tr><td colspan="5" class="text-center text-body-secondary py-4">No payments yet.</td></tr><?php endif; ?>
        </tbody></table></div>
    </div>
  </div>
  <div class="col-xl-4">
    <div class="wl-card mb-3">
      <div class="card-header">Health</div>
      <ul class="list-group list-group-flush small">
        <li class="list-group-item d-flex justify-content-between align-items-center">CryptoPayr API <span class="wl-badge wl-badge-<?= $upstream['ok'] ? 'success' : 'danger' ?>"><?= $upstream['ok'] ? 'connected' : 'error' ?></span></li>
        <li class="list-group-item d-flex justify-content-between align-items-center">Cron <span class="wl-badge wl-badge-<?= $cronOk ? 'success' : 'danger' ?>"><?= $cronOk ? 'running' : 'stale' ?></span></li>
        <li class="list-group-item d-flex justify-content-between align-items-center">Withdrawal key <span class="wl-badge wl-badge-<?= CryptoPayr::withdrawalKey() !== '' ? 'success' : 'warning' ?>"><?= CryptoPayr::withdrawalKey() !== '' ? 'set' : 'missing' ?></span></li>
        <li class="list-group-item d-flex justify-content-between align-items-center">SMTP <span class="wl-badge wl-badge-<?= setting('smtp_host') !== '' ? 'success' : 'muted' ?>"><?= setting('smtp_host') !== '' ? 'configured' : 'php mail()' ?></span></li>
      </ul>
    </div>
    <div class="wl-card">
      <div class="card-header d-flex justify-content-between">Recent errors <a href="<?= e(url('/admin/logs?level=error')) ?>" class="small fw-normal">all</a></div>
      <ul class="list-group list-group-flush small">
        <?php if (!$errors): ?><li class="list-group-item text-body-secondary">No errors logged.</li><?php endif; ?>
        <?php foreach ($errors as $er): ?><li class="list-group-item"><span class="badge text-bg-danger me-1"><?= e($er->event) ?></span> <?= e(mb_strimwidth((string) $er->message, 0, 120, '…')) ?> <span class="text-body-secondary"><?= e(time_ago($er->created_at)) ?></span></li><?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>
