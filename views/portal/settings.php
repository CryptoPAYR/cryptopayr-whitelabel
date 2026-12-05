<div class="row g-3">
  <div class="col-lg-6">
    <div class="wl-card">
      <div class="card-header">Profile</div>
      <div class="p-3">
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="action" value="profile">
          <div class="mb-2"><label class="form-label">Your name</label><input name="name" class="form-control" value="<?= e($user->name) ?>"></div>
          <div class="mb-2"><label class="form-label">Business name <span class="text-body-secondary">(shown on the checkout)</span></label><input name="business_name" class="form-control" value="<?= e($user->business_name) ?>"></div>
          <div class="mb-3"><label class="form-label">Website</label><input name="website" class="form-control" placeholder="https://" value="<?= e($user->website) ?>"></div>
          <div class="mb-3"><label class="form-label">Email</label><input class="form-control" value="<?= e($user->email) ?>" disabled><div class="form-text">Contact support to change your email.</div></div>
          <button class="btn btn-primary btn-sm">Save</button>
        </form>
      </div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="wl-card">
      <div class="card-header">Password</div>
      <div class="p-3">
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="action" value="password">
          <div class="mb-2"><label class="form-label">Current password</label><input type="password" name="current" class="form-control" required autocomplete="current-password"></div>
          <div class="mb-2"><label class="form-label">New password</label><input type="password" name="password" class="form-control" required minlength="8" autocomplete="new-password"></div>
          <div class="mb-3"><label class="form-label">Repeat new password</label><input type="password" name="password2" class="form-control" required minlength="8" autocomplete="new-password"></div>
          <button class="btn btn-primary btn-sm">Change password</button>
        </form>
      </div>
    </div>
    <div class="wl-card mt-3" id="security">
      <div class="card-header d-flex justify-content-between align-items-center">Two-factor authentication
        <?= TwoFactor::enabled($user) ? '<span class="wl-badge wl-badge-success">On</span>' : '<span class="wl-badge wl-badge-muted">Off</span>' ?>
      </div>
      <div class="p-3">
        <?php if (!empty($backupCodes)): ?>
          <div class="alert alert-warning small">
            <strong>Save these backup codes now — they are shown once.</strong> Each works one time if you lose your phone.
            <div class="row g-1 mt-2 mono" id="backup-codes"><?php foreach ($backupCodes as $c): ?><div class="col-6"><?= e($c) ?></div><?php endforeach; ?></div>
            <button type="button" class="btn btn-sm btn-outline-secondary mt-2" data-copy-text="<?= e(implode("\n", $backupCodes)) ?>" data-copy><i class="bi bi-clipboard"></i> Copy codes</button>
          </div>
        <?php endif; ?>
        <?php if (TwoFactor::enabled($user)): ?>
          <p class="small text-body-secondary">Signing in needs your password and a code from your authenticator app. <?= TwoFactor::backupLeft($user) ?> backup codes left.</p>
          <form method="post" class="row g-2 align-items-end mb-3">
            <?= csrf_field() ?><input type="hidden" name="action" value="2fa_backup">
            <div class="col-7"><label class="form-label small">Current code</label><input name="code" class="form-control form-control-sm mono" required autocomplete="one-time-code" placeholder="123456"></div>
            <div class="col-5"><button class="btn btn-sm btn-outline-secondary w-100">New backup codes</button></div>
          </form>
          <form method="post" class="row g-2 align-items-end">
            <?= csrf_field() ?><input type="hidden" name="action" value="2fa_disable">
            <div class="col-6"><label class="form-label small">Password</label><input type="password" name="current" class="form-control form-control-sm" required autocomplete="current-password"></div>
            <div class="col-6"><label class="form-label small">Code</label><input name="code" class="form-control form-control-sm mono" required autocomplete="one-time-code" placeholder="123456"></div>
            <div class="col-12"><button class="btn btn-sm btn-outline-danger" data-confirm="Turn off two-factor authentication?">Turn off</button></div>
          </form>
        <?php elseif ($setupSecret !== ''): ?>
          <ol class="small ps-3 mb-3">
            <li>Scan this QR code with Google Authenticator, Authy, 1Password or any authenticator app.</li>
            <li>Enter the 6-digit code it shows.</li>
          </ol>
          <div class="d-flex gap-3 align-items-center flex-wrap mb-3">
            <div class="wl-qr sm" id="totp-qr" data-qr="<?= e(TwoFactor::uri($setupSecret, $user->email)) ?>"></div>
            <div class="small min-w-0"><span class="text-body-secondary">Can't scan? Enter this key:</span><div class="mono text-break mt-1"><?= e(trim(chunk_split($setupSecret, 4, ' '))) ?></div></div>
          </div>
          <form method="post" class="d-flex gap-2">
            <?= csrf_field() ?><input type="hidden" name="action" value="2fa_enable">
            <input name="code" class="form-control mono" required autofocus autocomplete="one-time-code" inputmode="numeric" maxlength="7" placeholder="123456">
            <button class="btn btn-primary text-nowrap">Turn on</button>
          </form>
          <form method="post" class="mt-2"><?= csrf_field() ?><input type="hidden" name="action" value="2fa_cancel"><button class="btn btn-link btn-sm p-0">Cancel</button></form>
          <?php View::$foot .= '<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script><script>(function(){var q=document.getElementById("totp-qr");if(q&&window.QRCode){new QRCode(q,{text:q.getAttribute("data-qr"),width:144,height:144,correctLevel:QRCode.CorrectLevel.M});}})();</script>'; ?>
        <?php else: ?>
          <p class="small text-body-secondary">Protect your balance: even with your password, nobody can sign in without the code from your phone.</p>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="2fa_start"><button class="btn btn-primary btn-sm"><i class="bi bi-shield-lock"></i> Set up two-factor</button></form>
        <?php endif; ?>
      </div>
    </div>
    <div class="wl-card mt-3">
      <div class="card-header">Account</div>
      <div class="p-3 small">
        <div class="d-flex justify-content-between"><span class="text-body-secondary">Account id</span><span class="mono"><?= e($user->public_id) ?></span></div>
        <div class="d-flex justify-content-between mt-1"><span class="text-body-secondary">Member since</span><span><?= e(fmt_dt($user->created_at)) ?></span></div>
      </div>
    </div>
  </div>
</div>
