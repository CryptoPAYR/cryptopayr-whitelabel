<?php
$nets = [];
foreach ($coins as $c) $nets[$c['ticker']] = array_values($c['networks']);
$selCoin = (string) ($old['currency'] ?? ($coins[0]['ticker'] ?? 'BTC'));
?>
<div class="row g-3">
  <div class="col-lg-5">
    <div class="wl-card">
      <div class="card-header">Withdraw</div>
      <div class="p-3">
        <div class="d-flex justify-content-between small mb-3"><span class="text-body-secondary">Available</span><strong><?= e(money($bal['available'])) ?></strong></div>
        <?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
        <?php if (!$coins): ?><div class="alert alert-warning">Payouts are temporarily unavailable.</div><?php else: ?>
        <form method="post" id="payout-form" data-estimate="<?= e(url('/portal/payouts/estimate')) ?>" data-networks='<?= e(json_encode($nets)) ?>'>
          <?= csrf_field() ?>
          <div class="mb-2"><label class="form-label">Amount (USD)</label>
            <div class="input-group"><span class="input-group-text">$</span><input type="number" step="0.01" min="<?= e((string) $min) ?>" name="amount" class="form-control" required value="<?= e($old['amount'] ?? '') ?>"><button class="btn btn-outline-secondary" type="button" data-max="<?= e(number_format($bal['available'], 2, '.', '')) ?>">Max</button></div>
            <div class="form-text">Minimum $<?= e(number_format($min, 2)) ?></div>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-6"><label class="form-label">Receive as</label><select name="currency" class="form-select"><?php foreach ($coins as $c): ?><option value="<?= e($c['ticker']) ?>" <?= $selCoin === $c['ticker'] ? 'selected' : '' ?>><?= e($c['ticker']) ?> · <?= e($c['name']) ?></option><?php endforeach; ?></select></div>
            <div class="col-6"><label class="form-label">Network</label><select name="network" class="form-select"><?php foreach ($nets[$selCoin] ?? [] as $n): ?><option value="<?= e($n['network']) ?>" <?= ($old['network'] ?? '') === $n['network'] ? 'selected' : '' ?>><?= e($n['label'] ?? $n['network']) ?></option><?php endforeach; ?></select></div>
          </div>
          <?php $unavail = Payout::unavailableCoins(); if ($unavail): ?><div class="form-text mb-2">Payouts in <?= e(implode(', ', $unavail)) ?> aren’t available right now — every other coin you accept can be withdrawn.</div><?php endif; ?>
          <div class="mb-2"><label class="form-label">Destination address</label><input name="address" class="form-control mono" required minlength="10" maxlength="190" value="<?= e($old['address'] ?? '') ?>" autocomplete="off" spellcheck="false"></div>
          <div class="small mb-3" id="payout-preview"></div>
          <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="confirm" value="1" id="confirm" required><label class="form-check-label small" for="confirm">I have checked the address and network. Crypto transfers cannot be reversed.</label></div>
          <button class="btn btn-primary w-100" data-confirm="Send this payout now? This cannot be undone."><i class="bi bi-send"></i> Send payout</button>
        </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="wl-card">
      <div class="card-header">Payout history</div>
      <div class="table-responsive"><table class="table table-sm table-hover mb-0 align-middle">
        <thead><tr><th>Payout</th><th>Amount</th><th>To</th><th>Status</th><th class="text-end">Date</th></tr></thead>
        <tbody>
        <?php if (!$rows): ?><tr><td colspan="5" class="text-center text-body-secondary py-4">No payouts yet.</td></tr><?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td class="mono small"><?= e($r->public_id) ?></td>
            <td><?= e(money((float) $r->amount)) ?><div class="small text-body-secondary">≈ <?= e(money((float) $r->receive_estimate)) ?> net</div></td>
            <td class="small"><?= e($r->currency) ?> · <?= e($r->network) ?><div class="mono text-body-secondary text-truncate" style="max-width:180px" title="<?= e($r->address) ?>"><?= e($r->address) ?></div><?= $r->status === 'REJECTED' && $r->note !== '' ? '<div class="text-danger">' . e($r->note) . '</div>' : '' ?></td>
            <td><?= status_badge($r->status) ?></td>
            <td class="text-end small text-body-secondary"><?= e(fmt_dt($r->created_at)) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody></table></div>
      <div class="p-2 d-flex justify-content-end"><?= View::pagerHtml($pg) ?></div>
    </div>
  </div>
</div>
