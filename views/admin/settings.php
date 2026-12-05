<?php $tabs = ['branding' => 'Branding', 'appearance' => 'Appearance', 'features' => 'Features', 'fees' => 'Fees & limits', 'smtp' => 'Email (SMTP)', 'cryptopayr' => 'CryptoPayr & cron']; ?>
<ul class="nav nav-pills mb-3 small">
  <?php foreach ($tabs as $k => $l): ?><li class="nav-item"><a class="nav-link<?= $tab === $k ? ' active' : '' ?>" href="?tab=<?= $k ?>"><?= $l ?></a></li><?php endforeach; ?>
</ul>

<?php if ($tab === 'branding'): ?>
<div class="wl-card"><div class="p-4">
  <form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?><input type="hidden" name="action" value="branding">
    <div class="row g-3">
      <div class="col-md-6"><label class="form-label">Site title</label><input name="site_title" class="form-control" required value="<?= e($s['site_title']) ?>"></div>
      <div class="col-md-6"><label class="form-label">Public URL</label><input name="site_url" class="form-control" placeholder="https://pay.yourdomain.com" value="<?= e($s['site_url']) ?>"><div class="form-text">Used in emails, checkout links and the CryptoPayr webhook URL. Leave empty to auto-detect.</div></div>
      <div class="col-12"><label class="form-label">Tagline (homepage headline)</label><input name="site_tagline" class="form-control" value="<?= e($s['site_tagline']) ?>"></div>
      <div class="col-md-6"><label class="form-label">Support email</label><input type="email" name="support_email" class="form-control" value="<?= e($s['support_email']) ?>"></div>
      <div class="col-md-6"><label class="form-label">Logo</label><input type="file" name="logo" class="form-control" accept="image/*"><?php if ($s['logo_path'] !== ''): ?><div class="mt-2 d-flex align-items-center gap-2"><img src="<?= e(brand_url((string) $s['logo_path'])) ?>" style="height:32px"><label class="small"><input type="checkbox" name="remove_logo" value="1"> remove</label></div><?php endif; ?></div>
      <div class="col-md-6"><label class="form-label">Favicon</label><input type="file" name="favicon" class="form-control" accept="image/*,.ico"><?php if ($s['favicon_path'] !== ''): ?><div class="mt-2 d-flex align-items-center gap-2"><img src="<?= e(brand_url((string) $s['favicon_path'])) ?>" style="height:20px"><label class="small"><input type="checkbox" name="remove_favicon" value="1"> remove</label></div><?php endif; ?></div>
      <div class="col-md-6"><label class="form-label">Terms URL</label><input type="url" name="terms_url" class="form-control" value="<?= e($s['terms_url']) ?>"></div>
      <div class="col-md-6"><label class="form-label">Privacy URL</label><input type="url" name="privacy_url" class="form-control" value="<?= e($s['privacy_url']) ?>"></div>
      <div class="col-12"><label class="form-label">Footer text</label><input name="footer_text" class="form-control" value="<?= e($s['footer_text']) ?>" placeholder="Company name, registration, address…"></div>
      <div class="col-12"><label class="form-label">Homepage intro (basic HTML allowed)</label><textarea name="welcome_html" class="form-control" rows="3"><?= e($s['welcome_html']) ?></textarea></div>
    </div>
    <p class="form-text mt-3 mb-0">Colours, fonts and layout live under <a href="?tab=appearance">Appearance</a>.</p>
    <button class="btn btn-primary mt-3">Save branding</button>
  </form>
</div></div>

<?php elseif ($tab === 'appearance'): ?>
<?php include __DIR__ . '/_appearance.php'; ?>

<?php elseif ($tab === 'features'): ?>
<form method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="features">
  <div class="row g-3">
    <div class="col-lg-7">
      <div class="wl-card h-100">
        <div class="card-header">Merchant tools</div>
        <div class="p-4">
          <p class="small text-body-secondary">Everything here is on by default. Switch a tool off and it disappears from the merchant portal, its public pages stop answering, and its API endpoints refuse.</p>
          <?php foreach ([
              'links'         => ['Payment links', 'Reusable pay pages with a fixed or open amount — share on social, in chat or on a website.'],
              'donations'     => ['Donation pages', 'A public page with suggested amounts and an optional message.'],
              'invoices'      => ['Invoices', 'Itemised invoices with a hosted invoice page, emailed to the customer.'],
              'subscriptions' => ['Subscriptions', 'Recurring plans: an invoice is raised and emailed every billing period.'],
              'pos'           => ['Point of sale', 'A tablet-friendly till: type an amount, the customer scans a QR code.'],
              'test_mode'     => ['Test mode', 'wl_test_ API keys with simulated payments and webhooks, so merchants can integrate without real money.'],
              'plugins'       => ['Shop plugins', 'Merchants download WooCommerce / WHMCS / PHP plugins already branded and pointed at this site.'],
          ] as $k => [$label, $hint]): ?>
            <div class="form-check form-switch mb-3">
              <input class="form-check-input" type="checkbox" role="switch" name="feature_<?= $k ?>" id="f-<?= $k ?>" value="1" <?= Settings::bool('feature_' . $k) ? 'checked' : '' ?>>
              <label class="form-check-label" for="f-<?= $k ?>"><strong class="text-body"><?= e($label) ?></strong><br><span class="small text-body-secondary"><?= e($hint) ?></span></label>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <div class="col-lg-5">
      <div class="wl-card mb-3">
        <div class="card-header">Security</div>
        <div class="p-4">
          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" name="require_admin_2fa" id="f-2fa" value="1" <?= Settings::bool('require_admin_2fa') ? 'checked' : '' ?>>
            <label class="form-check-label" for="f-2fa"><strong class="text-body">Require two-factor for admins</strong><br><span class="small text-body-secondary">Admins without it are sent to set it up before the admin panel opens. Merchants can turn it on in their settings.</span></label>
          </div>
        </div>
      </div>
      <div class="wl-card mb-3">
        <div class="card-header">Checkout language</div>
        <div class="p-4">
          <select name="default_lang" class="form-select">
            <option value="auto" <?= setting('default_lang', 'auto') === 'auto' ? 'selected' : '' ?>>Automatic — the buyer's browser language</option>
            <?php foreach (Lang::LANGS as $code => $name): ?><option value="<?= e($code) ?>" <?= setting('default_lang') === $code ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
          </select>
          <div class="form-text">Checkout, payment links, donation and invoice pages. Buyers can still switch language at the bottom of the page.</div>
        </div>
      </div>
      <div class="wl-card">
        <div class="card-header">Updates</div>
        <div class="p-4">
          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" name="update_check" id="f-upd" value="1" <?= Settings::bool('update_check') ? 'checked' : '' ?>>
            <label class="form-check-label" for="f-upd"><strong class="text-body">Tell me when an update is available</strong><br><span class="small text-body-secondary">The cron checks once a day. Nothing is installed automatically. Running <?= e(WL_VERSION) ?>.</span></label>
          </div>
          <?php $__l = Updater::latest(); ?>
          <div class="small text-body-secondary mt-2"><?= $__l ? 'Latest known release: ' . e($__l['version']) . ($__l['released'] ? ' (' . e($__l['released']) . ')' : '') : 'Not checked yet.' ?></div>
          <button class="btn btn-sm btn-outline-secondary mt-2" form="upd-now">Check now</button>
        </div>
      </div>
    </div>
  </div>
  <button class="btn btn-primary mt-3">Save features</button>
</form>
<form method="post" id="upd-now"><?= csrf_field() ?><input type="hidden" name="action" value="update_now"></form>

<?php elseif ($tab === 'fees'): ?>
<div class="wl-card"><div class="p-4">
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="fees">
    <div class="alert alert-light border small">CryptoPayr currently charges your account <strong><?= e($s['upstream_fee_percent']) ?>% + $<?= e($s['upstream_fixed_fee']) ?></strong> per payment and 2% per payout. The markups below are added on top and are what you keep. Merchants see one combined fee.</div>
    <h6>Payments</h6>
    <div class="row g-3">
      <div class="col-md-4"><label class="form-label">Your markup %</label><input type="number" step="0.001" min="0" max="50" name="fee_percent" class="form-control" value="<?= e($s['fee_percent']) ?>"><div class="form-text">Merchants pay <?= e(rtrim(rtrim(number_format((float) $s['upstream_fee_percent'] + (float) $s['fee_percent'], 3), '0'), '.')) ?>% in total.</div></div>
      <div class="col-md-4"><label class="form-label">Your fixed fee $</label><input type="number" step="0.01" min="0" name="fee_fixed" class="form-control" value="<?= e($s['fee_fixed']) ?>"></div>
      <div class="col-md-4"><label class="form-label">Default currency</label><input name="default_currency" class="form-control" maxlength="3" value="<?= e($s['default_currency']) ?>"></div>
      <div class="col-md-6"><label class="form-label">Minimum payment (USD)</label><input type="number" step="0.01" min="0.01" name="min_payment_usd" class="form-control" value="<?= e($s['min_payment_usd']) ?>"></div>
      <div class="col-md-6"><label class="form-label">Maximum payment (USD, 0 = none)</label><input type="number" step="0.01" min="0" name="max_payment_usd" class="form-control" value="<?= e($s['max_payment_usd']) ?>"></div>
    </div>
    <h6 class="mt-4">Payouts</h6>
    <div class="row g-3">
      <div class="col-md-6"><label class="form-label">Your payout markup %</label><input type="number" step="0.001" min="0" max="50" name="payout_fee_percent" class="form-control" value="<?= e($s['payout_fee_percent']) ?>"></div>
      <div class="col-md-6"><label class="form-label">Minimum payout (USD)</label><input type="number" step="0.01" min="1" name="min_payout_usd" class="form-control" value="<?= e($s['min_payout_usd']) ?>"></div>
    </div>
    <h6 class="mt-4">Accounts</h6>
    <div class="form-check"><input class="form-check-input" type="checkbox" name="registration_open" id="ro" value="1" <?= $s['registration_open'] === '1' ? 'checked' : '' ?>><label class="form-check-label" for="ro">Open registration (anyone can create a merchant account)</label></div>
    <div class="form-check"><input class="form-check-input" type="checkbox" name="require_email_verify" id="rev" value="1" <?= $s['require_email_verify'] === '1' ? 'checked' : '' ?>><label class="form-check-label" for="rev">Require email confirmation before the portal can be used (needs SMTP)</label></div>
    <button class="btn btn-primary mt-4">Save</button>
  </form>
</div></div>

<?php elseif ($tab === 'smtp'): ?>
<div class="wl-card"><div class="p-4">
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="smtp">
    <p class="small text-body-secondary">Leave the host empty to fall back to PHP's <code>mail()</code>.</p>
    <div class="row g-3">
      <div class="col-md-6"><label class="form-label">SMTP host</label><input name="smtp_host" class="form-control" value="<?= e($s['smtp_host']) ?>" placeholder="smtp.mailgun.org"></div>
      <div class="col-md-3"><label class="form-label">Port</label><input type="number" name="smtp_port" class="form-control" value="<?= e($s['smtp_port']) ?>"></div>
      <div class="col-md-3"><label class="form-label">Encryption</label><select name="smtp_encryption" class="form-select"><?php foreach (['tls' => 'STARTTLS', 'ssl' => 'SSL/TLS', 'none' => 'None'] as $k => $l): ?><option value="<?= $k ?>" <?= $s['smtp_encryption'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6"><label class="form-label">Username</label><input name="smtp_user" class="form-control" value="<?= e($s['smtp_user']) ?>" autocomplete="off"></div>
      <div class="col-md-6"><label class="form-label">Password</label><input type="password" name="smtp_pass" class="form-control" placeholder="<?= $s['smtp_pass'] !== '' ? '•••••••• (unchanged)' : '' ?>" autocomplete="new-password"></div>
      <div class="col-md-6"><label class="form-label">From address</label><input type="email" name="smtp_from" class="form-control" value="<?= e($s['smtp_from']) ?>"></div>
      <div class="col-md-6"><label class="form-label">From name</label><input name="smtp_from_name" class="form-control" value="<?= e($s['smtp_from_name']) ?>"></div>
      <div class="col-md-6"><label class="form-label">Send a test to</label><input type="email" name="test_to" class="form-control" placeholder="you@example.com"></div>
    </div>
    <button class="btn btn-primary mt-4">Save (and send test)</button>
  </form>
</div></div>

<?php else: ?>
<div class="row g-3">
  <div class="col-lg-6">
    <div class="wl-card h-100">
      <div class="card-header">CryptoPayr account</div>
      <div class="p-3 small">
        <?php if ($account['ok']): ?>
          <dl class="row mb-2">
            <dt class="col-5">Account</dt><dd class="col-7"><?= e($account['data']['email'] ?? '') ?> <span class="mono text-body-secondary"><?= e($account['data']['account_id'] ?? '') ?></span></dd>
            <dt class="col-5">Fee schedule</dt><dd class="col-7"><?= e((string) ($account['data']['fee_percent'] ?? '')) ?>% + $<?= e((string) ($account['data']['fixed_fee'] ?? '')) ?></dd>
            <dt class="col-5">Settlement</dt><dd class="col-7"><?= e($account['data']['settlement_mode'] ?? '') ?></dd>
            <dt class="col-5">Balance</dt><dd class="col-7"><?= $balance['ok'] ? e(money((float) ($balance['data']['available'] ?? 0))) . ' available · ' . e(money((float) ($balance['data']['pending'] ?? 0))) . ' pending' : '—' ?></dd>
            <dt class="col-5">Withdrawal key</dt><dd class="col-7"><?= CryptoPayr::withdrawalKey() !== '' ? '<span class="badge text-bg-success">set</span>' : '<span class="badge text-bg-danger">missing — payouts disabled</span>' ?></dd>
            <dt class="col-5">Coins available</dt><dd class="col-7"><?= (int) $nCoins ?></dd>
          </dl>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="sync_upstream"><button class="btn btn-sm btn-outline-primary">Re-sync fees &amp; coin list</button></form>
        <?php else: ?>
          <div class="alert alert-danger mb-2">Cannot reach CryptoPayr: <?= e($account['error']) ?></div>
          <p class="mb-0">Keys live in <code>config.php</code> (<code>CP_API_KEY</code> / <code>CP_WITHDRAWAL_KEY</code>). Edit the file on the server to change them.</p>
        <?php endif; ?>
        <hr>
        <p class="mb-1"><strong>Webhook URL</strong> (attached to every payment automatically):</p>
        <code class="text-break"><?= e(CryptoPayr::webhookUrl()) ?></code>
        <p class="mb-0 mt-2 text-body-secondary">The settlement mode of the CryptoPayr account must be <strong>convert</strong> (USD). Merchant balances here are USD.</p>
      </div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="wl-card h-100">
      <div class="card-header d-flex justify-content-between">Cron <span class="badge text-bg-<?= $cronOk ? 'success' : 'danger' ?>"><?= $cronOk ? 'running' : 'not running' ?></span></div>
      <div class="p-3 small">
        <p>Call this URL every <strong>1–5 minutes</strong>. It reconciles open payments, confirms payouts, retries merchant webhooks and refreshes the coin list.</p>
        <div class="input-group input-group-sm mb-2"><input class="form-control mono" readonly id="cronurl" value="<?= e(abs_url('/cron?key=' . $cronKey)) ?>"><button class="btn btn-outline-secondary" data-copy="#cronurl" type="button"><i class="bi bi-clipboard"></i></button></div>
        <p class="mb-1">Example crontab line:</p>
        <pre class="bg-body-tertiary p-2 rounded mono mb-2">*/2 * * * * curl -fsS "<?= e(abs_url('/cron?key=' . $cronKey)) ?>" >/dev/null 2>&1</pre>
        <p class="mb-1">Or from the shell on the same server:</p>
        <pre class="bg-body-tertiary p-2 rounded mono mb-0">*/2 * * * * php <?= e(WL_ROOT) ?>/cron.php</pre>
        <p class="mt-2 mb-0 text-body-secondary">Last run: <?= (int) Settings::get('cron_last_run') ? e(time_ago(gmdate('Y-m-d H:i:s', (int) Settings::get('cron_last_run')))) : 'never' ?>. The key is <code>CRON_KEY</code> in config.php.</p>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>
