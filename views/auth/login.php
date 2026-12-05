<h1 class="mb-1">Welcome back</h1>
<p class="text-body-secondary small mb-4">Sign in to your <?= e(setting('site_title')) ?> dashboard.</p>
<?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<form method="post" novalidate>
  <?= csrf_field() ?>
  <div class="mb-3"><label class="form-label">Email</label><input type="email" name="email" class="form-control" required autofocus autocomplete="email"></div>
  <div class="mb-3"><label class="form-label d-flex justify-content-between">Password <a href="<?= e(url('/forgot')) ?>" class="fw-semibold" style="text-transform:none;letter-spacing:0">Forgot?</a></label><input type="password" name="password" class="form-control" required autocomplete="current-password"></div>
  <button class="btn btn-primary w-100 mt-2">Sign in <i class="bi bi-arrow-right"></i></button>
</form>
<?php if (Settings::bool('registration_open')): ?><p class="text-center small mt-4 mb-0">New here? <a href="<?= e(url('/register')) ?>" class="fw-semibold">Create an account</a></p><?php endif; ?>
