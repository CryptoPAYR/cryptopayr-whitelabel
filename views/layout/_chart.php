<?php
/** Inline SVG bar chart. Expects $series = [['date','volume','count'], …]. */
$max = 0.0; $sum = 0.0;
foreach ($series as $s) { $max = max($max, (float) $s['volume']); $sum += (float) $s['volume']; }
$n = max(1, count($series)); $w = 600; $h = 170; $bw = $w / $n; $gap = min(6, $bw * 0.28);
?>
<?php if ($max <= 0): ?>
<div class="wl-chart-empty"><span><i class="bi bi-bar-chart me-1"></i> No volume in this period yet</span></div>
<?php else: ?>
<svg class="wl-chart" viewBox="0 0 <?= $w ?> <?= $h ?>" preserveAspectRatio="none" role="img" aria-label="Daily volume">
  <defs><linearGradient id="wlBarGrad" x1="0" y1="0" x2="0" y2="1"><stop offset="0" style="stop-color:var(--wl-brand);stop-opacity:1"/><stop offset="1" style="stop-color:var(--wl-brand);stop-opacity:.3"/></linearGradient></defs>
  <?php foreach ([0.25, 0.5, 0.75] as $gy): ?><line class="grid" x1="0" x2="<?= $w ?>" y1="<?= round($h * $gy, 1) ?>" y2="<?= round($h * $gy, 1) ?>"/><?php endforeach; ?>
  <?php foreach ($series as $i => $s): $v = (float) $s['volume']; $bh = max(2, ($v / $max) * ($h - 12)); ?>
    <rect class="bar" x="<?= round($i * $bw + $gap / 2, 1) ?>" y="<?= round($h - $bh, 1) ?>" width="<?= round(max(1, $bw - $gap), 1) ?>" height="<?= round($bh, 1) ?>" rx="3" <?= $v <= 0 ? 'opacity=".25"' : '' ?>><title><?= e($s['date']) ?>: $<?= number_format($v, 2) ?> (<?= (int) $s['count'] ?>)</title></rect>
  <?php endforeach; ?>
</svg>
<?php endif; ?>
<div class="wl-chart-foot"><span><?= e($series[0]['date'] ?? '') ?></span><span>Total $<?= number_format($sum, 2) ?> · Peak $<?= number_format($max, 2) ?></span><span><?= e($series[$n - 1]['date'] ?? '') ?></span></div>
