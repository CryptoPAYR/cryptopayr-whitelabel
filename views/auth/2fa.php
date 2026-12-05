<div class="wl-auth-icon"><i class="bi bi-shield-lock"></i></div>
<h1 class="mb-1">Two-factor authentication</h1>
<p class="text-body-secondary small mb-4">Enter the 6-digit code from your authenticator app, or one of your backup codes.</p>
<?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<form method="post" novalidate>
  <?= csrf_field() ?>
  <div class="mb-3">
    <label class="form-label" for="code">Code</label>
    <input id="code" name="code" class="form-control form-control-lg text-center mono" required autofocus autocomplete="one-time-code" inputmode="text" maxlength="12" placeholder="123 456" spellcheck="false">
  </div>
  <button class="btn btn-primary w-100">Verify <i class="bi bi-arrow-right"></i></button>
</form>
<p class="text-center small mt-4 mb-0"><a href="<?= e(url('/login')) ?>">Use a different account</a></p>
