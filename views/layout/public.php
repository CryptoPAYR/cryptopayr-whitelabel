<?php
include __DIR__ . '/_head.php';
$isHome = Router::path() === '/';
$regOpen = Settings::bool('registration_open');
$anchor = function (string $id) use ($isHome): string { return $isHome ? '#' . $id : url('/') . '#' . $id; };
?>
<body class="wl-site">
<div class="wl-ambient" aria-hidden="true"></div>
<header class="wl-topnav" id="topnav">
  <div class="container wl-topnav-inner">
    <a class="d-flex align-items-center" href="<?= e(url('/')) ?>"><?php $size = 'md'; include __DIR__ . '/_brand.php'; ?></a>
    <nav class="wl-links">
      <a href="<?= e($anchor('features')) ?>">Features</a>
      <a href="<?= e($anchor('coins')) ?>">Coins</a>
      <a href="<?= e($anchor('how')) ?>">How it works</a>
      <a href="<?= e($anchor('developers')) ?>">Developers</a>
      <a href="<?= e(url('/docs')) ?>">API docs</a>
    </nav>
    <div class="wl-right">
      <?php include __DIR__ . '/_theme.php'; ?>
      <?php if (Auth::check()): ?>
        <a class="btn btn-primary btn-sm wl-hide-sm" href="<?= e(url(Auth::isAdmin() ? '/admin' : '/portal')) ?>">Dashboard <i class="bi bi-arrow-right"></i></a>
      <?php else: ?>
        <a class="wl-signin wl-hide-sm" href="<?= e(url('/login')) ?>">Sign in</a>
        <?php if ($regOpen): ?><a class="btn btn-primary btn-sm wl-hide-sm" href="<?= e(url('/register')) ?>">Get started <i class="bi bi-arrow-right"></i></a><?php endif; ?>
      <?php endif; ?>
      <button class="wl-icobtn wl-burger" type="button" data-wl-menu aria-label="Menu" aria-expanded="false"><i class="bi bi-list fs-5"></i></button>
    </div>
  </div>
  <div class="wl-mobmenu" id="mobmenu">
    <a href="<?= e($anchor('features')) ?>">Features</a>
    <a href="<?= e($anchor('coins')) ?>">Supported coins</a>
    <a href="<?= e($anchor('how')) ?>">How it works</a>
    <a href="<?= e($anchor('developers')) ?>">Developers</a>
    <a href="<?= e(url('/docs')) ?>">API docs</a>
    <?php if (Auth::check()): ?>
      <a class="btn btn-primary" href="<?= e(url(Auth::isAdmin() ? '/admin' : '/portal')) ?>">Dashboard</a>
    <?php else: ?>
      <a href="<?= e(url('/login')) ?>">Sign in</a>
      <?php if ($regOpen): ?><a class="btn btn-primary" href="<?= e(url('/register')) ?>">Create free account</a><?php endif; ?>
    <?php endif; ?>
  </div>
</header>
<main class="flex-grow-1">
  <?php if (!empty($_SESSION['flash'])): ?><div class="container pt-3"><?php include __DIR__ . '/_flash.php'; ?></div><?php endif; ?>
  <?= $content ?>
</main>
<footer class="wl-footer">
  <div class="container">
    <div class="row g-4">
      <div class="col-lg-5">
        <a href="<?= e(url('/')) ?>"><?php $size = 'md'; include __DIR__ . '/_brand.php'; ?></a>
        <p class="wl-foot-about"><?= e(setting('site_tagline', 'Accept crypto payments. Get paid in minutes.')) ?></p>
      </div>
      <div class="col-6 col-lg-2 offset-lg-1">
        <h4>Product</h4>
        <ul>
          <li><a href="<?= e($anchor('features')) ?>">Features</a></li>
          <li><a href="<?= e($anchor('coins')) ?>">Supported coins</a></li>
          <li><a href="<?= e($anchor('how')) ?>">How it works</a></li>
          <li><a href="<?= e(url('/docs')) ?>">API docs</a></li>
        </ul>
      </div>
      <div class="col-6 col-lg-2">
        <h4>Account</h4>
        <ul>
          <?php if (Auth::check()): ?>
            <li><a href="<?= e(url(Auth::isAdmin() ? '/admin' : '/portal')) ?>">Dashboard</a></li>
          <?php else: ?>
            <li><a href="<?= e(url('/login')) ?>">Sign in</a></li>
            <?php if ($regOpen): ?><li><a href="<?= e(url('/register')) ?>">Create account</a></li><?php endif; ?>
            <li><a href="<?= e(url('/forgot')) ?>">Reset password</a></li>
          <?php endif; ?>
        </ul>
      </div>
      <?php if (setting('support_email') !== '' || setting('terms_url') !== '' || setting('privacy_url') !== ''): ?>
      <div class="col-6 col-lg-2">
        <h4>Company</h4>
        <ul>
          <?php if (setting('support_email') !== ''): ?><li><a href="mailto:<?= e(setting('support_email')) ?>">Support</a></li><?php endif; ?>
          <?php if (setting('terms_url') !== ''): ?><li><a href="<?= e(http_url((string) setting('terms_url')) ? setting('terms_url') : '#') ?>">Terms</a></li><?php endif; ?>
          <?php if (setting('privacy_url') !== ''): ?><li><a href="<?= e(http_url((string) setting('privacy_url')) ? setting('privacy_url') : '#') ?>">Privacy</a></li><?php endif; ?>
        </ul>
      </div>
      <?php endif; ?>
    </div>
    <div class="wl-footer-bottom">
      <span>&copy; <?= date('Y') ?> <?= e(setting('site_title')) ?><?= setting('footer_text') !== '' ? ' · ' . e(setting('footer_text')) : '' ?></span>
      <span class="wl-secure"><i class="bi bi-shield-check"></i> Payments are final — no chargebacks</span>
    </div>
  </div>
</footer>
<?php include __DIR__ . '/_scripts.php'; ?>
</body></html>
