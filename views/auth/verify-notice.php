<div class="text-center">
  <div class="wl-auth-icon"><i class="bi bi-envelope-check"></i></div>
  <h1 class="mb-2">Confirm your email</h1>
  <p class="text-body-secondary">We sent a confirmation link to <strong><?= e($user->email) ?></strong>. Click it to activate your account.</p>
  <?php if ($sent): ?><div class="alert alert-success">A new confirmation email is on its way.</div><?php endif; ?>
  <form method="post" class="d-inline"><?= csrf_field() ?><button class="btn btn-outline-primary btn-sm">Resend email</button></form>
  <a href="<?= e(url('/logout')) ?>" class="btn btn-link btn-sm">Sign out</a>
</div>
