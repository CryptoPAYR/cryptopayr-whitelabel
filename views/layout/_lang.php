<?php /** Buyer-page language picker (plain GET form; works without JavaScript via the button). */ $__cur = Lang::current(); ?>
<form method="get" class="wl-lang d-inline-flex align-items-center gap-1" aria-label="<?= te('cx.language') ?>">
  <i class="bi bi-translate" aria-hidden="true"></i>
  <select name="lang" class="form-select form-select-sm" data-autosubmit aria-label="<?= te('cx.language') ?>">
    <?php foreach (Lang::LANGS as $__c => $__n): ?><option value="<?= e($__c) ?>" <?= $__c === $__cur ? 'selected' : '' ?> lang="<?= e($__c) ?>"><?= e($__n) ?></option><?php endforeach; ?>
  </select>
  <noscript><button class="btn btn-sm btn-link p-0">OK</button></noscript>
</form>
