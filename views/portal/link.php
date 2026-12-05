<?php $url = PaymentLink::url($l); ?>
<div class="row g-3">
  <div class="col-xl-5">
    <div class="wl-card mb-3">
      <div class="card-header d-flex justify-content-between align-items-center"><?= $l->kind === 'donation' ? 'Donation page' : 'Payment link' ?> <?= $l->active ? '<span class="wl-badge wl-badge-success">Live</span>' : '<span class="wl-badge wl-badge-muted">Paused</span>' ?></div>
      <div class="p-3">
        <div class="input-group mb-3"><input class="form-control mono small" readonly value="<?= e($url) ?>" id="plink"><button class="btn btn-outline-secondary" type="button" data-copy="#plink"><i class="bi bi-clipboard"></i></button><a class="btn btn-outline-secondary" href="<?= e($url) ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i></a></div>
        <div class="d-flex gap-3 align-items-center">
          <div class="wl-qr sm" id="link-qr" data-qr="<?= e($url) ?>"></div>
          <div class="small text-body-secondary">Print it, put it on a counter or a flyer: customers scan and pay.<div class="mt-2"><strong class="text-body"><?= e(money($stats['volume'])) ?></strong> collected · <?= (int) $stats['paid'] ?> payments · <?= (int) $l->uses ?> checkouts started</div></div>
        </div>
        <div class="d-flex gap-2 mt-3">
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><button class="btn btn-sm btn-outline-secondary"><?= $l->active ? '<i class="bi bi-pause"></i> Pause' : '<i class="bi bi-play"></i> Resume' ?></button></form>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn btn-sm btn-outline-danger" data-confirm="Delete this link? Payments already made are kept.">Delete</button></form>
        </div>
      </div>
    </div>
    <div class="wl-card">
      <div class="card-header">Recent payments</div>
      <ul class="list-group list-group-flush small">
        <?php if (!$payments): ?><li class="list-group-item text-body-secondary">None yet.</li><?php endif; ?>
        <?php foreach ($payments as $p): ?>
          <li class="list-group-item d-flex justify-content-between align-items-center"><a class="mono" href="<?= e(url('/portal/payments/' . $p->public_id)) ?>"><?= e($p->public_id) ?></a><span><?= e(number_format((float) $p->amount, 2) . ' ' . $p->currency) ?> <?= status_badge($p->status) ?></span></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
  <div class="col-xl-7">
    <div class="wl-card">
      <div class="card-header">Edit</div>
      <div class="p-4">
        <?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save">
          <?php $f = (array) $l; $isNew = false; include __DIR__ . '/_link-form.php'; ?>
          <button class="btn btn-primary mt-4">Save changes</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php View::$foot .= '<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script><script>(function(){var q=document.getElementById("link-qr");if(q&&window.QRCode){new QRCode(q,{text:q.getAttribute("data-qr"),width:144,height:144,correctLevel:QRCode.CorrectLevel.M});}})();</script>'; ?>
