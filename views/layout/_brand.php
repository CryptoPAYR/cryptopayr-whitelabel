<?php /** Logo, or a wordmark with a monogram tile when no logo is uploaded. $size: 'sm'|'md'|'lg' */
$size = $size ?? 'md';
$h = ['sm' => 28, 'md' => 32, 'lg' => 40][$size] ?? 32;
$__title = (string) setting('site_title', 'Crypto Payments');
if (setting('logo_path') !== ''): ?>
<img src="<?= e(brand_url((string) setting('logo_path'))) ?>" alt="<?= e($__title) ?>" style="height:<?= $h ?>px;width:auto;max-width:220px" class="wl-logo">
<?php else: ?>
<span class="wl-wordmark" style="font-size:<?= round($h * 0.56) ?>px"><span class="wl-mark" style="width:<?= $h ?>px;height:<?= $h ?>px;font-size:<?= round($h * 0.5) ?>px"><?= e(mb_strtoupper(mb_substr(trim($__title) !== '' ? trim($__title) : 'P', 0, 1))) ?></span><span><?= e($__title) ?></span></span>
<?php endif; ?>
