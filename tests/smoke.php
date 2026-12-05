<?php
/**
 * Smoke test — boots the app against a throwaway SQLite database with a mocked
 * CryptoPayr transport and drives the whole money flow end to end:
 *   register → create payment → pick coin → webhook settles → balance credited
 *   → payout reserved + dispatched → cron confirms → reserve settled
 *   → idempotency, double-settle guard, refused payout releases the reserve
 * plus renders every page through the router to catch template errors.
 *
 *   php tests/smoke.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }   // never runnable over the web

define('WL_INSTALLING', true);   // skip config.php + install.lock checks
define('WL_NO_SESSION', true);
define('WL_TESTING', true);      // wl_stop() throws instead of exit
require dirname(__DIR__) . '/app/bootstrap.php';

$_SESSION = [];
Mailer::$captured = [];
// CLI: output has already started, so header()/http_response_code() warn — ignore exactly those.
set_error_handler(static function (int $no, string $str, string $file, int $line): bool {
    if (str_contains($str, 'headers already sent') || str_contains($str, 'Cannot modify header')) return true;
    throw new ErrorException($str, 0, $no, $file, $line);
});
$_SERVER['HTTP_HOST'] = 'pay.test'; $_SERVER['HTTPS'] = 'on'; $_SERVER['SCRIPT_NAME'] = '/index.php'; $_SERVER['REMOTE_ADDR'] = '203.0.113.9';

$tmp = sys_get_temp_dir() . '/wl-smoke-' . getmypid() . '.sqlite';
if (is_file($tmp)) unlink($tmp);
// WL_SMOKE_DSN runs the same suite against a real MySQL/MariaDB database (it is EMPTIED first):
//   WL_SMOKE_DSN='mysql:host=127.0.0.1;dbname=wl_test;charset=utf8mb4' WL_SMOKE_USER=… WL_SMOKE_PASS=… php tests/smoke.php
if (getenv('WL_SMOKE_DSN')) {
    Db::$override = ['dsn' => (string) getenv('WL_SMOKE_DSN'), 'user' => (string) getenv('WL_SMOKE_USER'), 'pass' => (string) getenv('WL_SMOKE_PASS')];
    Db::exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (Db::all('SHOW TABLES') as $t) Db::exec('DROP TABLE `' . str_replace('`', '', (string) array_values((array) $t)[0]) . '`');
    Db::exec('SET FOREIGN_KEY_CHECKS = 1');
    echo "Running against " . preg_replace('/;.*/', '', (string) getenv('WL_SMOKE_DSN')) . "\n";
} else {
    Db::$override = ['dsn' => 'sqlite:' . $tmp, 'user' => '', 'pass' => ''];
}
Db::installSchema();
$mainDb = Db::$override;

$GLOBALS['wl_dns'] = ['example.com' => ['93.184.215.14'], 'yourshop.com' => ['93.184.215.14']];
$pass = 0; $fail = 0;
function ok(bool $c, string $what): void { global $pass, $fail; if ($c) { $pass++; echo "  ok   $what\n"; } else { $fail++; echo "  FAIL $what\n"; } }
function eq($a, $b): bool { return abs((float) $a - (float) $b) < 0.005; }

// ── Mock upstream ───────────────────────────────────────────────────────────
$upstream = ['payments' => [], 'payouts' => [], 'calls' => []];
CryptoPayr::$transport = function (string $m, string $path, array $body, ?string $key, array $headers) use (&$upstream): array {
    $upstream['calls'][] = $m . ' ' . $path;
    $ok = fn(array $d) => ['ok' => true, 'data' => $d, 'error' => '', 'http' => 200];
    $err = fn(string $e, int $http) => ['ok' => false, 'data' => [], 'error' => $e, 'http' => $http];
    switch ($path) {
        case 'account': return $ok(['account_id' => 'usr_up', 'email' => 'owner@example.com', 'fee_percent' => 2.0, 'fixed_fee' => 0.10, 'settlement_mode' => 'convert', 'is_activated' => true]);
        case 'balance': return $ok(['available' => 500.00, 'pending' => 0, 'lifetime_credited' => 900]);
        case 'payment/methods': return $ok(['coins' => [
            ['ticker' => 'BTC', 'name' => 'Bitcoin', 'networks' => [['network' => 'BTC', 'label' => 'Bitcoin']]],
            ['ticker' => 'USDT', 'name' => 'Tether', 'networks' => [['network' => 'TRON', 'label' => 'TRC-20'], ['network' => 'ETH', 'label' => 'ERC-20']]],
            ['ticker' => 'ETH', 'name' => 'Ethereum', 'networks' => [['network' => 'ETH', 'label' => 'Ethereum']]],
        ]]);
        case 'rates': return $ok(['rates' => ['BTC' => 60000, 'ETH' => 3000, 'USDT' => 1]]);
        case 'payment/create':
            $tid = 'tid-' . count($upstream['payments']);
            $upstream['payments'][$tid] = ['status' => 'CREATED', 'amount' => $body['amount'], 'currency' => $body['currency'], 'amount_usd' => $body['currency'] === 'USD' ? $body['amount'] : $body['amount'] * 1.1];
            return $ok(['tid' => $tid, 'status' => 'CREATED', 'amount' => $body['amount'], 'currency' => $body['currency'], 'checkout_url' => 'https://cryptopayr.com/payment/' . $tid]);
        case 'payment/lookup':
            $p = $upstream['payments'][$body['tid']] ?? null;
            if (!$p) return $err('Not found', 404);
            return $ok(['tid' => $body['tid'], 'status' => $p['status'], 'amount' => $p['amount'], 'amount_usd' => $p['amount_usd'], 'currency' => $p['currency'], 'created_at' => gmdate('Y-m-d H:i:s'), 'expires_at' => gmdate('c', time() + 3500), 'expires_in' => 3500] + ($p['coin'] ?? []));
        case 'payment/address':
            $p = &$upstream['payments'][$body['tid']];
            if (!$p) return $err('Payment not found', 404);
            if ($p['status'] === 'COMPLETED') return $err('This payment is completed', 409);
            $p['status'] = 'PENDING';
            $p['coin'] = ['coin' => $body['coin'], 'crypto_amount' => 0.5, 'received' => 0];
            return $ok(['tid' => $body['tid'], 'status' => 'PENDING', 'coin' => $body['coin'], 'coin_name' => 'x', 'network' => $body['network'] ?: 'BTC', 'network_label' => 'x', 'address' => 'bc1qtestaddress000', 'amount' => '0.5', 'amount_fiat' => $p['amount'], 'currency' => $p['currency'], 'qr' => 'bitcoin:bc1qtestaddress000?amount=0.5', 'created_at' => gmdate('Y-m-d H:i:s'), 'expires_at' => gmdate('c', time() + 3500), 'expires_in' => 3500]);
        case 'payment/recheck': return $ok(['status' => 'PENDING', 'settled' => false, 'message' => 'No payment detected yet.']);
        case 'payment/cancel':
            if ((float) ($upstream['payments'][$body['tid']]['coin']['received'] ?? 0) > 0) return $err('A deposit has already been received for this payment', 409);
            $upstream['payments'][$body['tid']]['status'] = 'CANCELLED'; return $ok(['tid' => $body['tid'], 'status' => 'CANCELLED']);
        case 'payout/estimate': return $ok(['amount' => $body['amount'], 'platform_fee' => round($body['amount'] * 0.02, 2), 'network_fee' => 1.5, 'receive_estimate' => round($body['amount'] * 0.98 - 1.5, 2), 'currency' => $body['currency'], 'network' => $body['network']]);
        case 'payout/create':
            $upstream['payout_keys'][] = implode('|', $headers);
            if ($key !== 'wk_live_test') return $err('Invalid withdrawal key', 401);
            if ($body['address'] === 'REFUSEME000000') return $err('Wallet not found', 422);
            if ($body['address'] === 'TIMEOUT0000000') return ['ok' => false, 'data' => [], 'error' => 'Connection failed', 'http' => 0, 'transport' => true];
            $id = 100 + count($upstream['payouts']);
            $upstream['payouts'][$id] = ['status' => 'PROCESSING', 'amount' => $body['amount']];
            return $ok(['payout_id' => $id, 'status' => 'PROCESSING', 'amount' => $body['amount'], 'platform_fee' => round($body['amount'] * 0.02, 2), 'receive_estimate' => round($body['amount'] * 0.98 - 1.5, 2), 'settlement' => 'convert', 'currency' => $body['currency'], 'network' => $body['network'], 'address' => $body['address']]);
        case 'payout/lookup':
            $po = $upstream['payouts'][(int) $body['id']] ?? null;
            if (!$po) return $err('Not found', 404);
            return $ok(['payout_id' => (int) $body['id'], 'status' => $po['status'], 'amount' => $po['amount'], 'platform_fee' => 0, 'receive_estimate' => 0, 'currency' => 'BTC', 'network' => 'BTC', 'address' => 'x', 'tx_hash' => $po['status'] === 'COMPLETED' ? 'abc123' : null, 'created_at' => gmdate('c')]);
    }
    return $err('Unknown path ' . $path, 404);
};
putenv('WL_CP_API_KEY=sk_live_test'); putenv('WL_CP_WITHDRAWAL_KEY=wk_live_test'); putenv('WL_CRON_KEY=cronkey'); putenv('WL_SITE_URL=https://pay.test');

Settings::setMany(['site_title' => 'Acme Pay', 'fee_percent' => '1.0', 'fee_fixed' => '0.00', 'payout_fee_percent' => '0.5', 'min_payout_usd' => '10', 'site_url' => 'https://pay.test', 'upstream_fee_percent' => '2.0', 'upstream_fixed_fee' => '0.10']);

echo "Upstream fee\n";
ok(CryptoPayr::upstreamPercent(['fee_percent' => 2.0]) === '2', 'legacy account without add-ons: tier rate only');
ok(CryptoPayr::upstreamPercent(['fee_percent' => 1.5, 'fee_addons' => ['white_label' => 0, 'conversion' => 0, 'refund' => 0]]) === '1.5', 'legacy schedule reports 0 add-ons');
ok(CryptoPayr::upstreamPercent(['fee_percent' => 1.0, 'fee_addons' => ['white_label' => 1, 'conversion' => 1, 'refund' => 1]]) === '3', 'current schedule: tier + white label + conversion (refund fee is not a payment fee)');
ok(CryptoPayr::upstreamPercent(['fee_percent' => 0.1, 'fee_addons' => ['white_label' => 1, 'conversion' => 1]]) === '2.1', '0.1% tier + add-ons');
ok(CryptoPayr::upstreamPercent(['fee_addons' => ['white_label' => 1]], '2.0') === '2.0', 'no fee_percent keeps the cached rate');
ok(CryptoPayr::upstreamPercent(['fee_percent' => 1.0, 'fee_addons' => ['white_label' => -5, 'conversion' => 'x']]) === '1', 'junk add-ons are ignored, never lower the fee');

echo "Accounts\n";
$adminId = User::create(['email' => 'admin@acme.test', 'password' => 'supersecret1', 'role' => 'admin', 'email_verified' => 1]);
$mid = User::create(['email' => 'shop@example.com', 'password' => 'password123', 'business_name' => 'Example Shop', 'email_verified' => 1]);
$m = User::find($mid);
ok(str_starts_with($m->api_key, 'wl_live_'), 'merchant gets a wl_live_ key');
ok(Auth::attempt('shop@example.com', 'password123') !== null, 'login with correct password');
ok(Auth::attempt('shop@example.com', 'wrong') === null, 'login with wrong password fails');
ok(User::findByApiKey($m->api_key)->id == $mid, 'lookup by api key');
ok(User::findByApiKey('wl_live_nope') === null, 'unknown api key');
ok(User::totalFeePercent($m) == 3.0, 'combined fee = upstream 2% + markup 1%');

echo "Payments\n";
Db::update('users', ['webhook_url' => 'https://example.com/hook'], 'id = :id', ['id' => $mid]);
$m = User::find($mid);
$r = Payment::create($m, ['amount' => 100, 'currency' => 'USD', 'order_id' => 'ORD-1', 'success_url' => 'https://example.com/ok'], 'api');
ok($r['ok'], 'payment created');
$p = $r['payment'];
ok(str_starts_with($p->public_id, 'pay_') && $p->upstream_tid === 'tid-0', 'local id + upstream tid stored');
ok((float) $p->amount_usd == 100.0, 'amount_usd populated from lookup');
ok(Payment::checkoutUrl($p) === 'https://pay.test/checkout/' . $p->public_id, 'checkout url on our domain');
$bad = Payment::create($m, ['amount' => 10, 'currency' => 'USD', 'webhook_url' => 'http://127.0.0.1/x']);
ok(!$bad['ok'], 'private webhook url rejected');
$bad = Payment::create($m, ['amount' => 0, 'currency' => 'USD']);
ok(!$bad['ok'], 'zero amount rejected');

$dep = Payment::prepareDeposit($p, 'BTC', '');
ok($dep['ok'] && $dep['payment']->address === 'bc1qtestaddress000' && $dep['payment']->status === 'PENDING', 'deposit minted → PENDING with address');
$p = $dep['payment'];
$st = Payment::publicStatus($p);
ok($st['status'] === 'PENDING' && $st['expected'] === '0.5', 'public status shows expected amount');

echo "Settlement\n";
$upstream['payments']['tid-0']['status'] = 'COMPLETED';
$upstream['payments']['tid-0']['coin']['received'] = 0.5;
$raw = json_encode(['tid' => 'tid-0', 'status' => 'COMPLETED', 'amount' => 100, 'currency' => 'USD', 'metadata' => $p->public_id, 'timestamp' => time()]);
ok(!CryptoPayr::verifyWebhook($raw, 'deadbeef'), 'bad webhook signature rejected');
ok(CryptoPayr::verifyWebhook($raw, hash_hmac('sha256', $raw, 'sk_live_test')), 'good webhook signature accepted');
// Simulate what WebhookController does after the signature check.
Payment::sync($p, true);
ok(Payment::find((int) $p->id)->status === 'COMPLETED', 'lookup sync settles COMPLETED');
$p = Payment::find((int) $p->id);
ok((int) $p->credited === 1, 'credited flag set');
ok(eq($p->fee_upstream, 2.10) && eq($p->fee_platform, 1.00) && eq($p->net_amount, 96.90), 'fees: upstream 2.10, ours 1.00, net 96.90 (' . $p->fee_upstream . '/' . $p->fee_platform . '/' . $p->net_amount . ')');
$bal = Wallet::balance($mid);
ok(eq($bal['available'], 96.90) && eq($bal['lifetime'], 96.90), 'merchant balance credited 96.90');
ok(Payment::settle((int) $p->id, 100, 'webhook') === false, 'second settle is a no-op');
ok(eq(Wallet::balance($mid)['available'], 96.90), 'balance unchanged after replayed settle');
$hooks = WebhookOut::forPayment((int) $p->id);
ok(count($hooks) === 1 && $hooks[0]->event === 'payment.completed', 'merchant webhook queued');
ok(count(Mailer::$captured) === 1 && str_contains(Mailer::$captured[0]['subject'], 'Payment received'), 'merchant emailed about the payment');
$payload = json_decode($hooks[0]->payload, true);
ok($payload['order_id'] === 'ORD-1' && eq($payload['net'], 96.90), 'webhook payload carries order_id + net');
ok(count(Wallet::history($mid)) === 1 && Wallet::history($mid)[0]->type === 'credit', 'ledger has one credit row');
ok(Payment::cancel($p)['ok'] === false, 'completed payment cannot be cancelled');

echo "Payouts\n";
Db::update('users', ['withdrawal_key' => 'wl_wk_local'], 'id = :id', ['id' => $mid]);
$m = User::find($mid);
$prev = Payout::feePreview($m, 50, 'BTC', 'BTC');
ok($prev['fee_platform'] == 0.25 && $prev['amount_sent'] == 49.75, 'payout markup 0.5% withheld before upstream (' . $prev['fee_platform'] . ')');
$r = Payout::request($m, 5, 'BTC', 'BTC', 'bc1qdestination0000');
ok(!$r['ok'] && str_contains($r['error'], 'Minimum'), 'below minimum refused');
$r = Payout::request($m, 50, 'USDT', 'TRON', 'Txxxxxxxxxxxxxxxxx');
ok(!$r['ok'], 'USDT payout refused (no upstream wallet)');
$r = Payout::request($m, 500, 'BTC', 'BTC', 'bc1qdestination0000');
ok(!$r['ok'] && str_contains($r['error'], 'Insufficient'), 'over-balance refused, nothing reserved');
ok(Wallet::balance($mid)['pending'] == 0, 'pending still 0');
$r = Payout::request($m, 50, 'BTC', 'BTC', 'bc1qdestination0000');
ok($r['ok'] && $r['payout']->status === 'PROCESSING' && $r['payout']->upstream_poid === '100', 'payout dispatched → PROCESSING');
$bal = Wallet::balance($mid);
ok(eq($bal['available'], 46.90) && eq($bal['pending'], 50.00), 'reserve moved 50 to pending');
$po = $r['payout'];
$r2 = Payout::request($m, 20, 'BTC', 'BTC', 'REFUSEME000000');
ok(!$r2['ok'] && str_contains($r2['error'], 'refused'), 'upstream 4xx refusal surfaces');
ok(eq(Wallet::balance($mid)['available'], 46.90), 'refused payout released its reserve');
$r3 = Payout::request($m, 20, 'BTC', 'BTC', 'TIMEOUT0000000');
ok($r3['ok'] && !empty($r3['ambiguous']) && $r3['payout']->status === 'PROCESSING', 'timeout keeps reserve held (ambiguous)');
ok(eq(Wallet::balance($mid)['pending'], 70.00), 'ambiguous payout still reserved');
$upstream['payouts'][100]['status'] = 'COMPLETED';
$n = Payout::reconcileProcessing();
$po = Payout::find((int) $po->id);
ok($po->status === 'COMPLETED' && $po->tx_hash === 'abc123', 'cron confirms payout COMPLETED');
ok(eq(Wallet::balance($mid)['pending'], 20.00) && eq(Wallet::balance($mid)['available'], 26.90), 'settle cleared 50 from pending');
ok(Payout::adminResolve((int) $r3['payout']->id, 'REJECTED', $adminId, 'never left') && eq(Wallet::balance($mid)['available'], 46.90) && eq(Wallet::balance($mid)['pending'], 0), 'admin reject returns the ambiguous reserve');
ok(Wallet::adjust($mid, -1000, 'x', $adminId) === false, 'negative adjustment below zero refused');
ok(Wallet::adjust($mid, 10, 'bonus', $adminId) && eq(Wallet::balance($mid)['available'], 56.90), 'positive adjustment');

echo "Cron & expiry\n";
$r = Payment::create($m, ['amount' => 20, 'currency' => 'EUR']);
$p2 = $r['payment'];
ok((float) $p2->amount_usd == 22.0, 'non-USD priced via upstream amount_usd');
$upstream['payments'][$p2->upstream_tid]['status'] = 'EXPIRED';
Payment::reconcileOpen();
ok(Payment::find((int) $p2->id)->status === 'EXPIRED', 'cron expires from upstream status');
$out = Cron::run();
ok(isset($out['ms']) && Cron::healthy(), 'cron runs + heartbeat');
ok(count(CryptoPayr::methods()) === 3 && CryptoPayr::methods()[0]['ticker'] === 'BTC', 'methods cached + ranked');
ok(count(Payout::coins()) === 2, 'payout coins exclude USDT');
$saved = [Settings::get('methods_cache'), Settings::get('methods_cached_at')];
$flagged = array_map(fn($c) => $c + ['payout' => $c['ticker'] !== 'ETH'], CryptoPayr::methods());
Settings::setMany(['methods_cache' => json_encode($flagged), 'methods_cached_at' => (string) time()]);
ok(array_column(Payout::coins(), 'ticker') === ['BTC', 'USDT'] && Payout::unavailableCoins() === ['ETH'], 'payout coins follow the upstream payout flag (USDT offered once sendable)');
Settings::setMany(['methods_cache' => (string) $saved[0], 'methods_cached_at' => (string) $saved[1]]);
ok(str_contains(coin_icon('btc'), 'assets/coins/BTC.svg') && str_contains(coin_icon('ZZZ9'), 'wl-coin-zzz9'), 'coin logos bundled, monogram fallback');

echo "Router / pages\n";
$_SESSION['uid'] = $mid;
$router = require WL_ROOT . '/app/routes.php';
$render = function (string $method, string $path, array $post = [], array $get = []) use ($router): string {
    $_SERVER['REQUEST_METHOD'] = $method; $_SERVER['REQUEST_URI'] = $path; $_POST = $post; $_GET = $get;
    View::$head = ''; View::$foot = ''; Auth::reset(); Lang::reset();
    ob_start();
    try { $router->dispatch(); } catch (HttpStop $e) { /* request ended early (redirect / json) */ }
    catch (Throwable $e) { ob_end_clean(); return 'EXC ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine(); }
    return (string) ob_get_clean();
};
$pages = ['/portal', '/portal/payments', '/portal/payments/new', '/portal/payments/' . $p->public_id, '/portal/payouts', '/portal/ledger', '/portal/developers', '/portal/settings', '/docs', '/checkout/' . $p->public_id, '/checkout/' . $p2->public_id];
foreach ($pages as $pg) {
    $html = $render('GET', $pg);
    ok(!str_starts_with($html, 'EXC') && str_contains($html, '</html>'), 'renders ' . $pg . (str_starts_with($html, 'EXC') ? ' → ' . $html : ''));
}
$_SESSION['uid'] = $adminId;
foreach (['/admin', '/admin/merchants', '/admin/merchants/' . $mid, '/admin/payments', '/admin/payments/' . $p->public_id, '/admin/payouts', '/admin/settings', '/admin/settings?tab=appearance', '/admin/settings?tab=fees', '/admin/settings?tab=smtp', '/admin/settings?tab=cryptopayr', '/admin/logs', '/admin/webhooks'] as $pg) {
    $html = $render('GET', $pg, [], ['tab' => (string) (parse_url($pg, PHP_URL_QUERY) ? substr((string) parse_url($pg, PHP_URL_QUERY), 4) : 'branding')]);
    ok(!str_starts_with($html, 'EXC') && str_contains($html, '</html>'), 'renders ' . $pg . (str_starts_with($html, 'EXC') ? ' → ' . $html : ''));
}
$_SESSION = [];
foreach (['/', '/login', '/register', '/forgot', '/docs', '/nope-404'] as $pg) {
    $html = $render('GET', $pg);
    ok(!str_starts_with($html, 'EXC') && str_contains($html, '</html>'), 'renders ' . $pg . (str_starts_with($html, 'EXC') ? ' → ' . $html : ''));
}
$html = $render('GET', '/checkout/pay_doesnotexist0000000');
ok(str_contains($html, '404'), 'unknown checkout → 404 page');

echo "Themes\n";
ok(Theme::preset() === 'emerald' && str_contains(Theme::brandCss(), '--wl-brand:#08a05a'), 'default look = emerald, original colour');
Settings::set('brand_color', '#123456');
ok(Theme::preset() === 'custom' && Theme::brandHex() === '#123456', 'pre-1.1 install with its own colour stays on it');
$clean = Theme::sanitize(['theme_preset' => 'ruby', 'ui_font' => 'editorial', 'ui_radius' => '"><script>', 'ui_sidebar' => 'ink', 'brand_color' => 'red', 'default_theme' => 'dark']);
ok($clean['theme_preset'] === 'ruby' && $clean['ui_font'] === 'editorial' && $clean['ui_radius'] === 'soft' && $clean['ui_sidebar'] === 'ink' && !isset($clean['brand_color']) && $clean['default_theme'] === 'dark', 'appearance input sanitised to known values');
$rnd = Theme::random();
ok(isset(Theme::PRESETS[$rnd['theme_preset']]) && $rnd['theme_preset'] !== 'custom' && count($rnd) === count(Theme::KNOBS) + 1, 'random look is a valid combination');
$t = Theme::tokens('ruby');
ok($t['light']['--wl-brand'] === '#c8102e' && $t['light']['--wl-on-brand'] === '#ffffff' && $t['dark']['--wl-brand'] === '#f04660', 'ruby tokens');
ok(Theme::tokens('graphite')['dark']['--wl-on-brand'] === '#0b0f1a', 'dark ink on a near-white brand');
ok(Theme::mix('#000000', '#ffffff', 0.5) === '#808080' && Theme::rgb('#c8102e') === '200,16,46', 'colour maths');

$_SESSION['uid'] = $adminId;
$csrf = csrf_token();
$html = $render('POST', '/admin/settings', ['_csrf' => $csrf, 'action' => 'appearance', 'theme_preset' => 'ruby', 'ui_sidebar' => 'brand', 'ui_checkout' => 'banner', 'ui_font' => 'technical', 'default_theme' => 'light']);
Settings::flush();
ok(Theme::preset() === 'ruby' && Theme::knob('ui_sidebar') === 'brand' && Theme::knob('ui_checkout') === 'banner' && Theme::knob('ui_radius') === 'soft', 'admin saves appearance');
$html = $render('GET', '/admin/settings', [], ['tab' => 'appearance']);
ok(str_contains($html, 'data-wl-preset="ruby"') && str_contains($html, '--wl-brand:#c8102e') && str_contains($html, 'IBM+Plex+Sans') && str_contains($html, 'id="wl-appearance"'), 'appearance tab renders the saved ruby look');
$html = $render('GET', '/checkout/' . $p->public_id);
ok(str_contains($html, 'data-wl-checkout="banner"') && str_contains($html, 'themes.css'), 'checkout carries the variation attributes');
$layout = new ReflectionMethod('Mailer', 'layout');
ok(str_contains((string) $layout->invoke(null, 'Hi', '<p>x</p>', 'Go', 'https://pay.test'), '#c8102e'), 'emails follow the preset colour');

// Every option of every knob, on every shell.
$max = max(array_map(fn($k) => count($k[1]), Theme::KNOBS));
$bad = [];
for ($i = 0; $i < $max; $i++) {
    $row = [];
    foreach (Theme::KNOBS as $k => [, $opts]) { $keys = array_keys($opts); $row[$k] = $keys[$i % count($keys)]; }
    $presets = array_keys(Theme::PRESETS);
    $row['theme_preset'] = $presets[$i % count($presets)];
    Settings::setMany($row); Settings::flush();
    foreach (['/admin', '/admin/settings', '/checkout/' . $p->public_id] as $pg) {
        $h = $render('GET', $pg, [], ['tab' => 'appearance']);
        if (str_starts_with($h, 'EXC') || !str_contains($h, '</html>') || !str_contains($h, 'data-wl-surface="' . $row['ui_surface'] . '"')) $bad[] = $pg . ' #' . $i . ' ' . substr($h, 0, 120);
    }
    $_SESSION['uid'] = $mid;
    $h = $render('GET', '/portal');
    if (str_starts_with($h, 'EXC') || !str_contains($h, 'data-wl-sidebar="' . $row['ui_sidebar'] . '"')) $bad[] = '/portal #' . $i;
    $_SESSION = [];
    $h = $render('GET', '/');
    if (str_starts_with($h, 'EXC') || !str_contains($h, 'data-wl-hero="' . $row['ui_hero'] . '"')) $bad[] = '/ #' . $i;
    $_SESSION['uid'] = $adminId;
}
ok(!$bad, 'every variation renders on public, portal, admin and checkout' . ($bad ? ' → ' . implode(' | ', $bad) : ''));
Settings::setMany(['theme_preset' => 'emerald', 'brand_color' => '#08a05a'] + array_map(fn($k) => (string) array_key_first($k[1]), Theme::KNOBS));
Settings::flush();
$_SESSION = [];


echo "Webhook controller\n";
$m = User::find($mid);
$r = Payment::create($m, ['amount' => 30, 'currency' => 'USD', 'order_id' => 'ORD-WH'], 'api');
$p3 = $r['payment'];
$raw = json_encode(['tid' => $p3->upstream_tid, 'status' => 'COMPLETED', 'amount' => 30, 'currency' => 'USD', 'metadata' => $p3->public_id, 'timestamp' => time()]);
[$code] = WebhookController::handle($raw, 'bad');
ok($code === 400 && Payment::find((int) $p3->id)->status !== 'COMPLETED', 'forged webhook → 400, nothing credited');
$before = Wallet::balance($mid)['available'];
[$code] = WebhookController::handle($raw, hash_hmac('sha256', $raw, 'sk_live_test'));
ok($code === 200 && Payment::find((int) $p3->id)->status !== 'COMPLETED', 'signed COMPLETED but upstream lookup still open → not credited');
$upstream['payments'][$p3->upstream_tid]['status'] = 'COMPLETED';
[$code, $txt] = WebhookController::handle($raw, hash_hmac('sha256', $raw, 'sk_live_test'));
ok($code === 200 && Payment::find((int) $p3->id)->status === 'COMPLETED', 'signed + confirmed upstream → settled');
ok(eq(Wallet::balance($mid)['available'], $before + 30 - 0.70 - 0.30), 'credited net of 2%+0.10 upstream and 1% ours');
[$code] = WebhookController::handle($raw, hash_hmac('sha256', $raw, 'sk_live_test'));
ok($code === 200 && eq(Wallet::balance($mid)['available'], $before + 29.00), 'replayed webhook credits nothing');
$in = Db::all('SELECT outcome FROM webhook_in ORDER BY id');
ok($in[0]->outcome === 'invalid_signature' && end($in)->outcome === 'already_completed', 'inbound log records outcomes');

echo "Merchant API\n";
$api = function (string $method, string $path, array $body = [], ?string $key = null, array $hdr = []) use ($router): array {
    $_SERVER['REQUEST_METHOD'] = $method; $_SERVER['REQUEST_URI'] = $path; $_POST = $method === 'POST' ? $body : []; $_GET = $method === 'GET' ? $body : [];
    $_SERVER['HTTP_AUTHORIZATION'] = $key !== null ? 'Bearer ' . $key : ''; $_SERVER['HTTP_ACCEPT'] = 'application/json';
    unset($_SERVER['HTTP_IDEMPOTENCY_KEY']); foreach ($hdr as $k => $v) $_SERVER[$k] = $v;
    Auth::reset(); ob_start();
    try { $router->dispatch(); } catch (HttpStop $e) {} catch (Throwable $e) { ob_end_clean(); return ['status' => 'EXC', 'error' => $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine()]; }
    $j = json_decode((string) ob_get_clean(), true);
    return is_array($j) ? $j : ['status' => 'EXC', 'error' => 'non-json'];
};
$m = User::find($mid);
$j = $api('POST', '/api/v1/payment/create', ['amount' => 12.5, 'currency' => 'USD', 'order_id' => 'API-1']);
ok($j['status'] === 'failed', 'API without key → failed');
$j = $api('POST', '/api/v1/payment/create', ['amount' => 12.5, 'currency' => 'USD', 'order_id' => 'API-1'], $m->api_key, ['HTTP_IDEMPOTENCY_KEY' => 'k1']);
ok($j['status'] === 'success' && str_starts_with($j['data']['id'], 'pay_') && str_starts_with($j['data']['checkout_url'], 'https://pay.test/checkout/'), 'API payment/create' . ($j['status'] !== 'success' ? ' → ' . json_encode($j) : ''));
$apiPid = $j['data']['id'] ?? '';
$j2 = $api('POST', '/api/v1/payment/create', ['amount' => 12.5, 'currency' => 'USD', 'order_id' => 'API-1'], $m->api_key, ['HTTP_IDEMPOTENCY_KEY' => 'k1']);
ok(($j2['data']['id'] ?? '') === $apiPid, 'Idempotency-Key replays the same payment');
$j = $api('GET', '/api/v1/payment/lookup', ['id' => $apiPid], $m->api_key);
ok($j['status'] === 'success' && $j['data']['order_id'] === 'API-1', 'API payment/lookup');
$other = User::find($adminId);
$j = $api('GET', '/api/v1/payment/lookup', ['id' => $apiPid], $other->api_key);
ok($j['status'] === 'failed', 'another merchant cannot read it');
$j = $api('GET', '/api/v1/payments', ['limit' => 5], $m->api_key);
ok($j['status'] === 'success' && $j['data']['total'] >= 3, 'API payments list');
$j = $api('GET', '/api/v1/balance', [], $m->api_key);
ok($j['status'] === 'success' && eq($j['data']['available'], Wallet::balance($mid)['available']), 'API balance');
$j = $api('GET', '/api/v1/account', [], $m->api_key);
ok($j['status'] === 'success' && $j['data']['fee_percent'] == 3.0, 'API account shows combined fee');
$j = $api('POST', '/api/v1/payment/cancel', ['id' => $apiPid], $m->api_key);
ok($j['status'] === 'success' && $j['data']['status'] === 'CANCELLED', 'API payment/cancel');
$j = $api('GET', '/api/v1/payout/estimate', ['amount' => 20, 'currency' => 'BTC', 'network' => 'BTC'], $m->api_key);
ok($j['status'] === 'success' && $j['data']['fee'] > 0 && !isset($j['data']['fee_platform']), 'API payout/estimate hides the fee split');
$j = $api('POST', '/api/v1/payout/create', ['amount' => 20, 'currency' => 'BTC', 'network' => 'BTC', 'address' => 'bc1qapipayout00000'], $m->api_key);
ok($j['status'] === 'failed' && str_contains($j['error'], 'wl_wk_'), 'payout/create refuses the API key');
$poCount = Payout::countFor($mid);
$j = $api('POST', '/api/v1/payout/create', ['amount' => 20, 'currency' => 'BTC', 'network' => 'BTC', 'address' => 'bc1qapipayout00000'], 'wl_wk_local', ['HTTP_IDEMPOTENCY_KEY' => 'po1']);
ok($j['status'] === 'success' && $j['data']['status'] === 'PROCESSING', 'API payout/create with withdrawal key' . ($j['status'] !== 'success' ? ' → ' . json_encode($j) : ''));
$poPid = $j['data']['id'] ?? '';
$j2 = $api('POST', '/api/v1/payout/create', ['amount' => 20, 'currency' => 'BTC', 'network' => 'BTC', 'address' => 'bc1qapipayout00000'], 'wl_wk_local', ['HTTP_IDEMPOTENCY_KEY' => 'po1']);
ok(($j2['data']['id'] ?? '') === $poPid && Payout::countFor($mid) === $poCount + 1, 'replayed payout does not send twice');
$j = $api('GET', '/api/v1/payout/lookup', ['id' => $poPid], $m->api_key);
ok($j['status'] === 'success' && $j['data']['id'] === $poPid, 'API payout/lookup');
$j = $api('GET', '/api/v1/methods');
ok($j['status'] === 'success' && $j['data']['count'] === 3, 'public methods');
$j = $api('GET', '/api/v1/rates', ['coin' => 'BTC']);
ok($j['status'] === 'success' && $j['data']['usd_rate'] == 60000, 'public rates');
unset($_SERVER['HTTP_AUTHORIZATION'], $_SERVER['HTTP_ACCEPT']);

echo "Browser flows\n";
$_SESSION = []; Auth::reset();
$csrf = csrf_token();
$html = $render('POST', '/register', ['_csrf' => $csrf, 'name' => 'New', 'email' => 'new@example.com', 'password' => 'password123', 'password2' => 'password123']);
$nu = User::findByEmail('new@example.com');
ok($nu !== null && (int) ($_SESSION['uid'] ?? 0) === (int) $nu->id, 'register creates + signs in' . ($nu ? '' : ' → ' . substr($html, 0, 200)));
$_SESSION = []; Auth::reset(); $csrf = csrf_token();
$html = $render('POST', '/login', ['_csrf' => 'wrong', 'email' => 'new@example.com', 'password' => 'password123']);
ok(empty($_SESSION['uid']) && str_contains($html, 'expired'), 'bad CSRF token → 419 page');
$html = $render('POST', '/login', ['_csrf' => $csrf, 'email' => 'new@example.com', 'password' => 'password123']);
ok((int) ($_SESSION['uid'] ?? 0) === (int) $nu->id, 'login with CSRF token');
$csrf = csrf_token();
$html = $render('POST', '/portal/payments/new', ['_csrf' => $csrf, 'amount' => '15', 'currency' => 'USD', 'description' => 'Test', 'customer_email' => 'buyer@example.com', 'send_email' => '1']);
$np = Db::one('SELECT * FROM payments WHERE user_id = :u ORDER BY id DESC', ['u' => $nu->id]);
ok($np && (float) $np->amount == 15.0 && $np->source === 'portal', 'portal creates a payment');
ok(end(Mailer::$captured)['to'] === 'buyer@example.com', 'customer emailed the pay link');
$_SESSION = []; Auth::reset();
$html = $render('POST', '/checkout/' . $np->public_id . '/coin', ['coin' => 'ETH', 'network' => 'ETH', 'ajax' => '1']);
ok(Payment::find((int) $np->id)->address !== '' && Payment::find((int) $np->id)->coin === 'ETH', 'buyer picks a coin → deposit page');
$html = $render('GET', '/checkout/' . $np->public_id);
ok(str_contains($html, 'bc1qtestaddress000') && str_contains($html, 'id="qr"'), 'deposit page shows address + QR');
$html = $render('GET', '/checkout/' . $np->public_id . '/status');
ok(str_contains($html, '"status":"PENDING"'), 'status endpoint');
$html = $render('POST', '/checkout/' . $np->public_id . '/recheck');
ok(str_contains($html, '"settled":false'), 'recheck endpoint');
$html = $render('GET', '/cron', [], ['key' => 'wrong']);
ok(str_contains($html, 'forbidden'), 'cron refuses a wrong key');
$html = $render('GET', '/cron', [], ['key' => 'cronkey']);
ok(str_contains($html, '"ok":true'), 'cron runs with the right key');


// ═══ 1.2 features ══════════════════════════════════════════════════════════
$lastMail = fn() => end(Mailer::$captured) ?: ['to' => '', 'subject' => '', 'html' => ''];

echo "Schema upgrade\n";
$old = sys_get_temp_dir() . '/wl-smoke-old-' . getmypid() . '.sqlite';
if (is_file($old)) unlink($old);
$pdo = new PDO('sqlite:' . $old);
$pdo->exec("CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT)");
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT)");
$pdo->exec("CREATE TABLE webhook_out (id INTEGER PRIMARY KEY AUTOINCREMENT, url TEXT)");
$pdo = null;
Db::reset(); Settings::flush();
Db::$override = ['dsn' => 'sqlite:' . $old, 'user' => '', 'pass' => ''];
$ran = Migrate::run();
$cols = array_column(array_map(fn($r) => (array) $r, Db::all('PRAGMA table_info(users)')), 'name');
$wcols = array_column(array_map(fn($r) => (array) $r, Db::all('PRAGMA table_info(webhook_out)')), 'name');
ok($ran && in_array('totp_secret', $cols, true) && in_array('test_api_key', $cols, true) && in_array('is_test', $wcols, true), 'a 1.0 database gains the new columns');
ok((int) Db::val("SELECT COUNT(*) FROM sqlite_master WHERE name IN ('test_payments','payment_links','invoices','invoice_items','subscription_plans','subscriptions')") === 6, '… and the new tables');
ok(Migrate::run() === false, 'upgrade runs once');
Db::reset(); Settings::flush();
Db::$override = $mainDb;
unlink($old);

echo "Two-factor\n";
ok(TwoFactor::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 1) === '287082', 'TOTP matches the RFC 6238 test vector');
ok(TwoFactor::base32Decode(TwoFactor::base32Encode('hello world!')) === 'hello world!', 'base32 round-trip');
putenv('WL_APP_KEY=' . str_repeat('ab', 32));
$sealed = TwoFactor::seal('SECRETSECRET');
ok(str_starts_with($sealed, 'v1:') && TwoFactor::open($sealed) === 'SECRETSECRET' && !str_contains($sealed, 'SECRET'), 'secret encrypted at rest with APP_KEY');
$tfId = User::create(['email' => 'twofa@example.com', 'password' => 'password123', 'email_verified' => 1]);
$secret = TwoFactor::newSecret();
ok(TwoFactor::enable($tfId, $secret, '000000') === null || TwoFactor::code($secret) === '000000', 'wrong code does not enable');
$codes = TwoFactor::enable($tfId, $secret, TwoFactor::code($secret));
$tu = User::find($tfId);
ok(is_array($codes) && count($codes) === 10 && TwoFactor::enabled($tu) && str_starts_with((string) $tu->totp_secret, 'v1:'), 'enable → 10 backup codes, sealed secret');
$_SESSION = []; Auth::reset(); $csrf = csrf_token();
$render('POST', '/login', ['_csrf' => $csrf, 'email' => 'twofa@example.com', 'password' => 'password123']);
ok(empty($_SESSION['uid']) && (int) ($_SESSION['2fa_pending']['uid'] ?? 0) === $tfId, 'password alone does not sign in');
$html = $render('POST', '/login/2fa', ['_csrf' => csrf_token(), 'code' => '111111']);
ok(empty($_SESSION['uid']) && str_contains($html, 'did not work'), 'wrong code refused');
$render('POST', '/login/2fa', ['_csrf' => csrf_token(), 'code' => TwoFactor::code($secret)]);
ok((int) ($_SESSION['uid'] ?? 0) === $tfId && empty($_SESSION['2fa_pending']), 'right code signs in');
ok(TwoFactor::verifyLogin(User::find($tfId), TwoFactor::code($secret)) === false, 'the same code cannot be replayed');
ok(TwoFactor::verifyLogin(User::find($tfId), strtoupper($codes[3])) === true && TwoFactor::verifyLogin(User::find($tfId), $codes[3]) === false, 'backup code works once');
ok(TwoFactor::backupLeft(User::find($tfId)) === 9, 'used backup code is removed');
$html = $render('GET', '/portal/settings');
ok(str_contains($html, 'id="security"') && str_contains($html, '9 backup codes left'), 'settings shows 2FA status');
$_SESSION = ['uid' => $adminId]; Auth::reset();
$render('POST', '/admin/merchants/' . $tfId, ['_csrf' => csrf_token(), 'action' => 'reset_2fa']);
ok(!TwoFactor::enabled(User::find($tfId)), 'admin can reset a user\'s 2FA');
Settings::set('require_admin_2fa', '1');
$html = $render('GET', '/admin');
ok(!str_contains($html, 'Volume · last 30 days') && str_contains(implode(' ', array_column($_SESSION['flash'] ?? [], 1)) . json_encode($_SESSION['flash'] ?? []), 'Two-factor authentication is required'), 'admins without 2FA are sent to set it up');
Settings::set('require_admin_2fa', '0'); unset($_SESSION['flash']);

echo "Test mode\n";
$m = User::find($mid);
$tk = User::testKey($m);
$callsBefore = count($upstream['calls']);
$balBefore = Wallet::balance($mid)['available'];
$j = $api('POST', '/api/v1/payment/create', ['amount' => 20, 'currency' => 'USD', 'order_id' => 'T-1', 'webhook_url' => 'https://example.com/hook'], $tk);
ok(($j['status'] ?? '') === 'success' && str_starts_with($j['data']['id'], 'tpay_') && $j['data']['test'] === true, 'test key creates a test payment' . (($j['status'] ?? '') !== 'success' ? ' → ' . json_encode($j) : ''));
$tpid = $j['data']['id'] ?? '';
ok(count($upstream['calls']) === $callsBefore && !Db::one('SELECT id FROM payments WHERE public_id = :p', ['p' => $tpid]), 'nothing reaches upstream or the payments table');
$j = $api('GET', '/api/v1/payment/lookup', ['id' => $tpid], $m->api_key);
ok(($j['status'] ?? '') === 'failed', 'live key cannot read a test payment');
$j = $api('GET', '/api/v1/balance', [], $tk);
ok(($j['status'] ?? '') === 'failed', 'test key refused on money endpoints');
$j = $api('POST', '/api/v1/payment/test-complete', ['id' => $tpid, 'status' => 'COMPLETED'], $m->api_key);
ok(($j['status'] ?? '') === 'failed', 'test-complete refuses the live key');
$j = $api('POST', '/api/v1/payment/test-complete', ['id' => $tpid, 'status' => 'COMPLETED'], $tk);
ok(($j['data']['status'] ?? '') === 'COMPLETED' && isset($j['data']['net']), 'test-complete drives the status');
$wh = Db::one('SELECT * FROM webhook_out WHERE is_test = 1 ORDER BY id DESC');
ok($wh && json_decode($wh->payload, true)['test'] === true && $wh->event === 'payment.completed', 'test webhook queued with "test": true');
ok(eq(Wallet::balance($mid)['available'], $balBefore), 'balance untouched by test payments');
$j = $api('GET', '/api/v1/payments', [], $tk);
ok(($j['data']['total'] ?? 0) >= 1 && str_starts_with($j['data']['items'][0]['id'], 'tpay_'), 'test key lists test payments only');
$j = $api('POST', '/api/v1/payment/create', ['amount' => 5, 'currency' => 'USD'], $tk);
$tp2 = $j['data']['id'];
$_SESSION = []; Auth::reset();
$html = $render('GET', '/checkout/' . $tp2);
ok(str_contains($html, 'wl-test-ribbon') && str_contains($html, 'Simulate a successful payment'), 'test checkout offers simulated outcomes');
$render('POST', '/checkout/' . $tp2 . '/simulate', ['_csrf' => csrf_token(), 'outcome' => 'paid']);
ok(TestPayment::findByPublicId($tp2)->status === 'COMPLETED', 'simulate → completed');
Settings::set('feature_test_mode', '0');
$j = $api('POST', '/api/v1/payment/create', ['amount' => 5, 'currency' => 'USD'], $tk);
ok(($j['status'] ?? '') === 'failed', 'switching test mode off refuses test keys');
Settings::set('feature_test_mode', '1');

echo "Payment links & donations\n";
$m = User::find($mid);
[$ld, $le] = PaymentLink::clean(['kind' => 'link', 'title' => 'Consulting hour', 'amount_type' => 'fixed', 'amount' => '120', 'currency' => 'USD', 'collect_email' => '1']);
$lid = PaymentLink::create($m, $ld);
$link = PaymentLink::find($lid);
ok($le === null && preg_match('/^consulting-hour-[a-f0-9]{6}$/', $link->slug) === 1, 'link created with a readable slug');
$html = $render('GET', '/l/' . $link->slug);
ok(str_contains($html, 'Consulting hour') && str_contains($html, '120.00'), 'public link page renders');
$render('POST', '/l/' . $link->slug, ['_csrf' => csrf_token(), 'email' => 'fan@example.com']);
$lp = Db::one('SELECT * FROM payments WHERE metadata = :m ORDER BY id DESC', ['m' => $link->public_id]);
ok($lp && (float) $lp->amount === 120.0 && $lp->source === 'link' && $lp->customer_email === 'fan@example.com', 'paying a link mints a normal payment');
[$dd] = PaymentLink::clean(['kind' => 'donation', 'title' => 'Keep the lights on', 'currency' => 'EUR', 'suggested' => '3, 7,15']);
$don = PaymentLink::find(PaymentLink::create($m, $dd));
ok($don->amount === null && $don->suggested === '3,7,15', 'donation page stores suggested amounts');
$html = $render('GET', '/donate/' . $don->slug);
ok(str_contains($html, 'Keep the lights on') && str_contains($html, 'value="7"'), 'donation page renders suggestions');
$render('POST', '/donate/' . $don->slug, ['_csrf' => csrf_token(), 'amount' => 'custom', 'custom_amount' => '9,50', 'name' => 'Ann', 'message' => 'Thanks!']);
$dp = Db::one('SELECT * FROM payments WHERE metadata = :m ORDER BY id DESC', ['m' => $don->public_id]);
ok($dp && (float) $dp->amount === 9.5 && $dp->currency === 'EUR' && str_contains($dp->description, 'Ann: Thanks!'), 'custom donation amount + message');
$html = $render('POST', '/donate/' . $don->slug, ['_csrf' => csrf_token(), 'amount' => 'custom', 'custom_amount' => '0.10']);
ok(str_contains($html, 'Minimum amount is $1.00') && str_contains($html, '0.10 EUR'), 'a EUR donation below the USD site minimum is refused on its USD value');
PaymentLink::update($link, ['active' => 0]);
$html = $render('GET', '/l/' . $link->slug);
ok(str_contains($html, 'not accepting payments'), 'paused link stops taking payments');
Settings::set('feature_donations', '0');
$html = $render('GET', '/donate/' . $don->slug);
ok(str_contains($html, '404'), 'donations switched off → 404');
Settings::set('feature_donations', '1');

echo "Invoices\n";
$m = User::find($mid);
[$idata, $items, $ierr] = Invoice::clean(['customer_name' => 'Globex', 'customer_email' => 'ap@globex.example', 'currency' => 'USD', 'due_date' => '2030-01-31',
    'item_desc' => ['Design', 'Hosting', ''], 'item_qty' => ['2', '1', ''], 'item_price' => ['150', '19.99', '']]);
ok($ierr === null && $idata['total'] === '319.99' && count($items) === 2, 'lines and total computed');
$invId = Invoice::create($m, $idata, $items);
$inv = Invoice::find($invId);
ok(str_starts_with($inv->number, 'INV-') && $inv->status === 'draft', 'invoice numbered, starts as draft');
$html = $render('GET', '/i/' . $inv->token);
ok(str_contains($html, '404'), 'drafts are not public');
Invoice::send($inv);
$inv = Invoice::find($invId);
$mail = $lastMail();
ok($inv->status === 'open' && $mail['to'] === 'ap@globex.example' && str_contains($mail['html'], '/i/' . $inv->token), 'send → customer emailed the hosted invoice');
$html = $render('GET', '/i/' . $inv->token);
ok(str_contains($html, 'Globex') && str_contains($html, '319.99') && str_contains($html, 'Pay 319.99 USD'), 'hosted invoice page');
$render('POST', '/i/' . $inv->token . '/pay', ['_csrf' => csrf_token()]);
$inv = Invoice::find($invId);
$ip = Payment::find((int) $inv->payment_id);
ok($ip && $ip->source === 'invoice' && (float) $ip->amount === 319.99 && $ip->metadata === $inv->public_id, 'pay mints the invoice payment');
$render('POST', '/i/' . $inv->token . '/pay', ['_csrf' => csrf_token()]);
ok((int) Invoice::find($invId)->payment_id === (int) $ip->id, 'paying again reuses the open payment');
Payment::settle((int) $ip->id, 319.99, 'test');
ok(Invoice::find($invId)->status === 'paid', 'settled payment marks the invoice paid');
ok(Invoice::void(Invoice::find($invId)) === false, 'a paid invoice cannot be voided');

echo "Subscriptions\n";
$m = User::find($mid);
$pr = Subscription::createPlan($m, ['name' => 'Pro', 'amount' => '29', 'currency' => 'USD', 'interval_unit' => 'month', 'interval_count' => '1']);
$plan = Db::one('SELECT * FROM subscription_plans WHERE id = :i', ['i' => $pr['id']]);
$sr = Subscription::subscribe($m, $plan, ['customer_email' => 'sub@example.com', 'customer_name' => 'Sam']);
$before = (int) Db::val('SELECT COUNT(*) FROM invoices');
$billed = Subscription::runDue();
$sub = Db::one('SELECT * FROM subscriptions WHERE id = :i', ['i' => $sr['id']]);
ok($billed === 1 && (int) Db::val('SELECT COUNT(*) FROM invoices') === $before + 1 && $lastMail()['to'] === 'sub@example.com', 'due subscription raises + emails an invoice');
ok(strtotime($sub->next_billing_at . ' UTC') > time() + 27 * 86400, 'next billing moves a month ahead');
ok(Subscription::runDue() === 0, 'a period is never billed twice');
$sinv = Invoice::find((int) $sub->last_invoice_id);
ok($sinv && (int) $sinv->subscription_id === (int) $sub->id && (float) $sinv->total === 29.0 && $sinv->status === 'open', 'the invoice is linked and open');

echo "Point of sale\n";
$_SESSION = ['uid' => $mid]; Auth::reset();
$html = $render('POST', '/portal/pos', ['_csrf' => csrf_token(), 'amount' => '12.40', 'currency' => 'USD', 'note' => 'Latte'], []);
$pj = json_decode($html, true);
ok(($pj['status'] ?? '') === 'success' && str_contains($pj['data']['checkout_url'], '/checkout/pay_'), 'till creates a payment + checkout URL' . (($pj['status'] ?? '') !== 'success' ? ' → ' . substr($html, 0, 200) : ''));
ok(Payment::findByPublicId($pj['data']['id'] ?? '')->source === 'pos', 'source recorded as pos');

echo "Portal & admin pages (1.2)\n";
foreach (['/portal/links', '/portal/links/' . $link->public_id, '/portal/invoices', '/portal/invoices/new', '/portal/invoices/' . $inv->public_id, '/portal/subscriptions', '/portal/pos', '/portal/plugins', '/portal/developers', '/portal/settings'] as $pg) {
    $html = $render('GET', $pg);
    ok(!str_starts_with($html, 'EXC') && str_contains($html, '</html>'), 'renders ' . $pg . (str_starts_with($html, 'EXC') ? ' → ' . $html : ''));
}
$html = $render('GET', '/portal');
ok(str_contains($html, 'Payment links') && str_contains($html, 'Point of sale') && str_contains($html, 'Shop plugins'), 'portal nav lists the modules');
Settings::set('feature_pos', '0');
$html = $render('GET', '/portal');
ok(!str_contains($html, 'Point of sale'), 'switched-off modules leave the nav');
Settings::set('feature_pos', '1');
$_SESSION = ['uid' => $adminId]; Auth::reset();
$html = $render('GET', '/admin/settings', [], ['tab' => 'features']);
ok(str_contains($html, 'Require two-factor for admins') && str_contains($html, 'Shop plugins'), 'admin Features tab renders');
$render('POST', '/admin/settings', ['_csrf' => csrf_token(), 'action' => 'features', 'feature_links' => '1', 'default_lang' => 'de', 'update_check' => '1']);
Settings::flush();
ok(!feature('invoices') && feature('links') && setting('default_lang') === 'de', 'features saved');
Settings::setMany(['feature_invoices' => '1', 'feature_donations' => '1', 'feature_subscriptions' => '1', 'feature_pos' => '1', 'feature_test_mode' => '1', 'feature_plugins' => '1', 'default_lang' => 'auto']);

echo "Translations\n";
$en = Lang::strings('en');
$bad = [];
foreach (array_keys(Lang::LANGS) as $code) {
    $f = WL_APP . '/lang/' . $code . '.php';
    $raw = is_file($f) ? include $f : [];
    if (array_diff_key($en, $raw) || array_diff_key($raw, $en)) $bad[] = $code . ' keys';
    foreach ($en as $k => $v) {
        preg_match_all('/:[a-z]+/', $v, $a); preg_match_all('/:[a-z]+/', (string) ($raw[$k] ?? ''), $b);
        $a = array_unique($a[0]); $b = array_unique($b[0]); sort($a); sort($b);
        if ($a !== $b) $bad[] = $code . ':' . $k;
    }
}
ok(!$bad, 'all 10 languages have every key and keep every :placeholder' . ($bad ? ' → ' . implode(', ', array_slice($bad, 0, 5)) : ''));
ok(Lang::fromHeader('de-DE,de;q=0.9,en;q=0.8') === 'de' && Lang::fromHeader('ja,xx;q=0.5') === 'en' && Lang::fromHeader('fr;q=0.4, es;q=0.8') === 'es', 'Accept-Language negotiation');
$_SESSION = []; Auth::reset();
$html = $render('GET', '/l/' . PaymentLink::find($lid)->slug, [], ['lang' => 'de']);
ok(str_contains($html, 'lang="de"') && str_contains($html, 'nimmt gerade keine Zahlungen an'), '?lang=de renders German');
$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'es-ES,es;q=0.9';
$html = $render('GET', '/i/' . Invoice::find($invId)->token);
ok(str_contains($html, 'Pagada el'), 'browser language picks Spanish');
unset($_SERVER['HTTP_ACCEPT_LANGUAGE']);
$html = $render('GET', '/checkout/' . $p->public_id, [], ['lang' => 'zh']);
ok(str_contains($html, '安全的加密货币支付'), 'checkout footer translated (zh)');

echo "Updates & custom code\n";
Updater::$fetcher = fn($u) => json_encode(['version' => '9.9.9', 'released' => '2031-01-01', 'url' => 'https://example.com/dl', 'notes' => ['Shiny <b>new</b> thing']]);
$l = Updater::check(true);
ok($l['version'] === '9.9.9' && Updater::available() !== null && $l['notes'][0] === 'Shiny new thing', 'newer manifest → update available (notes stripped)');
$_SESSION = ['uid' => $adminId]; Auth::reset();
$html = $render('GET', '/admin');
ok(str_contains($html, 'Version 9.9.9 is available'), 'admin banner shows the update');
Updater::$fetcher = fn($u) => 'not json';
Updater::check(true);
ok(Updater::latest()['version'] === '9.9.9', 'a broken manifest keeps the last good answer');
Settings::set('update_check', '0');
ok(Updater::available() === null, 'switching checks off hides the banner');
Settings::set('update_check', '1');
Settings::set('update_cache', json_encode(['version' => WL_VERSION, 'released' => '', 'url' => '', 'notes' => []]));
ok(Updater::available() === null, 'no banner when up to date');
$render('POST', '/admin/settings', ['_csrf' => csrf_token(), 'action' => 'custom_code', 'custom_css' => 'body{outline:0}</style><script>x</script>', 'custom_head_html' => '<meta name="x-test" content="1">', 'custom_footer_html' => '<!-- tail -->']);
Settings::flush();
$_SESSION = []; Auth::reset();
$html = $render('GET', '/');
ok(str_contains($html, 'body{outline:0}') && !str_contains($html, '</style><script>x') && str_contains($html, '<meta name="x-test" content="1">') && str_contains($html, '<!-- tail -->'), 'custom CSS/HTML injected, CSS cannot close its tag');
Settings::setMany(['custom_css' => '', 'custom_head_html' => '', 'custom_footer_html' => '']);

echo "Links / invoices / subscriptions API\n";
$m = User::find($mid); $k = $m->api_key; $_SESSION = [];
$j = $api('POST', '/api/v1/link/create', ['title' => 'API hour', 'amount' => 80, 'currency' => 'USD'], $k, ['HTTP_IDEMPOTENCY_KEY' => 'l1']);
$alink = $j['data']['id'] ?? '';
ok(($j['status'] ?? '') === 'success' && str_starts_with($alink, 'plink_') && $j['data']['amount'] == 80 && str_contains($j['data']['url'], '/l/api-hour-'), 'link/create → fixed-price link with a shareable url' . (($j['status'] ?? '') !== 'success' ? ' → ' . ($j['error'] ?? '') : ''));
$j2 = $api('POST', '/api/v1/link/create', ['title' => 'API hour', 'amount' => 80, 'currency' => 'USD'], $k, ['HTTP_IDEMPOTENCY_KEY' => 'l1']);
ok(($j2['data']['id'] ?? '') === $alink && (int) Db::val("SELECT COUNT(*) FROM payment_links WHERE title = 'API hour'") === 1, 'link/create is idempotent');
$j = $api('POST', '/api/v1/link/create', ['kind' => 'donation', 'title' => 'Tip jar', 'suggested' => [2, 4, 8]], $k);
ok(($j['data']['kind'] ?? '') === 'donation' && $j['data']['amount'] === null && $j['data']['suggested'] == [2, 4, 8], 'donation page via API with suggested amounts');
$j = $api('POST', '/api/v1/link/create', ['amount' => 5], $k);
ok(($j['status'] ?? '') === 'failed' && str_contains($j['error'] ?? '', 'title'), 'missing title → 422');
$j = $api('POST', '/api/v1/link/update', ['id' => $alink, 'active' => false, 'title' => 'API hour (paused)'], $k);
ok(($j['data']['active'] ?? true) === false && $j['data']['title'] === 'API hour (paused)' && $j['data']['amount'] == 80, 'link/update pauses + renames, keeps the rest');
$j = $api('GET', '/api/v1/link/lookup', ['id' => $alink], $other->api_key);
ok(($j['status'] ?? '') === 'failed', "another merchant's link is a 404");
$j = $api('GET', '/api/v1/links', ['kind' => 'donation'], $k);
ok(($j['data']['total'] ?? 0) >= 2 && array_unique(array_column($j['data']['items'], 'kind')) === ['donation'], 'links list filters by kind');
Settings::set('feature_links', '0'); Settings::set('feature_donations', '0');
$j = $api('GET', '/api/v1/links', [], $k);
ok(($j['status'] ?? '') === 'failed' && str_contains($j['error'] ?? '', 'switched off'), 'links API follows the feature switch');
Settings::set('feature_links', '1'); Settings::set('feature_donations', '1');

$j = $api('POST', '/api/v1/invoice/create', ['customer_email' => 'api@client.example', 'customer_name' => 'Client', 'currency' => 'USD',
    'items' => [['description' => 'Build', 'quantity' => 2, 'unit_price' => 100], ['description' => 'Support', 'unit_price' => 25.5]], 'send' => true], $k, ['HTTP_IDEMPOTENCY_KEY' => 'i1']);
$ainv = $j['data']['id'] ?? '';
ok(($j['status'] ?? '') === 'success' && $j['data']['total'] == 225.5 && $j['data']['status'] === 'open' && count($j['data']['items']) === 2, 'invoice/create with items + send' . (($j['status'] ?? '') !== 'success' ? ' → ' . ($j['error'] ?? '') : ''));
ok($lastMail()['to'] === 'api@client.example' && str_contains($j['data']['url'], '/i/'), 'customer emailed the hosted invoice');
$j2 = $api('POST', '/api/v1/invoice/create', ['customer_email' => 'api@client.example', 'items' => [['description' => 'Build', 'unit_price' => 100]], 'send' => true], $k, ['HTTP_IDEMPOTENCY_KEY' => 'i1']);
ok(($j2['data']['id'] ?? '') === $ainv, 'invoice/create is idempotent');
$j = $api('POST', '/api/v1/invoice/create', ['items' => [['description' => 'X', 'unit_price' => 5]], 'send' => true], $k);
ok(($j['status'] ?? '') === 'failed' && str_contains($j['error'] ?? '', 'customer_email'), 'send without an email is refused');
$j = $api('POST', '/api/v1/invoice/create', ['items' => 'nope'], $k);
ok(($j['status'] ?? '') === 'failed', 'bad items → 422');
$j = $api('POST', '/api/v1/invoice/create', ['items' => [['description' => 'Draft line', 'unit_price' => 10]]], $k);
$dinv = $j['data']['id'] ?? '';
ok(($j['data']['status'] ?? '') === 'draft', 'without send it stays a draft');
$j = $api('POST', '/api/v1/invoice/send', ['id' => $dinv, 'email' => false], $k);
ok(($j['data']['status'] ?? '') === 'open' && ($j['data']['emailed'] ?? true) === false, 'invoice/send email=false opens without emailing');
$j = $api('POST', '/api/v1/invoice/void', ['id' => $dinv], $k);
ok(($j['data']['status'] ?? '') === 'void', 'invoice/void');
$j = $api('POST', '/api/v1/invoice/void', ['id' => $dinv], $k);
ok(($j['status'] ?? '') === 'failed', 'voiding twice → 409');
$ai = Invoice::findOwned($mid, $ainv);
$render('POST', '/i/' . $ai->token . '/pay', ['_csrf' => csrf_token()]);
$ai = Invoice::find((int) $ai->id);
Db::update('payments', ['status' => 'COMPLETED', 'completed_at' => now()], 'id = :id', ['id' => (int) $ai->payment_id]);
$j = $api('GET', '/api/v1/invoice/lookup', ['id' => $ainv], $k);
ok(($j['data']['status'] ?? '') === 'paid' && str_starts_with((string) $j['data']['payment_id'], 'pay_'), 'invoice/lookup reports paid once its payment completed');
$j = $api('GET', '/api/v1/invoices', ['status' => 'paid'], $k);
ok(in_array($ainv, array_column($j['data']['items'] ?? [], 'id'), true), 'invoices list filters by status');
$j = $api('GET', '/api/v1/invoice/lookup', ['id' => $ainv], $other->api_key);
ok(($j['status'] ?? '') === 'failed', "another merchant's invoice is a 404");

$j = $api('POST', '/api/v1/subscription/plan/create', ['name' => 'API weekly', 'amount' => 7, 'interval_unit' => 'week'], $k);
$aplan = $j['data']['id'] ?? '';
ok(str_starts_with($aplan, 'plan_') && ($j['data']['summary'] ?? '') === '7.00 USD every week', 'plan/create');
$j = $api('POST', '/api/v1/subscription/plan/create', ['name' => 'Bad', 'amount' => 7, 'interval_unit' => 'fortnight'], $k);
ok(($j['status'] ?? '') === 'failed', 'unknown interval → 422');
$j = $api('POST', '/api/v1/subscription/create', ['plan_id' => $aplan, 'customer_email' => 'weekly@example.com', 'start_date' => gmdate('Y-m-d', time() + 5 * 86400)], $k, ['HTTP_IDEMPOTENCY_KEY' => 's1']);
$asub = $j['data']['id'] ?? '';
ok(str_starts_with($asub, 'sub_') && ($j['data']['plan']['id'] ?? '') === $aplan && str_starts_with((string) $j['data']['next_billing_at'], gmdate('Y-m-d', time() + 5 * 86400)), 'subscription/create with a start date');
$j2 = $api('POST', '/api/v1/subscription/create', ['plan_id' => $aplan, 'customer_email' => 'weekly@example.com'], $k, ['HTTP_IDEMPOTENCY_KEY' => 's1']);
ok(($j2['data']['id'] ?? '') === $asub, 'subscription/create is idempotent');
$j = $api('POST', '/api/v1/subscription/create', ['plan_id' => $aplan, 'customer_email' => 'nope'], $k);
ok(($j['status'] ?? '') === 'failed', 'bad customer email → 422');
$j = $api('GET', '/api/v1/subscription/plans', [], $k);
$row = array_values(array_filter($j['data']['items'] ?? [], fn($p) => $p['id'] === $aplan))[0] ?? [];
ok(($row['subscribers'] ?? 0) === 1, 'plans list counts subscribers');
$j = $api('POST', '/api/v1/subscription/plan/update', ['id' => $aplan, 'active' => false], $k);
ok(($j['data']['active'] ?? true) === false, 'plan archived');
$j = $api('POST', '/api/v1/subscription/create', ['plan_id' => $aplan, 'customer_email' => 'late@example.com'], $k);
ok(($j['status'] ?? '') === 'failed' && str_contains($j['error'] ?? '', 'archived'), 'archived plan takes no new subscribers');
$j = $api('POST', '/api/v1/subscription/cancel', ['id' => $asub], $k);
ok(($j['data']['status'] ?? '') === 'cancelled' && $j['data']['next_billing_at'] === null, 'subscription/cancel');
$j = $api('POST', '/api/v1/subscription/cancel', ['id' => $asub], $k);
ok(($j['status'] ?? '') === 'failed', 'cancelling twice → 409');
$j = $api('GET', '/api/v1/subscriptions', ['status' => 'cancelled'], $k);
ok(in_array($asub, array_column($j['data']['items'] ?? [], 'id'), true), 'subscriptions list filters by status');
$j = $api('GET', '/api/v1/subscriptions', [], 'wl_test_' . str_repeat('x', 10));
ok(($j['status'] ?? '') === 'failed', 'module API refuses test keys');

echo "OpenAPI & Postman\n";
$_SESSION = [];
$raw = $render('GET', '/openapi.json');
$spec = json_decode($raw, true);
ok(($spec['openapi'] ?? '') === '3.1.0' && ($spec['info']['title'] ?? '') === setting('site_title') . ' API' && $spec['servers'][0]['url'] === abs_url('/api/v1'), 'openapi.json branded for this site');
$want = ['/payment/create', '/payments', '/payout/create', '/links', '/link/create', '/invoice/create', '/invoice/send', '/subscription/create', '/subscription/plan/create', '/methods', '/rates'];
ok(!array_diff($want, array_keys($spec['paths'] ?? [])), 'spec covers every endpoint group');
$routes = [];
foreach (preg_split('/\n/', file_get_contents(WL_APP . '/routes.php')) as $line) if (preg_match("~->(get|post)\('/api/v1(/[^']+)'~", $line, $mm)) $routes[] = strtoupper($mm[1]) . ' ' . $mm[2];
$documented = [];
foreach ($spec['paths'] as $pth => $ms) foreach (array_keys($ms) as $mt) $documented[] = strtoupper($mt) . ' ' . $pth;
sort($routes); sort($documented);
ok($routes === $documented, 'every API route is in the spec and nothing else' . ($routes !== $documented ? ' → missing ' . implode(', ', array_diff($routes, $documented)) . ' extra ' . implode(', ', array_diff($documented, $routes)) : ''));
$refs = [];
array_walk_recursive($spec, function ($v, $key) use (&$refs) { if ($key === '$ref') $refs[] = $v; });
$broken = array_filter(array_unique($refs), function ($r) use ($spec) {
    $node = $spec; foreach (array_slice(explode('/', $r), 1) as $seg) { if (!is_array($node) || !array_key_exists($seg, $node)) return true; $node = $node[$seg]; } return false;
});
ok(!$broken, 'every $ref resolves' . ($broken ? ' → ' . implode(', ', $broken) : ''));
ok($spec['paths']['/payout/create']['post']['security'] === [['WithdrawalKey' => []]] && $spec['paths']['/methods']['get']['security'] === [], 'payouts need the withdrawal key; coins are public');
ok(!preg_match('/cryptopayr/i', $raw), 'no upstream brand in the spec');
Settings::set('feature_invoices', '0');
$spec2 = json_decode($render('GET', '/openapi.json'), true);
ok(!isset($spec2['paths']['/invoice/create']) && isset($spec2['paths']['/links']), 'switched-off modules drop out of the spec');
Settings::set('feature_invoices', '1');
$yaml = $render('GET', '/openapi.yaml');
ok(str_starts_with($yaml, 'openapi: "3.1.0"') && str_contains($yaml, "\n  \"/payment/create\":\n    post:\n") && str_contains($yaml, '"200":'), 'openapi.yaml renders');
$badIndent = array_filter(explode("\n", trim($yaml)), fn($l) => (strlen($l) - strlen(ltrim($l, ' '))) % 2 !== 0);
ok(!$badIndent, 'yaml indentation is consistent');
$pm = json_decode($render('GET', '/postman.json'), true);
$names = []; foreach ($pm['item'] ?? [] as $folder) foreach ($folder['item'] as $it) $names[] = $it['request']['method'] . ' ' . substr($it['request']['url']['raw'], strlen('{{baseUrl}}'));
ok(($pm['info']['schema'] ?? '') === 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json' && count($names) === count($documented), 'postman collection has every request');
ok(in_array('POST /invoice/create', $names, true) && ($pm['variable'][1]['value'] ?? '') === 'wl_live_YOUR_KEY', 'anonymous download has placeholder keys');
$_SESSION = ['uid' => $mid];
$pm = json_decode($render('GET', '/postman.json'), true);
ok(($pm['variable'][1]['value'] ?? '') === User::find($mid)->api_key, "a signed-in merchant's collection has their key filled in");
$html = $render('GET', '/docs');
ok(str_contains($html, '/postman.json') && str_contains($html, 'id="invoices"') && str_contains($html, 'id="subscriptions"') && str_contains($html, 'id="links"'), 'docs link the spec and cover the new endpoints');
$_SESSION = [];

echo "Shop plugins\n";
$bad = [];
foreach (array_keys(PluginBuilder::PLUGINS) as $type) {
    $zf = PluginBuilder::build($type);
    $z = new ZipArchive(); $z->open($zf);
    for ($i = 0; $i < $z->numFiles; $i++) {
        $name = $z->getNameIndex($i); $body = (string) $z->getFromIndex($i);
        if (str_contains($name . $body, '{{')) $bad[] = $name . ' has a placeholder';
        if (str_ends_with($name, '.php')) { try { token_get_all($body, TOKEN_PARSE); } catch (ParseError $e) { $bad[] = $name . ': ' . $e->getMessage(); } }
    }
    $names = []; for ($i = 0; $i < $z->numFiles; $i++) $names[] = $z->getNameIndex($i);
    $z->close(); unlink($zf);
    if ($type === 'woocommerce' && !in_array('acme-pay-woocommerce/acme-pay-woocommerce.php', $names, true)) $bad[] = 'woo main file missing: ' . implode(',', $names);
    if ($type === 'whmcs' && !in_array('modules/gateways/callback/acme_pay.php', $names, true)) $bad[] = 'whmcs callback missing';
}
ok(!$bad, 'WooCommerce / WHMCS / PHP zips branded for this site and valid PHP' . ($bad ? ' → ' . implode(' | ', $bad) : ''));
ok(str_contains(file_get_contents('zip://' . ($zf = PluginBuilder::build('php')) . '#acme-pay-php/AcmePayClient.php'), "const BASE = 'https://pay.test'"), 'PHP client points at this site');
unlink($zf);
$evil = PluginBuilder::names("Evil */ ?><?php system('id'); /*");
ok(!str_contains($evil['{{BRAND}}'], '*/') && !str_contains($evil['{{BRAND}}'], '?>') && !str_contains($evil['{{BRAND}}'], '<?'), 'a hostile site title cannot break out of plugin code');
$saved = Settings::get('site_url');
Settings::set('site_url', "https://pay.test/'.system('id').'");
ok(PluginBuilder::names()['{{BASE}}'] === 'https://example.com', 'a hostile site URL is not embedded');
Settings::set('site_url', (string) $saved);
$_SESSION = ['uid' => $mid]; Auth::reset();
Settings::set('feature_plugins', '0');
$html = $render('GET', '/portal/plugins/woocommerce');
ok(str_contains($html, '404'), 'plugin downloads follow the feature switch');
Settings::set('feature_plugins', '1');
$_SESSION = [];

echo "Checkup fixes (1.2.1)\n";
$m = User::find($mid); $k = $m->api_key; $_SESSION = [];
// Accepted underpayment: credited only the share that arrived, like upstream.
$r = Payment::create($m, ['amount' => 100, 'currency' => 'USD', 'order_id' => 'UNDER-1'], 'api'); $up = $r['payment'];
Payment::prepareDeposit($up, 'BTC', 'BTC');
$upstream['payments'][$up->upstream_tid]['coin']['received'] = 0.475;   // of 0.5 expected
$upstream['payments'][$up->upstream_tid]['status'] = 'COMPLETED';
$before = Wallet::balance($mid)['available'];
$up = Payment::sync(Payment::find((int) $up->id), true);
ok($up->status === 'COMPLETED' && eq($up->amount_usd, 95) && eq(Wallet::balance($mid)['available'] - $before, 95 - 1.9 - 0.10 - 0.95), 'accepted underpayment credits 95% of the order, not 100%');
// Late deposit after local expiry is still picked up.
$r = Payment::create($m, ['amount' => 40, 'currency' => 'USD', 'order_id' => 'LATE-1'], 'api'); $lp = $r['payment'];
Payment::prepareDeposit($lp, 'BTC', 'BTC');
Payment::finish((int) $lp->id, 'EXPIRED');
$upstream['payments'][$lp->upstream_tid]['coin']['received'] = 0.5;
$upstream['payments'][$lp->upstream_tid]['status'] = 'COMPLETED';
Db::update('payments', ['last_checked_at' => gmdate('Y-m-d H:i:s', time() - 3600)], 'id = :id', ['id' => (int) $lp->id]);
$before = Wallet::balance($mid)['available'];
Payment::reconcileOpen(60);
$lp = Payment::find((int) $lp->id);
ok($lp->status === 'COMPLETED' && (int) $lp->credited === 1 && Wallet::balance($mid)['available'] > $before, 'a deposit confirming after local expiry is credited by the cron');
// Cancel is refused once a deposit arrived upstream, and the payment stays open.
$r = Payment::create($m, ['amount' => 30, 'currency' => 'USD', 'order_id' => 'CANCEL-1'], 'api'); $cp = $r['payment'];
Payment::prepareDeposit($cp, 'BTC', 'BTC');
$upstream['payments'][$cp->upstream_tid]['coin']['received'] = 0.1;
$cr = Payment::cancel(Payment::find((int) $cp->id));
ok(!$cr['ok'] && Payment::find((int) $cp->id)->status === 'PENDING', 'cancel refused upstream after a deposit → not marked cancelled locally');
// Upstream answering PENDING past the window keeps it open (no local expiry).
Db::update('payments', ['expires_at' => gmdate('Y-m-d H:i:s', time() - 3600)], 'id = :id', ['id' => (int) $cp->id]);
Payment::reconcileOpen(60);
ok(Payment::find((int) $cp->id)->status === 'PENDING', 'no local expiry while upstream still reports the payment open');

// USD limits on other currencies use upstream's USD value.
Settings::set('max_payment_usd', '1000');
$r = Payment::create($m, ['amount' => 950, 'currency' => 'EUR'], 'api');
ok(!$r['ok'] && str_contains($r['error'], 'Maximum amount is $1,000.00') && str_contains($r['error'], '950.00 EUR'), 'EUR 950 (≈ $1,045) is over a $1,000 maximum');
$r = Payment::create($m, ['amount' => 900, 'currency' => 'EUR'], 'api');
ok($r['ok'], 'EUR 900 (≈ $990) is within it');
Settings::set('max_payment_usd', '100000');
$r = Payment::create($m, ['amount' => 10, 'currency' => 'USD', 'success_url' => 'https://example.com/' . str_repeat('a', 520)], 'api');
ok(!$r['ok'] && (int) $r['code'] === 422, 'a URL over 500 characters is a 422, not a database error');

// Payout idempotency: a key in flight is a 409, a failed request frees the key.
$wk = (string) Db::val('SELECT withdrawal_key FROM users WHERE id = :i', ['i' => $mid]) ?: 'wl_wk_local';
Db::insert('idempotency_keys', ['user_id' => $mid, 'scope' => 'payout', 'idem_key' => 'inflight', 'response' => '', 'created_at' => now()]);
$j = $api('POST', '/api/v1/payout/create', ['amount' => 20, 'currency' => 'BTC', 'network' => 'BTC', 'address' => 'bc1qapipayout00000'], $wk, ['HTTP_IDEMPOTENCY_KEY' => 'inflight']);
ok(($j['status'] ?? '') === 'failed' && str_contains($j['error'] ?? '', 'still being processed'), 'a payout key still in flight → 409, nothing sent');
$j = $api('POST', '/api/v1/payout/create', ['amount' => 20, 'currency' => 'BTC', 'network' => 'BTC', 'address' => 'x'], $wk, ['HTTP_IDEMPOTENCY_KEY' => 'retry-me']);
$j2 = $api('POST', '/api/v1/payout/create', ['amount' => 20, 'currency' => 'BTC', 'address' => 'bc1qapipayout00000'], $wk, ['HTTP_IDEMPOTENCY_KEY' => 'retry-me']);
ok(($j['status'] ?? '') === 'failed' && ($j2['status'] ?? '') === 'success' && ($j2['data']['network'] ?? '') === 'BTC', 'a refused request frees its key; network defaults to the coin\'s first');
ok(str_contains((string) end($upstream['payout_keys']), 'Idempotency-Key: wl-' . $mid . '-'), 'upstream idempotency key is derived from the merchant\'s key');
// Interrupted payouts are recovered.
$stuck = Db::insert('payouts', ['public_id' => public_id('po'), 'user_id' => $mid, 'amount' => '15.00', 'fee_platform' => '0', 'amount_sent' => '15.00', 'fee_upstream' => '0', 'network_fee' => '0', 'receive_estimate' => '14', 'currency' => 'BTC', 'network' => 'BTC', 'address' => 'bc1qstuck0000000', 'status' => 'PENDING', 'source' => 'api', 'ip' => '', 'created_at' => gmdate('Y-m-d H:i:s', time() - 3600)]);
Wallet::reserve($mid, 15, 'payout', $stuck, 'test');
$clean = Db::insert('payouts', ['public_id' => public_id('po'), 'user_id' => $mid, 'amount' => '5.00', 'fee_platform' => '0', 'amount_sent' => '5.00', 'fee_upstream' => '0', 'network_fee' => '0', 'receive_estimate' => '4', 'currency' => 'BTC', 'network' => 'BTC', 'address' => 'bc1qclean0000000', 'status' => 'PENDING', 'source' => 'api', 'ip' => '', 'created_at' => gmdate('Y-m-d H:i:s', time() - 3600)]);
Payout::reconcileProcessing(60);
ok(Payout::find($stuck)->status === 'PROCESSING' && Payout::find($clean)->status === 'REJECTED', 'interrupted payouts: reserved → PROCESSING for review, never reserved → REJECTED');
ok(Payout::adminResolve($stuck, 'REJECTED', $adminId, 'test'), '… and the reserved one can be resolved by an admin');

// Subscriptions keep their billing day.
$pl = (object) ['interval_unit' => 'month', 'interval_count' => 1];
$d1 = Subscription::advance(gmmktime(9, 0, 0, 1, 31, 2027), $pl, 31);
$d2 = Subscription::advance($d1, $pl, 31);
ok(gmdate('Y-m-d', $d1) === '2027-02-28' && gmdate('Y-m-d', $d2) === '2027-03-31', 'monthly from Jan 31 → Feb 28 → Mar 31 (no drift)');
$y = (object) ['interval_unit' => 'year', 'interval_count' => 1];
ok(gmdate('Y-m-d', Subscription::advance(gmmktime(0, 0, 0, 2, 29, 2028), $y, 29)) === '2029-02-28' && gmdate('Y-m-d', Subscription::advance(gmmktime(0, 0, 0, 2, 28, 2031), $y, 29)) === '2032-02-29', 'yearly Feb 29 → Feb 28 → back to Feb 29 in a leap year');
ok(gmdate('Y-m-d', Subscription::advance(gmmktime(0, 0, 0, 3, 10, 2027), (object) ['interval_unit' => 'week', 'interval_count' => 2])) === '2027-03-24', 'weekly intervals unchanged');

// Invoices: a part-paid invoice can't be voided.
[$idata, $items] = Invoice::clean(['customer_email' => 'pp@example.com', 'currency' => 'USD', 'item_desc' => ['Work'], 'item_qty' => ['1'], 'item_price' => ['50']]);
$pinv = Invoice::find(Invoice::create($m, $idata, $items)); Invoice::send($pinv, false);
$pr = Invoice::payable(Invoice::find((int) $pinv->id)); $pp = $pr['payment'];
Payment::prepareDeposit($pp, 'BTC', 'BTC');
$upstream['payments'][$pp->upstream_tid]['coin']['received'] = 0.2;
ok(Invoice::void(Invoice::find((int) $pinv->id)) === false && Invoice::find((int) $pinv->id)->status === 'open', 'a part-paid invoice cannot be voided');

// Underpaid (accepted short upstream): the invoice is part-paid, never paid, and says what arrived.
[$idata, $items] = Invoice::clean(['customer_email' => 'up@example.com', 'currency' => 'USD', 'item_desc' => ['Work'], 'item_qty' => ['1'], 'item_price' => ['50']]);
$uinv = Invoice::find(Invoice::create($m, $idata, $items)); Invoice::send($uinv, false);
$up = Invoice::payable(Invoice::find((int) $uinv->id))['payment'];
Db::update('payments', ['coin' => 'USDT', 'network' => 'TRON', 'crypto_amount' => '50.00000000', 'received_crypto' => '45.00000000', 'webhook_url' => 'https://example.com/hook'], 'id = :i', ['i' => (int) $up->id]);
Payment::settle((int) $up->id, 50.00, 'test');
$uinv = Invoice::find((int) $uinv->id); $up = Payment::find((int) $up->id);
ok($uinv->status === 'partial', 'an underpaid payment makes the invoice partial, not paid');
ok(Payment::isUnderpaid($up) && Payment::amountPaid($up) === 45.0 && (float) $up->amount_usd === 45.0, 'the payment knows it was paid short (45 of 50) and credited 45');
ok(Invoice::toApi($uinv)['amount_paid'] === 45.0 && Payment::toApi($up)['underpaid'] === true && Payment::toApi($up)['amount_paid'] === 45.0, 'API reports amount_paid + underpaid');
$uhook = json_decode((string) Db::val("SELECT payload FROM webhook_out WHERE event = 'payment.completed' AND url = 'https://example.com/hook' ORDER BY id DESC"), true);
ok(($uhook['underpaid'] ?? null) === true && (float) ($uhook['amount_paid'] ?? 0) === 45.0 && (float) $uhook['amount'] === 50.0, 'merchant webhook carries underpaid + amount_paid (amount stays the order total)');
ok(Invoice::payable($uinv)['ok'] === false && Invoice::void($uinv) === false, 'a partial invoice cannot be paid again or voided');
$uhtml = $render('GET', '/i/' . $uinv->token);
ok(str_contains($uhtml, '45.00 USD') && str_contains($uhtml, 'Paid short') && !str_contains($uhtml, 'Pay 50.00 USD'), 'the customer sees how much arrived, and no pay button');
$fp = Payment::find((int) $ip->id);
ok(!Payment::isUnderpaid($fp) && Payment::toApi($fp)['underpaid'] === false && Invoice::find($invId)->status === 'paid', 'a full payment is unchanged: paid, underpaid false');

// Webhooks: an attempt claims its row, so a second caller can't deliver it too.
$wid = Db::insert('webhook_out', ['user_id' => $mid, 'event' => 'payment.completed', 'url' => 'https://example.com/hook', 'payload' => '{}', 'attempts' => 0, 'next_attempt_at' => gmdate('Y-m-d H:i:s', time() + 120), 'is_test' => 0, 'created_at' => now()]);
ok(WebhookOut::deliver($wid) === false && (int) Db::val('SELECT attempts FROM webhook_out WHERE id = :i', ['i' => $wid]) === 0, 'a webhook already claimed (not due) is not sent again');
ok(WebhookOut::MAX_ATTEMPTS === 7, 'webhook retries cover ~24 hours');

// SSRF guard: every A/AAAA record must be public, and the connection is pinned.
foreach (['127.0.0.1', '10.1.2.3', '169.254.169.254', '::1', '::ffff:127.0.0.1', '::ffff:7f00:1', 'fe80::1', 'fd00::1', '64:ff9b::a00:1'] as $bad) if (public_ip($bad)) ok(false, 'public_ip lets ' . $bad . ' through');
ok(public_ip('93.184.215.14') && public_ip('2606:4700:4700::1111'), 'internal v4/v6/mapped addresses are refused, public ones allowed');
$GLOBALS['wl_dns']['rebind.example'] = ['93.184.215.14', '::ffff:10.0.0.5'];
ok(!safe_public_url('https://rebind.example/hook') && pinned_target('https://rebind.example/hook') === null, 'a host with any internal AAAA record is refused');
ok((pinned_target('https://example.com/hook')['resolve'] ?? '') === 'example.com:443:93.184.215.14', 'delivery is pinned to the checked address');
foreach ([8880, 8443, 2083, 10000, 6379] as $__p) ok(pinned_target("http://example.com:$__p/") === null, "webhook to port $__p is refused");
$GLOBALS['wl_own'] = ['203.0.113.77'];
$GLOBALS['wl_dns']['panel.example'] = ['203.0.113.77'];
ok(pinned_target('https://panel.example/') === null && own_ip('203.0.113.77'), "a webhook to this server's own address is refused");
ok(pinned_target('https://example.com/hook') !== null, 'other public hosts still work');
unset($GLOBALS['wl_own']);
ok(!http_url('javascript://x%0Aalert(1)') && http_url('https://shop.example'), 'javascript: URLs are not accepted as a website');
$html = $render('POST', '/register', ['_csrf' => csrf_token(), 'name' => 'X', 'email' => 'js@example.com', 'password' => 'longpassword1', 'website' => 'javascript://x%0Aalert(1)', 'agree' => '1']);
ok(User::findByEmail('js@example.com') === null, 'registration refuses a javascript: website');

// Rate limiter: exact, and long buckets still count (a DB error would fail open).
foreach ([str_repeat('x', 12), 'login-acct:' . str_repeat('a', 300) . '@example.com'] as $b) {
    $hits = 0; for ($i = 0; $i < 5; $i++) if (RateLimit::check($b, 3, 60)) $hits++;
    ok($hits === 3, 'rate limit allows exactly 3 of 5' . (strlen($b) > 150 ? ' (long bucket)' : ''));
}

// Proxy headers only from trusted hops.
putenv('WL_TRUST_PROXY=1');
$_SERVER['REMOTE_ADDR'] = '203.0.113.9'; $_SERVER['HTTP_CF_CONNECTING_IP'] = '1.2.3.4'; $_SERVER['HTTP_X_FORWARDED_FOR'] = '5.6.7.8';
$spoof = client_ip();
$_SERVER['REMOTE_ADDR'] = '162.158.10.1';
$cf = client_ip();
putenv('WL_TRUST_PROXY'); unset($_SERVER['HTTP_CF_CONNECTING_IP'], $_SERVER['HTTP_X_FORWARDED_FOR']); $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
ok($spoof === '203.0.113.9' && $cf === '1.2.3.4', 'forwarded-IP headers are ignored unless they come from Cloudflare / a local proxy');

// Email verification confirms the address but signs nobody in.
$vid = User::create(['email' => 'verify@example.com', 'password' => 'longpassword1', 'name' => 'V']);
$tok = (string) Db::val('SELECT verify_token FROM users WHERE id = :i', ['i' => $vid]);
$_SESSION = [];
$render('GET', '/verify/' . $tok);
ok((int) User::find($vid)->email_verified === 1 && empty($_SESSION['uid']), 'verify link confirms the email without logging in');

// Brand assets load through /brand/ (uploads/ itself is blocked by the web server).
if (!is_dir(WL_ROOT . '/uploads')) mkdir(WL_ROOT . '/uploads', 0755, true);
file_put_contents(WL_ROOT . '/uploads/smoke_logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
$png = $render('GET', '/brand/smoke_logo.png');
unlink(WL_ROOT . '/uploads/smoke_logo.png');
ok(str_starts_with($png, "\x89PNG") && brand_url('/uploads/smoke_logo.png') === '/brand/smoke_logo.png', 'logo served at /brand/…, old /uploads/ paths mapped');

// API consistency.
$j = $api('POST', '/api/v1/payment/create', ['amount' => 11, 'currency' => 'USD', 'order_id' => 'EXACT-10'], $k);
$api('POST', '/api/v1/payment/create', ['amount' => 11, 'currency' => 'USD', 'order_id' => 'EXACT-100'], $k);
$j = $api('GET', '/api/v1/payments', ['order_id' => 'EXACT-10'], $k);
ok(($j['data']['total'] ?? 0) === 1 && $j['data']['items'][0]['order_id'] === 'EXACT-10', 'payments?order_id= is an exact match');
$tk = User::rotateTestKey($mid);
$j = $api('POST', '/api/v1/payment/create', ['amount' => 9, 'currency' => 'USD'], $tk); $tpx = $j['data']['id'] ?? '';
$api('POST', '/api/v1/payment/cancel', ['id' => $tpx], $tk);
$j = $api('POST', '/api/v1/payment/cancel', ['id' => $tpx], $tk);
ok(($j['status'] ?? '') === 'success' && ($j['data']['status'] ?? '') === 'CANCELLED', 'test mode: cancelling twice answers like live (200, current status)');
$n = (int) Db::val('SELECT COUNT(*) FROM webhook_out');
$j = $api('POST', '/api/v1/payment/create', ['amount' => 9, 'currency' => 'USD', 'webhook_url' => 'https://example.com/h'], $tk);
$api('POST', '/api/v1/payment/test-complete', ['id' => $j['data']['id'] ?? '', 'status' => 'PENDING'], $tk);
ok((int) Db::val('SELECT COUNT(*) FROM webhook_out') === $n, 'test mode: no payment.pending webhook (live never sends one)');

// Buyer-facing language.
Settings::set('default_lang', 'de');
$ep = Payment::create($m, ['amount' => 12, 'currency' => 'USD', 'customer_email' => 'kunde@example.com', 'description' => 'Kaffee'], 'portal')['payment'];
Lang::set('en'); Mailer::customerInvoice($ep, 'Northwind');
$mail = $lastMail();
ok(str_contains($mail['subject'], 'Zahlungsaufforderung') && str_contains($mail['html'], 'Jetzt bezahlen') && Lang::current() === 'en', 'customer email in the site language, whoever sends it');
Settings::set('default_lang', 'auto'); Lang::reset();
$html = $render('GET', '/checkout/pay_doesnotexist00000000', [], ['lang' => 'es']);
ok(str_contains($html, 'Página no encontrada'), 'buyer 404 page is translated');

// Upgrading a 1.2.0 database.
ok(Migrate::VERSION === 3 && in_array('anchor_day', array_column(array_map(fn($r) => (array) $r, Db::isMysql() ? array_map(fn($r) => ['name' => $r->Field], Db::all('SHOW COLUMNS FROM subscriptions')) : Db::all('PRAGMA table_info(subscriptions)')), 'name'), true), 'schema v3: subscriptions.anchor_day');
if (Db::isMysql()) ok(stripos((string) Db::one("SHOW COLUMNS FROM users LIKE 'totp_secret'")->Type, 'varchar(255)') !== false, 'MySQL: totp_secret wide enough for the encrypted secret');
$_SESSION = [];

if (is_file($tmp)) unlink($tmp);
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
