<?php
/**
 * Route table. Returns a configured Router; index.php dispatches it.
 */
declare(strict_types=1);

$r = new Router();

// ── Public ───────────────────────────────────────────────────────────────────
$r->get('/',                        [HomeController::class, 'index']);
$r->get('/docs',                    [HomeController::class, 'docs']);
$r->get('/openapi.json',            [HomeController::class, 'openapiJson']);
$r->get('/openapi.yaml',            [HomeController::class, 'openapiYaml']);
$r->get('/postman.json',            [HomeController::class, 'postman']);
$r->get('/checkout/{id}',           [CheckoutController::class, 'show']);
$r->post('/checkout/{id}/coin',     [CheckoutController::class, 'pickCoin']);
$r->get('/checkout/{id}/status',    [CheckoutController::class, 'status']);
$r->post('/checkout/{id}/recheck',  [CheckoutController::class, 'recheck']);
$r->post('/checkout/{id}/cancel',   [CheckoutController::class, 'cancel']);
$r->post('/checkout/{id}/simulate', [CheckoutController::class, 'simulate']);
$r->get('/pay/{id}',                [CheckoutController::class, 'show']);
$r->any('/l/{slug}',                [LinkController::class, 'link']);
$r->any('/donate/{slug}',           [LinkController::class, 'donate']);
$r->get('/i/{token}',               [InvoiceController::class, 'show']);
$r->post('/i/{token}/pay',          [InvoiceController::class, 'pay']);

// ── Auth ─────────────────────────────────────────────────────────────────────
$r->any('/login',                   [AuthController::class, 'login']);
$r->any('/login/2fa',               [AuthController::class, 'twoFactor']);
$r->any('/register',                [AuthController::class, 'register']);
$r->get('/logout',                  [AuthController::class, 'logout']);
$r->post('/logout',                 [AuthController::class, 'logout']);
$r->get('/verify/{token}',          [AuthController::class, 'verify']);
$r->any('/verify-notice',           [AuthController::class, 'verifyNotice']);
$r->any('/forgot',                  [AuthController::class, 'forgot']);
$r->any('/reset/{token}',           [AuthController::class, 'reset']);

// ── Merchant portal ──────────────────────────────────────────────────────────
$r->get('/portal',                  [PortalController::class, 'dashboard']);
$r->get('/portal/payments',         [PortalController::class, 'payments']);
$r->any('/portal/payments/new',     [PortalController::class, 'newPayment']);
$r->get('/portal/payments/{id}',    [PortalController::class, 'payment']);
$r->post('/portal/payments/{id}',   [PortalController::class, 'paymentAction']);
$r->any('/portal/payouts',          [PortalController::class, 'payouts']);
$r->get('/portal/payouts/estimate', [PortalController::class, 'payoutEstimate']);
$r->get('/portal/ledger',           [PortalController::class, 'ledger']);
$r->any('/portal/developers',       [PortalController::class, 'developers']);
$r->any('/portal/settings',         [PortalController::class, 'settings']);
$r->any('/portal/links',            [PortalController::class, 'links']);
$r->any('/portal/links/{id}',       [PortalController::class, 'link']);
$r->get('/portal/invoices',         [PortalController::class, 'invoices']);
$r->any('/portal/invoices/new',     [PortalController::class, 'newInvoice']);
$r->any('/portal/invoices/{id}',    [PortalController::class, 'invoice']);
$r->any('/portal/subscriptions',    [PortalController::class, 'subscriptions']);
$r->any('/portal/pos',              [PortalController::class, 'pos']);
$r->get('/portal/pos/{id}',         [PortalController::class, 'posStatus']);
$r->get('/portal/plugins',          [PortalController::class, 'plugins']);
$r->get('/portal/plugins/{type}',   [PortalController::class, 'pluginDownload']);

// ── Admin ────────────────────────────────────────────────────────────────────
$r->get('/admin',                   [AdminController::class, 'dashboard']);
$r->get('/admin/merchants',         [AdminController::class, 'merchants']);
$r->any('/admin/merchants/{id}',    [AdminController::class, 'merchant']);
$r->get('/admin/payments',          [AdminController::class, 'payments']);
$r->any('/admin/payments/{id}',     [AdminController::class, 'payment']);
$r->any('/admin/payouts',           [AdminController::class, 'payouts']);
$r->any('/admin/settings',          [AdminController::class, 'settings']);
$r->get('/admin/logs',              [AdminController::class, 'logs']);
$r->get('/admin/webhooks',          [AdminController::class, 'webhooks']);

// ── Merchant API (Bearer wl_live_… / wl_wk_…) ───────────────────────────────
$r->post('/api/v1/payment/create',  [ApiController::class, 'paymentCreate']);
$r->get('/api/v1/payment/lookup',   [ApiController::class, 'paymentLookup']);
$r->post('/api/v1/payment/cancel',  [ApiController::class, 'paymentCancel']);
$r->post('/api/v1/payment/test-complete', [ApiController::class, 'paymentTestComplete']);
$r->get('/api/v1/payments',         [ApiController::class, 'payments']);
$r->get('/api/v1/balance',          [ApiController::class, 'balance']);
$r->get('/api/v1/account',          [ApiController::class, 'account']);
$r->get('/api/v1/payout/estimate',  [ApiController::class, 'payoutEstimate']);
$r->post('/api/v1/payout/create',   [ApiController::class, 'payoutCreate']);
$r->get('/api/v1/payout/lookup',    [ApiController::class, 'payoutLookup']);
$r->get('/api/v1/payouts',          [ApiController::class, 'payouts']);
$r->get('/api/v1/links',            [ApiController::class, 'links']);
$r->post('/api/v1/link/create',     [ApiController::class, 'linkCreate']);
$r->get('/api/v1/link/lookup',      [ApiController::class, 'linkLookup']);
$r->post('/api/v1/link/update',     [ApiController::class, 'linkUpdate']);
$r->get('/api/v1/invoices',         [ApiController::class, 'invoices']);
$r->post('/api/v1/invoice/create',  [ApiController::class, 'invoiceCreate']);
$r->get('/api/v1/invoice/lookup',   [ApiController::class, 'invoiceLookup']);
$r->post('/api/v1/invoice/send',    [ApiController::class, 'invoiceSend']);
$r->post('/api/v1/invoice/void',    [ApiController::class, 'invoiceVoid']);
$r->get('/api/v1/subscription/plans',        [ApiController::class, 'plans']);
$r->post('/api/v1/subscription/plan/create', [ApiController::class, 'planCreate']);
$r->post('/api/v1/subscription/plan/update', [ApiController::class, 'planUpdate']);
$r->get('/api/v1/subscriptions',             [ApiController::class, 'subscriptions']);
$r->post('/api/v1/subscription/create',      [ApiController::class, 'subscriptionCreate']);
$r->get('/api/v1/subscription/lookup',       [ApiController::class, 'subscriptionLookup']);
$r->post('/api/v1/subscription/cancel',      [ApiController::class, 'subscriptionCancel']);
$r->get('/api/v1/methods',          [ApiController::class, 'methods']);
$r->get('/api/v1/rates',            [ApiController::class, 'rates']);

// ── Upstream webhook + cron + brand assets ───────────────────────────────────
$r->post('/webhook/cryptopayr',     [WebhookController::class, 'cryptopayr']);
$r->get('/cron',                    [CronController::class, 'run']);
$r->get('/brand/{file}',            [HomeController::class, 'upload']);
$r->get('/uploads/{file}',          [HomeController::class, 'upload']);   // old links (only reachable where the server doesn't block uploads/)

return $r;
