<?php
/**
 * Admin → Settings → Appearance. Colour preset + style knobs, previewed live on
 * this page (assets/js/app.js swaps the <html> data-wl-* attributes and brand
 * tokens as you click), saved as ordinary settings rows.
 */
$curPreset = Theme::preset();
$custom = Theme::customColor();
$hints = [
    'ui_font'     => 'Heading and body typefaces used across the whole site.',
    'ui_radius'   => 'Sharp for a technical feel, Round for a softer consumer look.',
    'ui_surface'  => 'How cards and panels sit on the page.',
    'ui_backdrop' => 'The decoration behind the top of every page.',
    'ui_buttons'  => 'Main call-to-action style. Gradient uses the preset’s second colour.',
    'ui_sidebar'  => 'Merchant portal and admin navigation.',
    'ui_header'   => 'Top bar of the public homepage and docs.',
    'ui_hero'     => 'First section of the homepage.',
    'ui_checkout' => 'The payment page your merchants’ customers see.',
    'ui_density'  => 'Compact fits more rows on dashboards and tables.',
];
?>
<div class="row g-3">
  <div class="col-xl-7">
    <form method="post" id="wl-appearance" data-theme-config="<?= e(json_encode(Theme::previewConfig($custom), JSON_UNESCAPED_SLASHES)) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="appearance">

      <div class="wl-card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
          <span>Colour preset</span>
          <button type="button" class="btn btn-sm btn-outline-primary" data-wl-shuffle><i class="bi bi-shuffle"></i> Shuffle look</button>
        </div>
        <div class="p-4">
          <div class="wl-presets">
            <?php foreach (Theme::PRESETS as $k => $p): $sw = Theme::swatch($k, $custom); ?>
              <label class="wl-preset">
                <input type="radio" name="theme_preset" value="<?= e($k) ?>" <?= $curPreset === $k ? 'checked' : '' ?> data-wl-knob="preset">
                <span class="wl-preset-card">
                  <?php if ($k === 'custom'): ?>
                    <span class="wl-preset-sw custom"></span>
                  <?php else: ?>
                    <span class="wl-preset-sw"><i style="background:<?= e($sw['brand']) ?>"></i><i style="background:<?= e($sw['accent']) ?>"></i><i style="background:<?= e($sw['bg']) ?>"></i></span>
                  <?php endif; ?>
                  <strong><?= e($p['label']) ?></strong>
                </span>
              </label>
            <?php endforeach; ?>
          </div>
          <div class="row g-3 mt-1">
            <div class="col-md-6">
              <label class="form-label">Custom colour</label>
              <input type="color" name="brand_color" class="form-control form-control-color w-100" value="<?= e($custom) ?>" data-wl-custom-color>
              <div class="form-text">Used when <em>Custom colour</em> is selected. Emails use the active preset colour.</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Default mode</label>
              <select name="default_theme" class="form-select">
                <option value="light" <?= $s['default_theme'] === 'light' ? 'selected' : '' ?>>Light</option>
                <option value="dark" <?= $s['default_theme'] === 'dark' ? 'selected' : '' ?>>Dark</option>
              </select>
              <div class="form-text">Visitors can still flip it with the sun/moon button.</div>
            </div>
          </div>
        </div>
      </div>

      <div class="wl-card">
        <div class="card-header">Style</div>
        <div class="px-4 py-2">
          <?php foreach (Theme::KNOBS as $key => [$label, $opts]): $cur = Theme::knob($key); ?>
            <div class="wl-knob">
              <label class="form-label d-block"><?= e($label) ?></label>
              <div class="btn-group btn-group-sm" role="group" aria-label="<?= e($label) ?>">
                <?php foreach ($opts as $v => $vl): $id = 'k-' . $key . '-' . $v; ?>
                  <input type="radio" class="btn-check" name="<?= e($key) ?>" id="<?= e($id) ?>" value="<?= e($v) ?>" <?= $cur === $v ? 'checked' : '' ?> data-wl-knob="<?= e(substr($key, 3)) ?>">
                  <label class="btn btn-outline-secondary" for="<?= e($id) ?>"><?= e($vl) ?></label>
                <?php endforeach; ?>
              </div>
              <div class="form-text"><?= e($hints[$key] ?? '') ?></div>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="px-4 pb-4 pt-2 d-flex gap-2 flex-wrap">
          <button class="btn btn-primary"><i class="bi bi-check-lg"></i> Save appearance</button>
          <button type="button" class="btn btn-outline-secondary" data-wl-shuffle><i class="bi bi-shuffle"></i> Shuffle</button>
          <button type="reset" class="btn btn-link" data-wl-revert>Revert</button>
        </div>
      </div>
    </form>
  </div>

  <div class="col-12 order-xl-last">
    <form method="post" class="wl-card">
      <?= csrf_field() ?><input type="hidden" name="action" value="custom_code">
      <div class="card-header">Custom code</div>
      <div class="p-4">
        <p class="small text-body-secondary">For anything the options above don't cover: your own CSS, a chat widget, an analytics tag. It is added to <strong>every page, including the checkout</strong> — only paste code you trust.</p>
        <div class="row g-3">
          <div class="col-lg-6"><label class="form-label">Custom CSS</label><textarea name="custom_css" class="form-control mono" rows="8" spellcheck="false" placeholder=".wl-cx-amount strong { letter-spacing: 0; }"><?= e($s['custom_css']) ?></textarea></div>
          <div class="col-lg-6">
            <label class="form-label">HTML in &lt;head&gt;</label><textarea name="custom_head_html" class="form-control mono" rows="3" spellcheck="false" placeholder="<!-- analytics tag -->"><?= e($s['custom_head_html']) ?></textarea>
            <label class="form-label mt-3">HTML before &lt;/body&gt;</label><textarea name="custom_footer_html" class="form-control mono" rows="3" spellcheck="false" placeholder="<!-- chat widget -->"><?= e($s['custom_footer_html']) ?></textarea>
          </div>
        </div>
        <button class="btn btn-primary mt-3">Save custom code</button>
      </div>
    </form>
  </div>
  <div class="col-xl-5">
    <div class="wl-preview-sticky">
      <div class="wl-card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center">Live preview <span class="badge text-bg-primary">updates as you click</span></div>
        <div class="p-3">
          <div class="row g-2 mb-3">
            <div class="col-6"><div class="wl-stat accent"><span class="wl-tile"><i class="bi bi-wallet2"></i></span><span class="label">Balance</span><span class="value">$4,280.50</span><small>after fees</small></div></div>
            <div class="col-6"><div class="wl-stat"><span class="wl-tile"><i class="bi bi-receipt"></i></span><span class="label">Payments</span><span class="value">128</span><small>last 30 days</small></div></div>
          </div>
          <div class="wl-preview-row mb-3">
            <button type="button" class="btn btn-primary btn-sm">Primary</button>
            <button type="button" class="btn btn-outline-primary btn-sm">Outline</button>
            <button type="button" class="btn btn-outline-secondary btn-sm">Neutral</button>
          </div>
          <div class="wl-preview-row mb-3">
            <?= status_badge('COMPLETED') ?> <?= status_badge('PENDING') ?> <?= status_badge('EXPIRED') ?>
          </div>
          <input class="form-control form-control-sm" placeholder="Input field" aria-label="Sample input">
        </div>
      </div>

      <div class="card wl-checkout">
        <div class="card-body">
          <div class="wl-cx-head">
            <div class="min-w-0"><div class="wl-cx-to">Pay to</div><div class="wl-cx-merchant">Northwind Store</div><div class="wl-cx-meta">Order #1042</div></div>
            <div class="wl-cx-amount"><strong>49.00</strong><span>USD</span></div>
          </div>
          <div class="wl-cx-sep"></div>
          <div class="wl-cx-steps"><span class="on"><i>1</i> Coin</span><span class="line"></span><span><i>2</i> Pay</span></div>
          <div class="wl-coin-grid" style="max-height:none">
            <?php foreach (['BTC' => 'Bitcoin', 'ETH' => 'Ethereum', 'USDT' => 'Tether'] as $t => $n): ?>
              <div class="wl-coin-btn<?= $t === 'BTC' ? ' active' : '' ?>"><?= coin_icon($t) ?><span class="t"><?= $t ?></span><span class="n"><?= $n ?></span></div>
            <?php endforeach; ?>
          </div>
          <button type="button" class="btn btn-primary w-100 mt-3" tabindex="-1">Continue with BTC <i class="bi bi-arrow-right"></i></button>
        </div>
      </div>
      <p class="form-text mt-2 mb-0">Header and hero styles show on the <a href="<?= e(url('/')) ?>" target="_blank" rel="noopener">homepage</a> once saved.</p>
    </div>
  </div>
</div>
