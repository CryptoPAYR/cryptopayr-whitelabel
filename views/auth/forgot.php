<div class="wl-auth-icon"><i class="bi bi-key"></i></div>
<h1 class="mb-1">Reset your password</h1>
<p class="text-body-secondary small mb-4">We'll email you a link to choose a new one.</p>
<?php if ($done): ?>
  <div class="alert alert-success">If an account exists for that address, a reset link has been emailed. It is valid for one hour.</div>
  <a href="<?= e(url('/login')) ?>" class="btn btn-outline-primary w-100">Back to sign in</a>
<?php else: ?>
<form method="post" novalidate>
  <?= csrf_field() ?>
  <div class="mb-3"><label class="form-label">Email</label><input type="email" name="email" class="form-control" required autofocus></div>
  <button class="btn btn-primary w-100">Send reset link</button>
</form>
<p class="text-center small mt-4 mb-0"><a href="<?= e(url('/login')) ?>">Back to sign in</a></p>
<?php endif; ?>
