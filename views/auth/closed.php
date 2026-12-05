<div class="text-center">
  <div class="wl-auth-icon"><i class="bi bi-lock"></i></div>
  <h1 class="mb-2">Registration is closed</h1>
  <p class="text-body-secondary">New accounts are created by invitation only.<?php if (setting('support_email') !== ''): ?> Contact <a href="mailto:<?= e(setting('support_email')) ?>"><?= e(setting('support_email')) ?></a> to get started.<?php endif; ?></p>
  <a href="<?= e(url('/login')) ?>" class="btn btn-outline-primary">Sign in</a>
</div>
