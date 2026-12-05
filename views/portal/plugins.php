<p class="text-body-secondary">Ready-made integrations for <?= e($names['{{BRAND}}']) ?>. Each download is already set up for this site — install it, paste your API key from <a href="<?= e(url('/portal/developers')) ?>">Developers</a>, done. Try it with your test key first.</p>
<div class="row g-3">
  <?php foreach (PluginBuilder::PLUGINS as $k => [$name, $desc, $icon]): ?>
    <div class="col-md-6 col-xl-4">
      <div class="wl-feature h-100 d-flex flex-column">
        <span class="wl-tile"><i class="bi <?= e($icon) ?>"></i></span>
        <h3><?= e($name) ?></h3>
        <p class="flex-grow-1"><?= e($desc) ?></p>
        <a class="btn btn-primary mt-3" href="<?= e(url('/portal/plugins/' . $k)) ?>"><i class="bi bi-download"></i> Download <?= e(PluginBuilder::fileName($k)) ?></a>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<div class="wl-card mt-4">
  <div class="card-header">Setting up</div>
  <div class="p-3 small">
    <ol class="mb-0 ps-3">
      <li class="mb-2"><strong class="text-body">WooCommerce:</strong> Plugins → Add New → Upload the zip → Activate → WooCommerce → Settings → Payments → <?= e($names['{{BRAND}}']) ?> → paste your API key.</li>
      <li class="mb-2"><strong class="text-body">WHMCS:</strong> unzip into your WHMCS root (the <code>modules</code> folder merges) → Setup → Payments → Payment Gateways → activate <?= e($names['{{BRAND}}']) ?> → paste your API key.</li>
      <li><strong class="text-body">PHP:</strong> copy <code><?= e($names['{{CLASS}}']) ?>Client.php</code> into your project and follow <code>example.php</code>.</li>
    </ol>
    <p class="mt-3 mb-0 text-body-secondary">The webhook URL is sent with every payment automatically — nothing to configure here. Webhooks are signed with your API key.</p>
  </div>
</div>
