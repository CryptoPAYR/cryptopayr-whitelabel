<?php $__icons = ['success' => 'bi-check-circle-fill', 'danger' => 'bi-exclamation-octagon-fill', 'warning' => 'bi-exclamation-triangle-fill', 'info' => 'bi-info-circle-fill']; ?>
<?php foreach (flashes() as $f): ?>
<div class="wl-flash"><div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show d-flex align-items-start gap-2" role="alert">
  <i class="bi <?= $__icons[$f['type']] ?? 'bi-info-circle-fill' ?> mt-1"></i><div><?= e($f['message']) ?></div>
  <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div></div>
<?php endforeach; ?>
