<?php include __DIR__ . '/_head.php'; ?>
<body>
<div class="wl-ambient" aria-hidden="true"></div>
<div class="wl-auth">
  <div class="wl-auth-box">
    <div class="wl-auth-brand"><a href="<?= e(url('/')) ?>"><?php $size = 'lg'; include __DIR__ . '/_brand.php'; ?></a></div>
    <?php include __DIR__ . '/_flash.php'; ?>
    <div class="wl-auth-card"><?= $content ?></div>
    <div class="wl-auth-foot">
      <a href="<?= e(url('/')) ?>"><i class="bi bi-arrow-left"></i> Home</a>
      <?php if (setting('support_email') !== ''): ?><span>·</span><a href="mailto:<?= e(setting('support_email')) ?>">Support</a><?php endif; ?>
      <span>·</span>
      <?php $themeClass = 'sm'; include __DIR__ . '/_theme.php'; ?>
    </div>
  </div>
</div>
<?php include __DIR__ . '/_scripts.php'; ?>
</body></html>
