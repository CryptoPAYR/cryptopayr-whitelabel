<?php
$base = abs_url('/api/v1');
$site = setting('site_title');
$feeLine = e(setting('upstream_fee_percent') + setting('fee_percent')) . '%';
?>
<div class="container py-4 wl-docs">
<div class="row g-4">
  <div class="col-lg-3">
    <div class="sticky-nav">
      <div class="small fw-semibold text-body-secondary mb-2">API reference</div>
      <nav class="nav flex-column small gap-1">
        <a class="nav-link py-1" href="#intro">Introduction</a>
        <a class="nav-link py-1" href="#tools">OpenAPI &amp; Postman</a>
        <a class="nav-link py-1" href="#auth">Authentication</a>
        <a class="nav-link py-1" href="#create">Create a payment</a>
        <a class="nav-link py-1" href="#lookup">Look up a payment</a>
        <a class="nav-link py-1" href="#list">List payments</a>
        <a class="nav-link py-1" href="#cancel">Cancel a payment</a>
        <a class="nav-link py-1" href="#webhooks">Webhooks</a>
        <?php if (feature('test_mode')): ?><a class="nav-link py-1" href="#test">Test mode</a><?php endif; ?>
        <?php if (feature('plugins')): ?><a class="nav-link py-1" href="#plugins">Shop plugins</a><?php endif; ?>
        <?php if (feature('links') || feature('donations')): ?><a class="nav-link py-1" href="#links">Payment links</a><?php endif; ?>
        <?php if (feature('invoices')): ?><a class="nav-link py-1" href="#invoices">Invoices</a><?php endif; ?>
        <?php if (feature('subscriptions')): ?><a class="nav-link py-1" href="#subscriptions">Subscriptions</a><?php endif; ?>
        <a class="nav-link py-1" href="#balance">Balance &amp; account</a>
        <a class="nav-link py-1" href="#payouts">Payouts</a>
        <a class="nav-link py-1" href="#public">Coins &amp; rates</a>
        <a class="nav-link py-1" href="#errors">Errors &amp; limits</a>
      </nav>
    </div>
  </div>
  <div class="col-lg-9">
    <h1 id="intro">API documentation</h1>
    <p class="lead">Accept crypto payments from any backend in three calls: create a payment, send your customer to the checkout URL, and confirm the order from the signed webhook.</p>
    <p>Base URL: <code><?= e($base) ?></code>. All responses are JSON in the envelope <code>{"status":"success","message":"OK","data":{…},"timestamp":…}</code> or <code>{"status":"failed","error":"…"}</code>. Request bodies may be JSON (<code>Content-Type: application/json</code>) or form-encoded.</p>

    <h2 id="tools">OpenAPI &amp; Postman</h2>
    <p>Prefer to click around first? Import the whole API into Postman, Insomnia or any OpenAPI tool — every endpoint below is in it, with example requests.</p>
    <div class="d-flex flex-wrap gap-2 mb-2">
      <a class="btn btn-sm btn-primary" href="<?= e(url('/postman.json')) ?>"><i class="bi bi-download"></i> Postman collection</a>
      <a class="btn btn-sm btn-outline-primary" href="<?= e(url('/openapi.json')) ?>" target="_blank" rel="noopener">OpenAPI (JSON)</a>
      <a class="btn btn-sm btn-outline-primary" href="<?= e(url('/openapi.yaml')) ?>" target="_blank" rel="noopener">OpenAPI (YAML)</a>
    </div>
    <p class="small text-body-secondary"><?= Auth::user() && !Auth::isAdmin() ? 'Your API key is already filled in the Postman collection — add your withdrawal key yourself if you want to test payouts.' : 'After importing, paste your API key into the collection\'s <code>apiKey</code> variable.' ?></p>

    <h2 id="auth">Authentication</h2>
    <p>Send your API key from <a href="<?= e(url('/portal/developers')) ?>">Developers</a> as a Bearer token. Payout creation uses the separate withdrawal key (<code>wl_wk_…</code>).</p>
<pre><code>Authorization: Bearer <?= e($apiKey) ?></code></pre>

    <h2 id="create">Create a payment</h2>
    <p><code>POST /payment/create</code></p>
    <table class="table table-sm small">
      <thead><tr><th>Field</th><th>Type</th><th>Description</th></tr></thead>
      <tbody>
        <tr><td><code>amount</code></td><td>number</td><td><strong>Required.</strong> Amount in the pricing currency.</td></tr>
        <tr><td><code>currency</code></td><td>string</td><td>3-letter fiat code. Default <code><?= e(setting('default_currency', 'USD')) ?></code>. The customer pays the crypto equivalent.</td></tr>
        <tr><td><code>order_id</code></td><td>string</td><td>Your reference, echoed in webhooks and redirects.</td></tr>
        <tr><td><code>description</code></td><td>string</td><td>Shown to the customer on the checkout page.</td></tr>
        <tr><td><code>customer_email</code></td><td>string</td><td>Optional, stored with the payment.</td></tr>
        <tr><td><code>success_url</code> / <code>cancel_url</code></td><td>string</td><td>Where the customer is sent afterwards (defaults from your account). We append <code>payment_id</code>, <code>order_id</code> and <code>status</code>.</td></tr>
        <tr><td><code>webhook_url</code></td><td>string</td><td>Per-payment webhook endpoint; defaults to your account webhook.</td></tr>
        <tr><td><code>metadata</code></td><td>string</td><td>Up to 255 characters, returned in the webhook.</td></tr>
      </tbody>
    </table>
    <p>Send an <code>Idempotency-Key</code> header to make retries safe: the same key returns the original payment for 24 hours.</p>
<pre><code>curl -X POST <?= e($base) ?>/payment/create \
  -H "Authorization: Bearer <?= e($apiKey) ?>" \
  -H "Content-Type: application/json" \
  -d '{"amount": 49.00, "currency": "USD", "order_id": "1042",
       "description": "Hosting plan · 1 year",
       "success_url": "https://yourshop.com/thanks",
       "webhook_url": "https://yourshop.com/webhooks/crypto"}'</code></pre>
    <p>Response:</p>
<pre><code>{
  "status": "success",
  "data": {
    "id": "pay_8fK2…",
    "status": "CREATED",
    "amount": 49, "currency": "USD", "amount_usd": 49,
    "order_id": "1042",
    "checkout_url": "<?= e(abs_url('/checkout/pay_8fK2…')) ?>",
    "expires_at": "2026-01-01T12:00:00+00:00"
  }
}</code></pre>
    <p>Redirect the customer to <code>checkout_url</code> (or open it in a new tab). They choose a coin, get a deposit address + QR and pay. The page confirms automatically and returns them to your <code>success_url</code>.</p>

    <h2 id="lookup">Look up a payment</h2>
    <p><code>GET /payment/lookup?id=pay_…</code> — returns the same object as create, plus <code>coin</code>, <code>network</code>, <code>crypto_amount</code>, <code>received_crypto</code>, and once completed <code>fee</code>, <code>net</code>, <code>amount_paid</code> and <code>underpaid</code>.</p>
    <p>Statuses: <code>CREATED</code> → <code>PENDING</code> (coin chosen, waiting for funds) → <code>COMPLETED</code>; or <code>EXPIRED</code> / <code>CANCELLED</code>. A payment window lasts 60 minutes.</p>

    <h2 id="list">List payments</h2>
    <p><code>GET /payments?status=COMPLETED&amp;order_id=1042&amp;limit=25&amp;offset=0</code> — newest first.</p>

    <h2 id="cancel">Cancel a payment</h2>
    <p><code>POST /payment/cancel</code> with <code>{"id": "pay_…"}</code>. Only unpaid payments can be cancelled.</p>

    <h2 id="webhooks">Webhooks</h2>
    <p>When a payment completes (and when a payout settles or fails) we POST a JSON event to your webhook URL. Fulfil orders from this, never from the browser redirect.</p>
<pre><code>POST /your/webhook
Content-Type: application/json
X-Webhook-Event: payment.completed
X-Webhook-Signature: 3f1c…   (HMAC-SHA256 of the raw body, keyed with your API key)

{
  "event": "payment.completed",
  "id": "pay_8fK2…", "status": "COMPLETED",
  "order_id": "1042", "amount": 49, "currency": "USD",
  "amount_usd": 49, "net": 47.53, "coin": "USDT", "network": "TRON",
  "amount_paid": 49, "underpaid": false,
  "customer_email": "", "metadata": "", "timestamp": 1735732800
}</code></pre>
    <p><code>amount_paid</code> is what the customer actually paid, in the order currency. It's below <code>amount</code> only when a payment was accepted short, and then <code>underpaid</code> is <code>true</code>: you were credited what arrived, so <strong>deliver against <code>amount_paid</code></strong>, or hold the order and collect the rest.</p>
    <p>Verify the signature before trusting the body, then answer <code>200</code>. Failed deliveries are retried with backoff for 24 hours. Events: <code>payment.completed</code>, <code>payment.expired</code>, <code>payment.cancelled</code>, <code>payout.completed</code>, <code>payout.rejected</code>.</p>
<pre><code>&lt;?php
$raw = file_get_contents('php://input');
$sig = $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '';
if (!hash_equals(hash_hmac('sha256', $raw, $apiKey), $sig)) { http_response_code(400); exit; }
$evt = json_decode($raw, true);
if ($evt['event'] === 'payment.completed') {
    if (!empty($evt['underpaid'])) { holdOrder($evt['order_id'], $evt['amount_paid']); }   // paid short
    else { markOrderPaid($evt['order_id'], $evt['id']); }
}
http_response_code(200);</code></pre>

    <?php if (feature('test_mode')): ?>
    <h2 id="test">Test mode</h2>
    <p>Build and test without real money: use your <code>wl_test_…</code> key from <a href="<?= e(url('/portal/developers')) ?>">Developers</a> instead of the live key. It works on <code>payment/create</code>, <code>payment/lookup</code>, <code>payment/cancel</code> and <code>payments</code>, returns ids starting <code>tpay_</code> and <code>"test": true</code>, and never touches your balance or payouts.</p>
    <p>A test payment's <code>checkout_url</code> opens a checkout where you choose the outcome, or drive it from code:</p>
<pre><code>POST /payment/test-complete
Authorization: Bearer wl_test_…

{ "id": "tpay_8fK2…", "status": "COMPLETED" }   // or PENDING, EXPIRED, CANCELLED</code></pre>
    <p>Each change fires the same webhook a live payment would, plus <code>"test": true</code> and the header <code>X-Webhook-Test: 1</code>, <strong>signed with your test key</strong> — so a production endpoint that verifies signatures with the live key rejects it automatically.</p>
    <?php endif; ?>

    <?php if (feature('plugins')): ?>
    <h2 id="plugins">Shop plugins</h2>
    <p>Not writing code? Download a ready-made WooCommerce, WHMCS or PHP integration, already configured for this site, from <a href="<?= e(url('/portal/plugins')) ?>">Shop plugins</a> in your dashboard. Install it and paste your API key.</p>
    <?php endif; ?>

    <?php if (feature('links') || feature('donations')): ?>
    <h2 id="links">Payment links &amp; donation pages</h2>
    <p>A reusable page you share anywhere — a fixed price, an amount the customer enters, or a donation page with suggested amounts. Every payment made through it shows up as a normal payment (and webhook) with <code>metadata</code> set to the link id.</p>
<pre><code>POST /link/create   {"title": "Consulting hour", "amount": 120, "currency": "USD"}
POST /link/create   {"kind": "donation", "title": "Support our work", "suggested": [5, 10, 25]}
GET  /link/lookup?id=plink_…
GET  /links?kind=donation&amp;limit=25
POST /link/update   {"id": "plink_…", "active": false}          // pause it; send any field to change it</code></pre>
    <p>Leave out <code>amount</code> to let the customer type it in. The response includes the shareable <code>url</code>, how many times it was used, and <code>paid</code> / <code>volume_usd</code> collected.</p>
    <?php endif; ?>

    <?php if (feature('invoices')): ?>
    <h2 id="invoices">Invoices</h2>
    <p>Bill a customer with line items. With <code>"send": true</code> they get an email with a link to a hosted invoice page they pay from; the invoice turns <code>paid</code> by itself when the payment completes.</p>
<pre><code>POST /invoice/create
{
  "customer_email": "client@example.com",
  "customer_name": "Northwind Ltd",
  "currency": "USD",
  "due_date": "2026-12-31",
  "items": [
    {"description": "Website redesign", "quantity": 1, "unit_price": 900},
    {"description": "Hosting (months)", "quantity": 12, "unit_price": 15}
  ],
  "send": true
}

GET  /invoice/lookup?id=inv_…       → status: draft | open | paid | void, plus url and payment_id
GET  /invoices?status=open
POST /invoice/send  {"id": "inv_…"}                   // open a draft and email it (or re-send)
POST /invoice/send  {"id": "inv_…", "email": false}   // open it without emailing; share the url yourself
POST /invoice/void  {"id": "inv_…"}</code></pre>
    <?php endif; ?>

    <?php if (feature('subscriptions')): ?>
    <h2 id="subscriptions">Subscriptions</h2>
    <p>Crypto can't be taken from a wallet automatically, so a subscription emails the customer an invoice every period and they pay it like any invoice. Create a plan once, then subscribe customers to it.</p>
<pre><code>POST /subscription/plan/create  {"name": "Pro monthly", "amount": 29, "currency": "USD", "interval_unit": "month", "interval_count": 1}
GET  /subscription/plans
POST /subscription/plan/update  {"id": "plan_…", "active": false}     // no new subscribers; existing ones keep billing

POST /subscription/create  {"plan_id": "plan_…", "customer_email": "client@example.com", "start_date": "2026-11-01"}
GET  /subscription/lookup?id=sub_…     → next_billing_at, last_invoice_id
GET  /subscriptions?status=active
POST /subscription/cancel  {"id": "sub_…"}</code></pre>
    <p>Each period's invoice shows up in <code>/invoices</code> with <code>subscription_id</code> set, so you can watch for it being paid.</p>
    <?php endif; ?>

    <h2 id="balance">Balance &amp; account</h2>
    <p><code>GET /balance</code> → <code>{available, pending, lifetime_credited}</code> in USD. <code>GET /account</code> → your account id, fee schedule (<?= $feeLine ?> + $<?= e(number_format((float) setting('upstream_fixed_fee') + (float) setting('fee_fixed'), 2)) ?> per payment) and default URLs.</p>

    <h2 id="payouts">Payouts</h2>
    <p>Withdraw your USD balance as crypto to any address. Preview the fee first, then create the payout with your <strong>withdrawal key</strong>.</p>
<pre><code>GET  /payout/estimate?amount=100&amp;currency=BTC&amp;network=BTC      (API key)
POST /payout/create  {"amount": 100, "currency": "BTC", "network": "BTC", "address": "bc1q…"}   (withdrawal key)
GET  /payout/lookup?id=po_…                                    (API key)
GET  /payouts?limit=25&amp;offset=0</code></pre>
    <p>Payout statuses: <code>PROCESSING</code> → <code>COMPLETED</code> (with <code>tx_hash</code>) or <code>REJECTED</code> (funds returned to your balance, reason in <code>note</code>). Use an <code>Idempotency-Key</code> header so a retried request can never send twice. Networks per coin come from <code>/methods</code>.</p>

    <h2 id="public">Coins &amp; rates (no key needed)</h2>
    <p><code>GET /methods</code> — every coin and network your customers can pay with (<?= count($coins) ?> coins right now). <code>GET /rates</code> and <code>GET /rates?coin=BTC</code> — USD prices.</p>

    <h2 id="errors">Errors &amp; limits</h2>
    <ul>
      <li><code>401</code> missing/invalid key · <code>404</code> not found · <code>409</code> state conflict (e.g. cancelling a paid payment) · <code>422</code> validation · <code>429</code> rate limited · <code>502/503</code> upstream temporarily unavailable, retry later.</li>
      <li>300 requests per minute per key. Payout creation is limited to 20 per 10 minutes; creating links, invoices and subscriptions to 60 per 10 minutes each.</li>
      <li>Creates (payments, payouts, links, invoices, plans, subscriptions) accept an <code>Idempotency-Key</code> header — a retry with the same key returns the first result instead of creating a second one.</li>
      <li>Amounts are decimals with 2 places for fiat and up to 8 for crypto.</li>
    </ul>
  </div>
</div>
</div>
