<?php
$regOpen = Settings::bool('registration_open');
$tagline = (string) setting('site_tagline', 'Accept crypto payments. Get paid in minutes.');
// "Accept crypto payments. Get paid in minutes." → second sentence in the brand colour.
$tagParts = preg_split('/(?<=\.)\s+/', trim($tagline), 2);
$coinCount = $ncoins > 0 ? $ncoins : 80;
$netCount = ($nnets ?? 0) > 0 ? $nnets : 20;
$demo = $coins ? array_slice(array_column($coins, 'ticker'), 0, 6) : ['BTC', 'ETH', 'USDT', 'USDC', 'BNB', 'SOL'];
$strip = $coins ?: array_map(fn($t) => ['ticker' => $t, 'name' => ['BTC' => 'Bitcoin', 'ETH' => 'Ethereum', 'USDT' => 'Tether', 'USDC' => 'USD Coin', 'BNB' => 'BNB', 'SOL' => 'Solana', 'TRX' => 'TRON', 'LTC' => 'Litecoin'][$t]], ['BTC', 'ETH', 'USDT', 'USDC', 'BNB', 'SOL', 'TRX', 'LTC']);
$api = abs_url('/api/v1');
$host = parse_url(abs_url('/'), PHP_URL_HOST) ?: 'pay.example.com';
?>
<!-- Hero -->
<section class="wl-section wl-hero" style="padding-top:72px">
  <div class="container">
    <div class="row align-items-center g-4 g-lg-5">
      <div class="col-lg-6">
        <span class="wl-eyebrow"><span class="wl-pulse"></span> <?= (int) $coinCount ?>+ cryptocurrencies · one USD balance</span>
        <h1 class="wl-h-hero"><?= e($tagParts[0]) ?><?php if (isset($tagParts[1])): ?> <em><?= e($tagParts[1]) ?></em><?php endif; ?></h1>
        <p class="wl-lead">Hosted checkout, a clean REST API and on-demand payouts. Your customers pay in Bitcoin, Ethereum, USDT<?= $coinCount > 3 ? ' and ' . (int) ($coinCount - 3) . '+ more' : '' ?> — you see one simple USD balance.</p>
        <div class="wl-hero-actions">
          <?php if ($regOpen): ?><a href="<?= e(url('/register')) ?>" class="btn btn-primary btn-lg">Create free account <i class="bi bi-arrow-right"></i></a><?php endif; ?>
          <a href="<?= e(url('/docs')) ?>" class="btn btn-outline-secondary btn-lg"><i class="bi bi-code-slash"></i> Read the API docs</a>
        </div>
        <div class="wl-trust">
          <span><i class="bi bi-check-circle-fill"></i> No chargebacks</span>
          <span><i class="bi bi-check-circle-fill"></i> Settles to USD</span>
          <span><i class="bi bi-check-circle-fill"></i> Signed webhooks</span>
        </div>
        <?php if (setting('welcome_html') !== ''): ?><div class="wl-welcome"><?= strip_tags((string) setting('welcome_html'), '<p><a><strong><em><ul><ol><li><br><b><i>') ?></div><?php endif; ?>
      </div>
      <div class="col-lg-6">
        <div class="wl-mock-wrap">
          <div class="wl-mock">
            <div class="wl-mock-bar">
              <div class="wl-mock-dots"><i></i><i></i><i></i></div>
              <span class="wl-mock-url"><i class="bi bi-lock-fill"></i> <?= e($host) ?>/checkout</span>
            </div>
            <div class="wl-cx-head">
              <div><div class="wl-cx-to">Pay to</div><div class="wl-cx-merchant">Northwind Store</div><div class="wl-cx-meta">Order #1042</div></div>
              <div class="wl-cx-amount"><strong>49.00</strong><span>USD</span></div>
            </div>
            <div class="wl-mock-coins">
              <?php foreach ($demo as $i => $t): ?>
                <div class="<?= $i === 0 ? 'sel' : '' ?>"><?= coin_icon($t, 'sm') ?><?= e($t) ?></div>
              <?php endforeach; ?>
            </div>
            <button class="btn btn-primary w-100 mt-3" disabled tabindex="-1">Continue with <?= e($demo[0]) ?> <i class="bi bi-arrow-right"></i></button>
          </div>
          <div class="wl-mock-toast" aria-hidden="true">
            <span class="wl-tile sm"><i class="bi bi-check-lg"></i></span>
            <div><strong>Payment received · +$49.00</strong><span>Balance credited · webhook sent</span></div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Coins + stats -->
<section class="wl-section tight pt-0">
  <div class="container">
    <div class="wl-coinstrip mb-5">
      <?php foreach (array_slice($strip, 0, 8) as $c): ?>
        <span class="wl-coinchip"><?= coin_icon($c['ticker'], 'sm') ?><?= e($c['ticker']) ?> <span class="n"><?= e($c['name']) ?></span></span>
      <?php endforeach; ?>
      <?php if ($coinCount > 8): ?><a class="wl-coinchip" href="<?= e(url('/')) ?>#coins"><span class="n">+<?= (int) ($coinCount - 8) ?> more — see all</span></a><?php endif; ?>
    </div>
    <div class="wl-stats-band">
      <div><strong><?= (int) $coinCount ?>+</strong><span>Cryptocurrencies accepted</span></div>
      <div><strong><?= (int) $netCount ?>+</strong><span>Blockchain networks</span></div>
      <div><strong>0</strong><span>Chargebacks, ever</span></div>
      <div><strong>24/7</strong><span>Settlement &amp; payouts</span></div>
    </div>
  </div>
</section>

<!-- Features -->
<section class="wl-section alt" id="features">
  <div class="container">
    <div class="wl-sec-head">
      <span class="wl-kicker">Everything you need</span>
      <h2 class="wl-h-sec">One gateway. Every coin. Zero chargebacks.</h2>
      <p class="wl-lead">From a single payment link to a full API integration — built for stores, SaaS and marketplaces that want to get paid in crypto without holding it.</p>
    </div>
    <div class="row g-4">
      <?php foreach ([
        ['bi-cart-check', 'Hosted checkout', 'Send a link or redirect from your store. Customers pick a coin, scan a QR and pay. Confirmation is automatic.'],
        ['bi-code-slash', 'Simple REST API', 'Create payments, read balances and request payouts with one API key. Signed webhooks tell you the moment money lands.'],
        ['bi-send-check', 'Payouts on demand', 'Withdraw your balance to any supported coin and network whenever you like — from the dashboard or the API.'],
        ['bi-coin', $coinCount . '+ cryptocurrencies', 'Bitcoin, Ethereum, USDT, USDC, BNB, Solana, TRON, Litecoin and many more across every major network.'],
        ['bi-shield-check', 'No chargebacks', 'Crypto payments are final. Once confirmed on-chain the money is yours — no disputes, no reversals.'],
        ['bi-graph-up-arrow', 'Clear reporting', 'Every payment, fee and payout in one ledger with CSV export your accountant will actually like.'],
      ] as [$ic, $t, $d]): ?>
      <div class="col-md-6 col-lg-4">
        <div class="wl-feature">
          <span class="wl-tile"><i class="bi <?= $ic ?>"></i></span>
          <h3><?= e($t) ?></h3>
          <p><?= e($d) ?></p>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- How it works -->
<!-- Every supported coin -->
<?php if (!empty($allCoins)): $payable = $payable ?? []; ?>
<section class="wl-section" id="coins">
  <div class="container">
    <div class="wl-sec-head">
      <span class="wl-kicker">Supported cryptocurrencies</span>
      <h2 class="wl-h-sec">Every coin. Every network.</h2>
      <p class="wl-lead">Your customers can pay with any of these <?= count($allCoins) ?> cryptocurrencies across <?= (int) $netCount ?> blockchain networks — the list stays current automatically as new coins are added.</p>
    </div>
    <div class="wl-coinlist">
      <?php foreach ($allCoins as $c): $nets = array_values(array_filter(array_map(fn($n) => (string) ($n['label'] ?? $n['network'] ?? ''), $c['networks'] ?? []))); ?>
        <div class="wl-coinitem">
          <?= coin_icon($c['ticker']) ?>
          <div class="min-w-0">
            <strong><?= e($c['ticker']) ?></strong><?php if (strcasecmp((string) $c['ticker'], (string) $c['name']) !== 0): ?> <span class="nm"><?= e($c['name']) ?></span><?php endif; ?>
            <small title="<?= e(implode(', ', $nets)) ?>"><?= e(implode(' · ', array_slice($nets, 0, 3))) ?><?= count($nets) > 3 ? ' +' . (count($nets) - 3) : '' ?></small>
          </div>
          <?php if ($payable && !in_array($c['ticker'], $payable, true)): ?><span class="wl-coin-tag" title="Accepted at checkout; payouts in this coin are not available right now">pay-in</span><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="wl-section" id="how">
  <div class="container">
    <div class="wl-sec-head">
      <span class="wl-kicker">How it works</span>
      <h2 class="wl-h-sec">Live in three steps</h2>
      <p class="wl-lead">No paperwork marathon, no plugin maze. Sign up, create a payment, get paid.</p>
    </div>
    <div class="wl-steps">
      <?php foreach ([['1', 'Create an account', 'Sign up, confirm your email and grab your API key from the dashboard.'], ['2', 'Create a payment', 'From the dashboard or the API. Share the checkout link or redirect your customer.'], ['3', 'Get paid', 'The customer pays in crypto. Your USD balance is credited and your webhook fires.']] as [$n, $t, $d]): ?>
      <div class="wl-stepcard"><div class="wl-step"><?= $n ?></div><h3><?= e($t) ?></h3><p><?= e($d) ?></p></div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- Developers -->
<section class="wl-section alt" id="developers">
  <div class="container">
    <div class="row align-items-center g-4 g-lg-5">
      <div class="col-lg-5">
        <span class="wl-kicker">For developers</span>
        <h2 class="wl-h-sec">Three API calls from cart to confirmed.</h2>
        <p class="wl-lead">Create a payment, send the customer to the checkout URL, and fulfil the order from the signed webhook. That's the whole integration.</p>
        <ul class="wl-checks">
          <li><i class="bi bi-check2-circle"></i><span>Bearer-key auth, JSON in and out</span></li>
          <li><i class="bi bi-check2-circle"></i><span>HMAC-signed webhooks with automatic retries</span></li>
          <li><i class="bi bi-check2-circle"></i><span>Idempotency keys so a retry never double-charges</span></li>
          <li><i class="bi bi-check2-circle"></i><span>Separate withdrawal key for money-out</span></li>
        </ul>
        <a href="<?= e(url('/docs')) ?>" class="btn btn-outline-primary mt-4">Explore the API <i class="bi bi-arrow-right"></i></a>
      </div>
      <div class="col-lg-7">
        <div class="wl-code">
          <div class="wl-code-bar"><i></i><i></i><i></i><span>create-payment.sh</span></div>
<pre><span class="c">curl</span> -X POST <span class="s"><?= e($api) ?>/payment/create</span> \
  <span class="f">-H</span> <span class="s">"Authorization: Bearer wl_live_…"</span> \
  <span class="f">-d</span> amount=49.00 <span class="f">-d</span> currency=USD \
  <span class="f">-d</span> order_id=1042

<span class="m"># → 200 OK</span>
{
  <span class="s">"status"</span>: <span class="s">"success"</span>,
  <span class="s">"data"</span>: {
    <span class="s">"id"</span>: <span class="s">"pay_8fK2…"</span>,
    <span class="s">"status"</span>: <span class="s">"CREATED"</span>,
    <span class="s">"checkout_url"</span>: <span class="s">"<?= e(abs_url('/checkout/')) ?>pay_8fK2…"</span>
  }
}</pre>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- CTA -->
<?php if ($regOpen): ?>
<section class="wl-section">
  <div class="container">
    <div class="wl-cta">
      <h2>Start accepting crypto today</h2>
      <p>Free to sign up. Your first payment link can be live in the next five minutes.</p>
      <div class="d-flex flex-wrap gap-2 justify-content-center">
        <a href="<?= e(url('/register')) ?>" class="btn btn-light btn-lg">Create free account <i class="bi bi-arrow-right"></i></a>
        <a href="<?= e(url('/login')) ?>" class="btn btn-outline-light btn-lg">Sign in</a>
      </div>
    </div>
  </div>
</section>
<?php endif; ?>
