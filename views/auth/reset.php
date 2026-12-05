<div class="wl-auth-icon"><i class="bi bi-shield-lock"></i></div>
<h1 class="mb-1">Choose a new password</h1>
<p class="text-body-secondary small mb-4">At least 8 characters.</p>
<?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<form method="post" novalidate>
  <?= csrf_field() ?>
  <div class="mb-3"><label class="form-label">New password</label><input type="password" name="password" class="form-control" required minlength="8" autofocus autocomplete="new-password"></div>
  <div class="mb-3"><label class="form-label">Repeat password</label><input type="password" name="password2" class="form-control" required minlength="8" autocomplete="new-password"></div>
  <button class="btn btn-primary w-100">Save password</button>
</form>
