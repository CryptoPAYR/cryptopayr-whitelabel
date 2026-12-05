<?php
include __DIR__ . '/_head.php';
$me = Auth::user();
$path = Router::path();
$nav = [
    'Overview' => [
        ['/portal', 'bi-grid-1x2', 'Dashboard'],
        ['/portal/payments', 'bi-receipt', 'Payments'],
        ['/portal/payouts', 'bi-send', 'Payouts'],
        ['/portal/ledger', 'bi-journal-text', 'Balance history'],
    ],
    'Get paid' => array_values(array_filter([
        feature('links') || feature('donations') ? ['/portal/links', 'bi-link-45deg', 'Payment links'] : null,
        feature('invoices') ? ['/portal/invoices', 'bi-file-earmark-text', 'Invoices'] : null,
        feature('subscriptions') ? ['/portal/subscriptions', 'bi-arrow-repeat', 'Subscriptions'] : null,
        feature('pos') ? ['/portal/pos', 'bi-shop', 'Point of sale'] : null,
    ])),
    'Build' => array_values(array_filter([
        ['/portal/developers', 'bi-code-slash', 'Developers'],
        feature('plugins') ? ['/portal/plugins', 'bi-plug', 'Shop plugins'] : null,
        ['/docs', 'bi-book', 'API docs'],
    ])),
    'Account' => [
        ['/portal/settings', 'bi-gear', 'Settings'],
    ],
];
$nav = array_filter($nav);
$active = function (string $p) use ($path): bool { return $p === '/portal' ? $path === '/portal' : str_starts_with($path, $p); };
$bal = Wallet::balance((int) $me->id);
$display = (string) ($me->business_name ?: $me->name ?: $me->email);
$initial = mb_strtoupper(mb_substr($display, 0, 1));
?>
<body class="wl-app">
<div class="wl-ambient" aria-hidden="true"></div>
<div class="wl-shell">
  <aside class="wl-sidebar" id="sidebar">
    <div class="d-flex align-items-center">
      <a href="<?= e(url('/portal')) ?>" class="wl-sb-brand"><?php $size = 'sm'; include __DIR__ . '/_brand.php'; ?></a>
      <button class="wl-icobtn sm wl-sb-close" data-wl-sidebar-close aria-label="Close menu"><i class="bi bi-x-lg"></i></button>
    </div>
    <nav class="wl-sb-nav">
      <?php foreach ($nav as $group => $items): ?>
        <span class="wl-sb-group"><?= e($group) ?></span>
        <?php foreach ($items as [$p, $ic, $lb]): ?>
          <a class="wl-nav<?= $active($p) ? ' active' : '' ?>" href="<?= e(url($p)) ?>"><i class="bi <?= $ic ?>"></i><span><?= e($lb) ?></span></a>
        <?php endforeach; ?>
      <?php endforeach; ?>
      <?php if ($me->role === 'admin'): ?>
        <span class="wl-sb-group">Staff</span>
        <a class="wl-nav accent" href="<?= e(url('/admin')) ?>"><i class="bi bi-shield-lock"></i><span>Admin panel</span></a>
      <?php endif; ?>
    </nav>
    <div class="wl-sb-foot">
      <a class="wl-sb-bal" href="<?= e(url('/portal/payouts')) ?>">
        <span>Available balance</span>
        <strong><?= e(money($bal['available'])) ?></strong>
        <?php if ($bal['pending'] > 0): ?><small class="text-body-secondary"><?= e(money($bal['pending'])) ?> in payouts</small><?php endif; ?>
        <em>Withdraw <i class="bi bi-arrow-right"></i></em>
      </a>
      <div class="wl-sb-user">
        <div class="wl-avatar"><?= e($initial) ?></div>
        <div class="wl-sb-user-meta"><strong><?= e($display) ?></strong><span><?= e($me->email) ?></span></div>
        <?php $themeClass = 'sm'; include __DIR__ . '/_theme.php'; ?>
        <a class="wl-icobtn sm danger" href="<?= e(url('/logout')) ?>" title="Sign out" aria-label="Sign out"><i class="bi bi-box-arrow-right"></i></a>
      </div>
    </div>
  </aside>
  <div class="wl-main">
    <header class="wl-mobtop">
      <button class="wl-icobtn" data-wl-sidebar-open aria-label="Open menu"><i class="bi bi-list fs-5"></i></button>
      <a href="<?= e(url('/portal')) ?>" class="wl-mob-brand"><?php $size = 'sm'; include __DIR__ . '/_brand.php'; ?></a>
      <div class="wl-avatar sm"><?= e($initial) ?></div>
    </header>
    <div class="wl-content">
      <div class="wl-pagehead">
        <div>
          <span class="wl-crumb"><?= e(setting('site_title')) ?></span>
          <h1><?= e($title ?? '') ?></h1>
        </div>
        <div class="wl-pagehead-actions">
          <?php if (!str_starts_with($path, '/portal/payments/new')): ?><a href="<?= e(url('/portal/payments/new')) ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> New payment</a><?php endif; ?>
        </div>
      </div>
      <?php include __DIR__ . '/_flash.php'; ?>
      <?= $content ?>
    </div>
  </div>
</div>
<div class="wl-backdrop" data-wl-sidebar-close></div>
<?php include __DIR__ . '/_scripts.php'; ?>
</body></html>
