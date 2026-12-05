<ul class="nav nav-pills mb-3 small">
  <?php foreach (['' => 'All', 'PROCESSING' => 'Processing', 'COMPLETED' => 'Completed', 'REJECTED' => 'Rejected'] as $k => $l): ?>
    <li class="nav-item"><a class="nav-link<?= $status === $k ? ' active' : '' ?>" href="<?= e(url('/admin/payouts' . ($k !== '' ? '?status=' . $k : ''))) ?>"><?= $l ?></a></li>
  <?php endforeach; ?>
</ul>
<div class="wl-card">
  <div class="table-responsive"><table class="table table-sm table-hover mb-0 align-middle">
    <thead><tr><th>Payout</th><th>Merchant</th><th>Amount</th><th>Sent upstream</th><th>Our fee</th><th>Destination</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="mono small"><?= e($r->public_id) ?><div class="text-body-secondary"><?= e(fmt_dt($r->created_at)) ?></div><?= $r->upstream_poid !== '' ? '<div class="text-body-secondary">CP #' . e($r->upstream_poid) . '</div>' : '' ?></td>
        <td class="small"><a href="<?= e(url('/admin/merchants/' . $r->user_id)) ?>"><?= e($r->business_name ?: $r->merchant_email) ?></a></td>
        <td><?= e(money((float) $r->amount)) ?></td>
        <td class="small"><?= e(money((float) $r->amount_sent)) ?><div class="text-body-secondary">≈ <?= e(money((float) $r->receive_estimate)) ?> net</div></td>
        <td class="small"><?= e(money((float) $r->fee_platform)) ?></td>
        <td class="small"><?= e($r->currency . ' · ' . $r->network) ?><div class="mono text-body-secondary text-truncate" style="max-width:160px" title="<?= e($r->address) ?>"><?= e($r->address) ?></div><?= $r->note !== '' ? '<div class="text-warning-emphasis">' . e(mb_strimwidth($r->note, 0, 80, '…')) . '</div>' : '' ?></td>
        <td><?= status_badge($r->status) ?><?= $r->tx_hash !== '' ? '<div class="small mono text-body-secondary text-truncate" style="max-width:120px">' . e($r->tx_hash) . '</div>' : '' ?></td>
        <td class="text-end">
          <?php if ($r->status === 'PROCESSING'): ?>
          <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r->id ?>"><input type="hidden" name="status" value="<?= e($status) ?>"><input type="hidden" name="action" value="sync"><button class="btn btn-sm btn-outline-primary" title="Sync"><i class="bi bi-arrow-repeat"></i></button></form>
          <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#res<?= (int) $r->id ?>" title="Resolve manually"><i class="bi bi-wrench"></i></button>
          <?php endif; ?>
        </td>
      </tr>
      <?php if ($r->status === 'PROCESSING'): ?>
      <tr class="collapse" id="res<?= (int) $r->id ?>"><td colspan="8" class="bg-body-tertiary">
        <form method="post" class="d-flex flex-wrap gap-2 align-items-center small">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r->id ?>"><input type="hidden" name="status" value="<?= e($status) ?>">
          <span>Only if CryptoPayr's dashboard shows the real outcome and the cron can't resolve it:</span>
          <input name="note" class="form-control form-control-sm w-auto" placeholder="note">
          <button name="action" value="complete" class="btn btn-sm btn-success" data-confirm="Mark COMPLETED: clears the reserve as spent. Only do this if the coins really left.">Mark completed</button>
          <button name="action" value="reject" class="btn btn-sm btn-danger" data-confirm="Mark REJECTED: returns the money to the merchant's balance. Only do this if nothing was sent.">Mark rejected + refund</button>
        </form>
      </td></tr>
      <?php endif; ?>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-body-secondary py-4">No payouts.</td></tr><?php endif; ?>
    </tbody></table></div>
  <div class="p-2 d-flex justify-content-between align-items-center small text-body-secondary"><span><?= (int) $pg['total'] ?> payouts</span><?= View::pagerHtml($pg) ?></div>
</div>
