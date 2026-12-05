<?php $htmlLang = Lang::current(); include __DIR__ . '/_head.php'; ?>
<body class="wl-checkout-body">
<div class="wl-ambient" aria-hidden="true"></div>
<div class="wl-cx-wrap">
  <div class="wl-cx-top"><?php $size = 'md'; include __DIR__ . '/_brand.php'; ?></div>
  <?php include __DIR__ . '/_flash.php'; ?>
  <?= $content ?>
  <div class="wl-cx-foot">
    <span class="wl-secure"><i class="bi bi-shield-lock-fill"></i> <?= te('cx.secure') ?></span>
    <?php if (setting('support_email') !== ''): ?><span>·</span><a href="mailto:<?= e(setting('support_email')) ?>"><?= te('cx.help') ?></a><?php endif; ?>
    <span>·</span>
    <?php include __DIR__ . '/_lang.php'; ?>
    <?php $themeClass = 'sm'; include __DIR__ . '/_theme.php'; ?>
  </div>
</div>
<?php include __DIR__ . '/_scripts.php'; ?>
</body></html>
