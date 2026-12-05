<div class="row g-3">
  <div class="col-xl-7">
    <div class="wl-card">
      <div class="card-header">Your links</div>
      <?php if (!$rows): ?>
        <div class="wl-empty"><i class="bi bi-link-45deg"></i>No links yet. Create one on the right — share it anywhere and get paid in crypto.</div>
      <?php else: ?>
      <div class="table-responsive"><table class="table align-middle">
        <thead><tr><th>Link</th><th>Price</th><th>Collected</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $l): $st = $stats[$l->id]; ?>
          <tr>
            <td class="min-w-0"><a href="<?= e(url('/portal/links/' . $l->public_id)) ?>" class="fw-semibold"><?= e($l->title) ?></a>
              <div class="small text-body-secondary"><i class="bi <?= $l->kind === 'donation' ? 'bi-heart' : 'bi-link-45deg' ?>"></i> <?= $l->kind === 'donation' ? 'Donation page' : 'Payment link' ?> · <span class="mono"><?= e(parse_url(PaymentLink::url($l), PHP_URL_PATH)) ?></span></div></td>
            <td><?= $l->amount !== null ? e(number_format((float) $l->amount, 2) . ' ' . $l->currency) : '<span class="text-body-secondary">Any amount</span>' ?></td>
            <td><?= e(money($st['volume'])) ?><div class="small text-body-secondary"><?= (int) $st['paid'] ?> paid</div></td>
            <td><?= $l->active ? '<span class="wl-badge wl-badge-success">Live</span>' : '<span class="wl-badge wl-badge-muted">Paused</span>' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-xl-5">
    <div class="wl-card">
      <div class="card-header">New link</div>
      <div class="p-4">
        <?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
        <form method="post"><?= csrf_field() ?>
          <?php $f = $old; $isNew = true; include __DIR__ . '/_link-form.php'; ?>
          <button class="btn btn-primary mt-4 w-100"><i class="bi bi-plus-lg"></i> Create</button>
        </form>
      </div>
    </div>
  </div>
</div>
