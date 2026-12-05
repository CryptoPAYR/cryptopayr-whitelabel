<h1 class="mb-1">Create your account</h1>
<p class="text-body-secondary small mb-4">Start accepting crypto payments in minutes.</p>
<?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<form method="post" novalidate>
  <?= csrf_field() ?>
  <div style="position:absolute;left:-9999px" aria-hidden="true"><input type="text" name="website_url" tabindex="-1" autocomplete="off"></div>
  <div class="row g-2">
    <div class="col-6"><label class="form-label">Your name</label><input name="name" class="form-control" value="<?= e($old['name'] ?? '') ?>" autocomplete="name"></div>
    <div class="col-6"><label class="form-label">Business</label><input name="business_name" class="form-control" value="<?= e($old['business_name'] ?? '') ?>" autocomplete="organization"></div>
  </div>
  <div class="mt-3"><label class="form-label">Email</label><input type="email" name="email" class="form-control" required value="<?= e($old['email'] ?? '') ?>" autocomplete="email"></div>
  <div class="mt-3"><label class="form-label">Website <span class="text-body-secondary">(optional)</span></label><input type="url" name="website" class="form-control" placeholder="https://" value="<?= e($old['website'] ?? '') ?>"></div>
  <div class="row g-2 mt-1">
    <div class="col-6"><label class="form-label">Password</label><input type="password" name="password" class="form-control" required minlength="8" autocomplete="new-password"></div>
    <div class="col-6"><label class="form-label">Repeat</label><input type="password" name="password2" class="form-control" required minlength="8" autocomplete="new-password"></div>
  </div>
  <?php if (setting('terms_url') !== ''): ?>
  <div class="form-check mt-3"><input class="form-check-input" type="checkbox" name="agree" id="agree" required><label class="form-check-label small" for="agree">I agree to the <a href="<?= e(http_url((string) setting('terms_url')) ? setting('terms_url') : '#') ?>" target="_blank" rel="noopener">terms</a><?php if (setting('privacy_url') !== ''): ?> and <a href="<?= e(http_url((string) setting('privacy_url')) ? setting('privacy_url') : '#') ?>" target="_blank" rel="noopener">privacy policy</a><?php endif; ?>.</label></div>
  <?php endif; ?>
  <button class="btn btn-primary w-100 mt-4">Create account <i class="bi bi-arrow-right"></i></button>
</form>
<p class="text-center small mt-4 mb-0">Already have an account? <a href="<?= e(url('/login')) ?>" class="fw-semibold">Sign in</a></p>
