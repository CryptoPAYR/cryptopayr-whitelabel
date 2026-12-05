<?php
include __DIR__ . '/_head.php';
$me = Auth::user();
$path = Router::path();
$nav = [
    'Overview' => [
        ['/admin', 'bi-grid-1x2', 'Dashboard'],
        ['/admin/merchants', 'bi-people', 'Merchants'],
    ],
    'Money' => [
        ['/admin/payments', 'bi-receipt', 'Payments'],
        ['/admin/payouts', 'bi-send', 'Payouts'],
    ],
    'System' => [
        ['/admin/webhooks', 'bi-arrow-left-right', 'Webhooks'],
        ['/admin/logs', 'bi-list-ul', 'Logs'],
        ['/admin/settings', 'bi-sliders', 'Settings'],
    ],
];
$active = function (string $p) use ($path): bool { return $p === '/admin' ? $path === '/admin' : str_starts_with($path, $p); };
$display = (string) ($me->name ?: $me->email);
$initial = mb_strtoupper(mb_substr($display, 0, 1));
?>
<body class="wl-app">
<div class="wl-ambient" aria-hidden="true"></div>
<div class="wl-shell">
  <aside class="wl-sidebar" id="sidebar">
    <div class="d-flex align-items-center">
      <a href="<?= e(url('/admin')) ?>" class="wl-sb-brand"><?php $size = 'sm'; include __DIR__ . '/_brand.php'; ?></a>
      <button class="wl-icobtn sm wl-sb-close" data-wl-sidebar-close aria-label="Close menu"><i class="bi bi-x-lg"></i></button>
    </div>
    <span class="wl-admin-pill"><i class="bi bi-shield-lock-fill"></i> Admin</span>
    <nav class="wl-sb-nav">
      <?php foreach ($nav as $group => $items): ?>
        <span class="wl-sb-group"><?= e($group) ?></span>
        <?php foreach ($items as [$p, $ic, $lb]): ?>
          <a class="wl-nav<?= $active($p) ? ' active' : '' ?>" href="<?= e(url($p)) ?>"><i class="bi <?= $ic ?>"></i><span><?= e($lb) ?></span></a>
        <?php endforeach; ?>
      <?php endforeach; ?>
      <span class="wl-sb-group">Switch</span>
      <a class="wl-nav accent" href="<?= e(url('/portal')) ?>"><i class="bi bi-person-badge"></i><span>My merchant portal</span></a>
    </nav>
    <div class="wl-sb-foot">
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
      <a href="<?= e(url('/admin')) ?>" class="wl-mob-brand"><?php $size = 'sm'; include __DIR__ . '/_brand.php'; ?></a>
      <div class="wl-avatar sm"><?= e($initial) ?></div>
    </header>
    <div class="wl-content">
      <div class="wl-pagehead">
        <div>
          <span class="wl-crumb">Admin</span>
          <h1><?= e($title ?? '') ?></h1>
        </div>
        <?php if (!Cron::healthy()): ?>
        <div class="wl-pagehead-actions"><a href="<?= e(url('/admin/settings?tab=cryptopayr')) ?>" class="wl-badge wl-badge-danger text-decoration-none">Cron not running</a></div>
        <?php endif; ?>
      </div>
      <?php if ($__upd = Updater::available()): ?>
        <div class="alert alert-info d-flex align-items-center gap-3 flex-wrap">
          <i class="bi bi-rocket-takeoff fs-5"></i>
          <div class="flex-grow-1"><strong>Version <?= e($__upd['version']) ?> is available</strong> — you're running <?= e(WL_VERSION) ?>.<?php if ($__upd['notes']): ?> <span class="small">What's new: <?= e(implode(' · ', array_slice($__upd['notes'], 0, 3))) ?></span><?php endif; ?></div>
          <?php if ($__upd['url'] !== ''): ?><a class="btn btn-sm btn-primary" href="<?= e($__upd['url']) ?>" target="_blank" rel="noopener">Download</a><?php endif; ?>
        </div>
      <?php endif; ?>
      <?php if (!TwoFactor::enabled($me) && !Settings::bool('require_admin_2fa') && Router::path() === '/admin'): ?>
        <div class="alert alert-warning small d-flex align-items-center gap-2"><i class="bi bi-shield-exclamation"></i><span>Your admin account has no two-factor authentication. <a href="<?= e(url('/portal/settings#security')) ?>">Turn it on</a> — it takes a minute and protects every merchant balance.</span></div>
      <?php endif; ?>
      <?php include __DIR__ . '/_flash.php'; ?>
      <?= $content ?>
    </div>
  </div>
</div>
<div class="wl-backdrop" data-wl-sidebar-close></div>
<?php include __DIR__ . '/_scripts.php'; ?>
</body></html>
