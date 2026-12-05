<?php
$final = in_array($p->status, Payment::FINAL, true);
$merchantName = $merchant ? ($merchant->business_name ?: $merchant->name ?: setting('site_title')) : setting('site_title');
$exp = $p->expires_at ? strtotime($p->expires_at . ' UTC') : 0;
$secondsLeft = $exp ? max(0, $exp - time()) : 0;
$step = $p->address === '' ? 1 : 2;
?>
<div class="card wl-checkout" id="checkout"
     data-id="<?= e($p->public_id) ?>" data-status="<?= e($p->status) ?>" data-expires="<?= (int) $secondsLeft ?>"
     data-status-url="<?= e(url('/checkout/' . $p->public_id . '/status')) ?>" data-recheck-url="<?= e(url('/checkout/' . $p->public_id . '/recheck')) ?>"
     data-redirect="<?= e($p->status === 'COMPLETED' ? Payment::returnUrl($p, 'completed') : '') ?>"
     data-i18n="<?= e(Lang::js(['js.pick_failed', 'js.network_error', 'js.partial', 'js.checking', 'js.none_yet', 'js.check_failed'])) ?>">
  <div class="card-body">
    <div class="wl-cx-head">
      <div class="min-w-0">
        <div class="wl-cx-to"><?= te('cx.pay_to') ?></div>
        <div class="wl-cx-merchant"><?= e($merchantName) ?></div>
        <?php if ($p->description !== ''): ?><div class="wl-cx-meta"><?= e($p->description) ?></div><?php endif; ?>
        <?php if ($p->order_id !== ''): ?><div class="wl-cx-meta"><?= te('cx.order', ['id' => $p->order_id]) ?></div><?php endif; ?>
      </div>
      <div class="wl-cx-amount">
        <strong><?= e(number_format((float) $p->amount, 2)) ?></strong>
        <span><?= e($p->currency) ?></span>
      </div>
    </div>
    <div class="wl-cx-sep"></div>

    <?php if ($p->status === 'COMPLETED'): ?>
      <div class="wl-cx-result" id="state-completed">
        <div class="wl-check"><i class="bi bi-check-lg"></i></div>
        <h2><?= te('cx.confirmed') ?></h2>
        <p class="mb-3"><?= tr('cx.thanks_amount', ['amount' => '<strong class="text-body">' . e(number_format((float) $p->amount, 2) . ' ' . $p->currency) . '</strong>']) ?></p>
        <?php if ($p->success_url !== ''): ?><a href="<?= e(Payment::returnUrl($p, 'completed')) ?>" class="btn btn-primary btn-lg w-100" id="btn-return"><?= te('cx.return_to', ['name' => $merchantName]) ?> <i class="bi bi-arrow-right"></i></a><?php endif; ?>
        <div class="wl-cx-ref"><?= te('cx.reference', ['id' => $p->public_id]) ?></div>
      </div>

    <?php elseif ($final): ?>
      <div class="wl-cx-result">
        <div class="wl-bad"><i class="bi bi-x-lg"></i></div>
        <h2><?= te($p->status === 'EXPIRED' ? 'cx.status_expired' : 'cx.status_cancelled') ?></h2>
        <p><?= te('cx.no_longer_valid', ['name' => $merchantName]) ?></p>
        <?php if ($p->cancel_url !== ''): ?><a href="<?= e(Payment::returnUrl($p, 'cancelled')) ?>" class="btn btn-outline-secondary w-100"><i class="bi bi-arrow-left"></i> <?= te('cx.back_to', ['name' => $merchantName]) ?></a><?php endif; ?>
      </div>

    <?php elseif ($step === 1): ?>
      <div class="wl-cx-steps"><span class="on"><i>1</i> <?= te('cx.step_coin') ?></span><span class="line"></span><span><i>2</i> <?= te('cx.step_send') ?></span></div>
      <!-- Step 1: coin picker -->
      <div id="state-pick">
        <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
          <h2 class="wl-cx-title"><?= te('cx.choose_coin') ?></h2>
          <div class="wl-cx-search"><i class="bi bi-search"></i><input type="search" class="form-control form-control-sm" placeholder="<?= te('cx.search') ?>" id="coin-search" autocomplete="off" aria-label="<?= te('cx.search_coins') ?>"></div>
        </div>
        <?php if (!$coins): ?>
          <div class="alert alert-warning"><?= te('cx.methods_down') ?></div>
        <?php endif; ?>
        <form method="post" action="<?= e(url('/checkout/' . $p->public_id . '/coin')) ?>" id="coin-form">
          <?= csrf_field() ?>
          <input type="hidden" name="coin" id="f-coin"><input type="hidden" name="network" id="f-network">
          <div class="wl-coin-grid" id="coin-grid">
            <?php foreach ($coins as $c): $t = $c['ticker']; $rate = isset($rates[$t]) && (float) $rates[$t] > 0 && (float) $p->amount_usd > 0 ? (float) $p->amount_usd / (float) $rates[$t] : null; ?>
              <button type="button" class="wl-coin-btn" data-coin="<?= e($t) ?>" data-name="<?= e($c['name']) ?>" data-networks='<?= e(json_encode(array_values($c['networks']))) ?>'>
                <?= coin_icon($t) ?>
                <span class="t"><?= e($t) ?></span>
                <span class="n"><?= e($c['name']) ?></span>
                <?php if ($rate !== null): ?><span class="r">≈ <?= e(crypto_fmt($rate, $rate < 1 ? 6 : 4)) ?></span><?php endif; ?>
              </button>
            <?php endforeach; ?>
          </div>
        </form>
        <div id="network-pick" class="wl-netpick d-none">
          <div class="small fw-semibold text-body mb-2"><i class="bi bi-diagram-3 me-1"></i> <?= tr('cx.choose_network', ['coin' => '<span id="np-coin"></span>']) ?></div>
          <div class="d-flex flex-wrap gap-2" id="network-list"></div>
        </div>
        <div class="wl-cx-busy" id="coin-busy" style="display:none"><div class="spinner-border spinner-border-sm"></div> <?= te('cx.preparing') ?></div>
        <div class="alert alert-danger mt-3 d-none" id="coin-error"></div>
      </div>
      <?php if ($p->cancel_url !== ''): ?>
      <form method="post" action="<?= e(url('/checkout/' . $p->public_id . '/cancel')) ?>" class="text-center mt-3"><?= csrf_field() ?><button class="btn btn-link btn-sm"><?= te('cx.cancel_return', ['name' => $merchantName]) ?></button></form>
      <?php endif; ?>

    <?php else: ?>
      <!-- Step 2: deposit -->
      <div id="state-deposit">
        <div class="wl-cx-steps"><span class="done"><i><i class="bi bi-check"></i></i> <?= te('cx.step_coin_short') ?></span><span class="line"></span><span class="on"><i>2</i> <?= te('cx.step_send') ?></span></div>
        <div class="d-flex justify-content-between align-items-center">
          <div class="wl-cx-coin"><?= coin_icon((string) $p->coin) ?><div><strong><?= e($p->coin) ?></strong><small><?= te('cx.on_network', ['network' => $p->network]) ?></small></div></div>
          <div class="wl-cx-timer"><i class="bi bi-clock"></i><span id="timer">--:--</span></div>
        </div>
        <div class="wl-qr-wrap"><div class="wl-qr" id="qr" data-qr="<?= e($p->qr_string ?: $p->address) ?>"></div></div>
        <div class="wl-cx-field">
          <label class="form-label mb-1" for="amt"><?= te('cx.send_exactly') ?></label>
          <div class="input-group">
            <input class="form-control amt" readonly value="<?= e(crypto_fmt($p->crypto_amount)) ?>" id="amt">
            <span class="input-group-text"><?= e($p->coin) ?></span>
            <button class="btn btn-outline-secondary" type="button" data-copy="#amt" title="<?= te('cx.copy_amount') ?>"><i class="bi bi-copy"></i></button>
          </div>
        </div>
        <div class="wl-cx-field">
          <label class="form-label mb-1" for="addr"><?= te('cx.to_address') ?></label>
          <div class="input-group">
            <input class="form-control small" readonly value="<?= e($p->address) ?>" id="addr">
            <button class="btn btn-outline-secondary" type="button" data-copy="#addr" title="<?= te('cx.copy_address') ?>"><i class="bi bi-copy"></i></button>
          </div>
        </div>
        <div class="alert alert-warning small mt-3 mb-0 d-flex gap-2">
          <i class="bi bi-exclamation-triangle-fill mt-1"></i>
          <div><?= tr('cx.only_send', ['coin' => '<strong>' . e($p->coin) . '</strong>', 'network' => '<strong>' . e($p->network) . '</strong>']) ?></div>
        </div>
        <div id="partial" class="alert alert-info small mt-3 mb-0 d-none"></div>
        <div class="wl-cx-wait" id="waiting"><span class="wl-pulse"></span> <?= te('cx.waiting') ?></div>
        <div class="d-flex gap-2 mt-3">
          <button class="btn btn-primary flex-grow-1" id="btn-recheck"><i class="bi bi-arrow-repeat"></i> <?= te('cx.check_now') ?></button>
          <a class="btn btn-outline-secondary" href="<?= e(url('/checkout/' . $p->public_id)) ?>" title="<?= te('cx.change_coin') ?>" aria-label="<?= te('cx.change_coin') ?>"><i class="bi bi-arrow-left-right"></i></a>
        </div>
        <div class="small text-body-secondary text-center mt-3" id="recheck-msg"></div>
      </div>
      <div class="wl-cx-result d-none" id="state-completed">
        <div class="wl-check"><i class="bi bi-check-lg"></i></div>
        <h2><?= te('cx.confirmed') ?></h2>
        <p class="mb-3"><?= te('cx.thanks') ?></p>
        <a href="#" class="btn btn-primary btn-lg w-100 d-none" id="btn-return"><?= te('cx.return_to', ['name' => $merchantName]) ?> <i class="bi bi-arrow-right"></i></a>
        <div class="wl-cx-ref"><?= te('cx.reference', ['id' => $p->public_id]) ?></div>
      </div>
      <div class="wl-cx-result d-none" id="state-expired">
        <div class="wl-bad"><i class="bi bi-hourglass-bottom"></i></div>
        <h2><?= te('cx.window_expired') ?></h2>
        <p><?= te('cx.expired_help', ['name' => $merchantName]) ?></p>
        <button class="btn btn-outline-primary w-100" id="btn-recheck-2"><i class="bi bi-arrow-repeat"></i> <?= te('cx.check') ?></button>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php
if (!$final && $p->address !== '') View::$foot .= '<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>';
if (!$final || $p->status === 'COMPLETED') View::$foot .= '<script src="' . e(url('/assets/js/checkout.js')) . '?v=' . WL_VERSION . '"></script>';
?>
