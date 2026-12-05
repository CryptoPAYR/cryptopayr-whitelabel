<?php
/**
 * Machine-readable description of this site's merchant API, built per install:
 * the site's own name and URL, and only the endpoints whose feature is switched
 * on. One operation table (ops()) feeds all three outputs — OpenAPI 3.1 JSON,
 * the same as YAML, and a Postman v2.1 collection — so they cannot drift apart.
 * Served at /openapi.json, /openapi.yaml and /postman.json, linked from /docs.
 */
declare(strict_types=1);

class OpenApi
{
    /** A field: [type, description, required?, example?]. Types: string, number, integer, boolean, array<string>, array<object:Name>, object:Name. */
    private static function f(string $type, string $desc, bool $req = false, $example = null): array
    {
        return ['type' => $type, 'desc' => $desc, 'req' => $req, 'example' => $example];
    }

    /**
     * Every endpoint. auth: none | api | withdrawal | api_or_test.
     * resp: schema name, 'list:Name' for a paged list, or an inline field map.
     */
    public static function ops(): array
    {
        $f = [self::class, 'f'];
        $cur = setting('default_currency', 'USD');
        $idPay = $f('string', 'Payment id (pay_… or tpay_… with a test key)', true, 'pay_8fK2mQ4xLr9TbV1nC3dW');
        $paging = ['limit' => $f('integer', '1–100, default 25'), 'offset' => $f('integer', 'Default 0')];
        $ops = [
            // Payments
            ['POST', '/payment/create', 'Payments', 'Create a payment', 'Returns a checkout_url to send your customer to. Send an Idempotency-Key header to make retries safe (24 hours).', 'api_or_test', [], [
                'amount'         => $f('number', 'Amount in the pricing currency', true, 49.00),
                'currency'       => $f('string', '3-letter fiat code, default ' . $cur, false, $cur),
                'order_id'       => $f('string', 'Your reference, echoed in webhooks and redirects', false, '1042'),
                'description'    => $f('string', 'Shown to the customer on the checkout page', false, 'Hosting plan · 1 year'),
                'customer_email' => $f('string', 'Stored with the payment'),
                'success_url'    => $f('string', 'Where the customer goes after paying', false, 'https://yourshop.com/thanks'),
                'cancel_url'     => $f('string', 'Where the customer goes if they cancel'),
                'webhook_url'    => $f('string', 'Per-payment webhook; defaults to your account webhook', false, 'https://yourshop.com/webhooks/crypto'),
                'metadata'       => $f('string', 'Up to 255 characters, returned in the webhook'),
            ], 'Payment', true],
            ['GET', '/payment/lookup', 'Payments', 'Look up a payment', 'Current status, coin and amounts. Fee and net appear once completed.', 'api_or_test', ['id' => $idPay], [], 'Payment'],
            ['GET', '/payments', 'Payments', 'List payments', 'Newest first.', 'api_or_test', ['status' => $f('string', 'CREATED, PENDING, COMPLETED, EXPIRED or CANCELLED'), 'order_id' => $f('string', 'Filter by your reference')] + $paging, [], 'list:Payment'],
            ['POST', '/payment/cancel', 'Payments', 'Cancel a payment', 'Only unpaid payments can be cancelled.', 'api_or_test', [], ['id' => $idPay], 'Payment'],
        ];
        if (feature('test_mode')) {
            $ops[] = ['POST', '/payment/test-complete', 'Payments', 'Simulate a test payment outcome', 'Test key only. Fires the same webhook a live payment would, marked "test": true and signed with your test key.', 'test', [], [
                'id'     => $f('string', 'Test payment id', true, 'tpay_8fK2mQ4xLr9TbV1nC3dW'),
                'status' => $f('string', 'COMPLETED, PENDING, EXPIRED or CANCELLED', true, 'COMPLETED'),
            ], 'Payment'];
        }
        if (feature('links') || feature('donations')) {
            $idLink = $f('string', 'Link id', true, 'plink_3kQ9vT2mLx8RbN4cW7yZ');
            $linkFields = [
                'title'         => $f('string', 'Shown on the page', true, 'Consulting hour'),
                'kind'          => $f('string', '"link" (a price you set, or the customer enters one) or "donation" (customer picks an amount)', false, 'link'),
                'description'   => $f('string', 'Up to 1,000 characters'),
                'amount'        => $f('number', 'Fixed price. Leave out to let the customer enter the amount', false, 120),
                'currency'      => $f('string', '3-letter fiat code', false, $cur),
                'min_amount'    => $f('number', 'Lowest amount a customer may enter (open amounts and donations)'),
                'suggested'     => $f('array<number>', 'Donation buttons, up to 6', false, [5, 10, 25]),
                'success_url'   => $f('string', 'Where the customer goes after paying'),
                'collect_email' => $f('boolean', 'Ask for the customer\'s email, default true'),
            ];
            $upd = $linkFields; $upd['title']['req'] = false; unset($upd['kind']);
            $ops[] = ['GET', '/links', 'Payment links', 'List payment links and donation pages', 'Each with its public URL, uses and what it has collected.', 'api', ['kind' => $f('string', 'link or donation')] + $paging, [], 'list:PaymentLink'];
            $ops[] = ['POST', '/link/create', 'Payment links', 'Create a payment link or donation page', 'A reusable page you can share anywhere. Every payment made through it is an ordinary payment with metadata = the link id.', 'api', [], $linkFields, 'PaymentLink', true];
            $ops[] = ['GET', '/link/lookup', 'Payment links', 'Look up a link', '', 'api', ['id' => $idLink], [], 'PaymentLink'];
            $ops[] = ['POST', '/link/update', 'Payment links', 'Update or pause a link', 'Send only the fields you want to change. active: false stops it taking payments.', 'api', [], ['id' => $idLink] + $upd + ['active' => $f('boolean', 'false pauses the link', false, false)], 'PaymentLink'];
        }
        if (feature('invoices')) {
            $idInv = $f('string', 'Invoice id', true, 'inv_7hT3kW9qPz2LmV5xR8cN');
            $ops[] = ['GET', '/invoices', 'Invoices', 'List invoices', 'Newest first.', 'api', ['status' => $f('string', 'draft, open, paid, partial or void')] + $paging, [], 'list:Invoice'];
            $ops[] = ['POST', '/invoice/create', 'Invoices', 'Create an invoice', 'Creates a draft, or with send: true opens it and emails the customer a link to a hosted invoice page they pay from.', 'api', [], [
                'items'          => $f('array<object:InvoiceItemInput>', 'Up to 50 lines', true, [['description' => 'Website redesign', 'quantity' => 1, 'unit_price' => 900], ['description' => 'Hosting (months)', 'quantity' => 12, 'unit_price' => 15]]),
                'customer_email' => $f('string', 'Required when send is true', false, 'client@example.com'),
                'customer_name'  => $f('string', '', false, 'Northwind Ltd'),
                'currency'       => $f('string', '3-letter fiat code', false, $cur),
                'due_date'       => $f('string', 'YYYY-MM-DD', false, gmdate('Y-m-d', time() + 14 * 86400)),
                'notes'          => $f('string', 'Shown on the invoice'),
                'send'           => $f('boolean', 'Open it and email the customer now', false, true),
            ], 'Invoice', true];
            $ops[] = ['GET', '/invoice/lookup', 'Invoices', 'Look up an invoice', 'Status becomes paid as soon as its payment completes, or partial when it completed short.', 'api', ['id' => $idInv], [], 'Invoice'];
            $ops[] = ['POST', '/invoice/send', 'Invoices', 'Send or re-send an invoice', 'Opens a draft and emails the customer. email: false opens it without emailing (share the url yourself).', 'api', [], ['id' => $idInv, 'email' => $f('boolean', 'Default true')], 'Invoice'];
            $ops[] = ['POST', '/invoice/void', 'Invoices', 'Void an invoice', 'Paid and part-paid invoices cannot be voided.', 'api', [], ['id' => $idInv], 'Invoice'];
        }
        if (feature('subscriptions')) {
            $idPlan = $f('string', 'Plan id', true, 'plan_4nR8xK2vTq7LwM3bZ9cP');
            $idSub = $f('string', 'Subscription id', true, 'sub_9mW2kT7xQv4LrN8cB3zP');
            $ops[] = ['GET', '/subscription/plans', 'Subscriptions', 'List plans', '', 'api', ['active' => $f('boolean', 'Only active plans')], [], 'list:Plan'];
            $ops[] = ['POST', '/subscription/plan/create', 'Subscriptions', 'Create a plan', 'A price and a billing period.', 'api', [], [
                'name'           => $f('string', '', true, 'Pro monthly'),
                'amount'         => $f('number', 'Price per period', true, 29),
                'currency'       => $f('string', '3-letter fiat code', false, $cur),
                'interval_unit'  => $f('string', 'day, week, month or year', false, 'month'),
                'interval_count' => $f('integer', '1–24, default 1', false, 1),
            ], 'Plan', true];
            $ops[] = ['POST', '/subscription/plan/update', 'Subscriptions', 'Archive or restore a plan', 'Archived plans take no new subscribers; existing ones keep billing.', 'api', [], ['id' => $idPlan, 'active' => $f('boolean', '', true, false)], 'Plan'];
            $ops[] = ['GET', '/subscriptions', 'Subscriptions', 'List subscriptions', '', 'api', ['status' => $f('string', 'active or cancelled')] + $paging, [], 'list:Subscription'];
            $ops[] = ['POST', '/subscription/create', 'Subscriptions', 'Subscribe a customer', 'Every period the customer is emailed an invoice to pay. Crypto cannot be pulled from a wallet, so nothing is charged automatically.', 'api', [], [
                'plan_id'        => $idPlan,
                'customer_email' => $f('string', 'Invoices are sent here', true, 'client@example.com'),
                'customer_name'  => $f('string', ''),
                'start_date'     => $f('string', 'YYYY-MM-DD, default today (first invoice goes out then)'),
            ], 'Subscription', true];
            $ops[] = ['GET', '/subscription/lookup', 'Subscriptions', 'Look up a subscription', '', 'api', ['id' => $idSub], [], 'Subscription'];
            $ops[] = ['POST', '/subscription/cancel', 'Subscriptions', 'Cancel a subscription', 'No further invoices are sent.', 'api', [], ['id' => $idSub], 'Subscription'];
        }
        return array_merge($ops, [
            ['GET', '/balance', 'Account', 'Balance', 'Your USD balance.', 'api', [], [], 'Balance'],
            ['GET', '/account', 'Account', 'Account', 'Account id, fees and default URLs.', 'api', [], [], 'Account'],
            ['GET', '/payout/estimate', 'Payouts', 'Estimate a payout', 'The fee and roughly what arrives.', 'api', [
                'amount' => $f('number', 'USD to withdraw', true, 100), 'currency' => $f('string', 'Coin', true, 'BTC'), 'network' => $f('string', 'Network (see /methods)', false, 'BTC'),
            ], [], 'PayoutEstimate'],
            ['POST', '/payout/create', 'Payouts', 'Create a payout', 'Withdraw your balance as crypto. Needs the withdrawal key. Send an Idempotency-Key header so a retry can never send twice.', 'withdrawal', [], [
                'amount'   => $f('number', 'USD to withdraw', true, 100),
                'currency' => $f('string', 'Coin', true, 'BTC'),
                'network'  => $f('string', 'Network; defaults to the coin\'s first payout network', false, 'BTC'),
                'address'  => $f('string', 'Destination address', true, 'bc1qexampleaddress0000000000000000000000'),
            ], 'Payout', true],
            ['GET', '/payout/lookup', 'Payouts', 'Look up a payout', '', 'api', ['id' => $f('string', 'Payout id', true, 'po_2vK8mT4xQz7LrN3cW9bP')], [], 'Payout'],
            ['GET', '/payouts', 'Payouts', 'List payouts', '', 'api', $paging, [], 'list:Payout'],
            ['GET', '/methods', 'Coins & rates', 'Coins and networks', 'Every coin and network customers can pay with.', 'none', [], [], ['coins' => $f('array<object>', ''), 'count' => $f('integer', '')]],
            ['GET', '/rates', 'Coins & rates', 'USD rates', 'All rates, or one coin with ?coin=BTC.', 'none', ['coin' => $f('string', 'One coin', false, 'BTC')], [], ['base' => $f('string', ''), 'rates' => $f('object', 'Ticker → USD price'), 'currency' => $f('string', 'With ?coin'), 'usd_rate' => $f('number', 'With ?coin')]],
        ]);
    }

    /** Response objects, keyed by schema name. */
    private static function schemas(): array
    {
        $f = [self::class, 'f'];
        $ts = fn(string $d = '') => $f('string', trim('ISO 8601 ' . $d));
        return [
            'Payment' => [
                'id' => $f('string', ''), 'status' => $f('string', 'CREATED, PENDING, COMPLETED, EXPIRED or CANCELLED'),
                'amount' => $f('number', ''), 'currency' => $f('string', ''), 'amount_usd' => $f('number', ''),
                'order_id' => $f('string', ''), 'description' => $f('string', ''), 'customer_email' => $f('string', ''), 'metadata' => $f('string', ''),
                'checkout_url' => $f('string', 'Send the customer here'), 'created_at' => $ts(), 'expires_at' => $ts(), 'completed_at' => $ts(),
                'coin' => $f('string', 'Once a coin is picked'), 'network' => $f('string', ''), 'crypto_amount' => $f('number', ''), 'received_crypto' => $f('number', ''),
                'fee' => $f('number', 'Once completed'), 'net' => $f('number', 'Credited to your balance, once completed'),
                'amount_paid' => $f('number', 'What the customer actually paid, in the order currency, once completed. Below amount only when accepted short: deliver against this'),
                'underpaid' => $f('boolean', 'Once completed: true when the payment was accepted short'),
                'test' => $f('boolean', 'Present on test payments'),
            ],
            'PaymentLink' => [
                'id' => $f('string', ''), 'kind' => $f('string', 'link or donation'), 'title' => $f('string', ''), 'description' => $f('string', ''),
                'amount' => $f('number', 'null when the customer enters the amount'), 'currency' => $f('string', ''), 'min_amount' => $f('number', ''),
                'suggested' => $f('array<number>', 'Donation buttons'), 'success_url' => $f('string', ''), 'collect_email' => $f('boolean', ''),
                'active' => $f('boolean', ''), 'url' => $f('string', 'Share this'), 'uses' => $f('integer', 'Times a payment was started'),
                'paid' => $f('integer', 'Completed payments'), 'volume_usd' => $f('number', 'Collected'), 'created_at' => $ts(),
            ],
            'InvoiceItemInput' => ['description' => $f('string', '', true), 'quantity' => $f('number', 'Default 1'), 'unit_price' => $f('number', '', true)],
            'InvoiceItem' => ['description' => $f('string', ''), 'quantity' => $f('number', ''), 'unit_price' => $f('number', ''), 'amount' => $f('number', '')],
            'Invoice' => [
                'id' => $f('string', ''), 'number' => $f('string', 'INV-0001…'), 'status' => $f('string', 'draft, open, paid, partial (paid short, under the underpayment tolerance) or void'),
                'customer_name' => $f('string', ''), 'customer_email' => $f('string', ''), 'currency' => $f('string', ''), 'total' => $f('number', ''),
                'amount_paid' => $f('number', 'Paid towards it so far; below total on a partial invoice'),
                'due_date' => $f('string', 'YYYY-MM-DD'), 'notes' => $f('string', ''), 'url' => $f('string', 'Hosted invoice page the customer pays from'),
                'payment_id' => $f('string', 'Current payment, once the customer starts paying'), 'subscription_id' => $f('string', 'When raised by a subscription'),
                'items' => $f('array<object:InvoiceItem>', ''), 'created_at' => $ts(), 'sent_at' => $ts(), 'paid_at' => $ts(),
                'emailed' => $f('boolean', 'On /invoice/send only'),
            ],
            'Plan' => [
                'id' => $f('string', ''), 'name' => $f('string', ''), 'amount' => $f('number', ''), 'currency' => $f('string', ''),
                'interval_unit' => $f('string', ''), 'interval_count' => $f('integer', ''), 'summary' => $f('string', 'e.g. 29.00 USD every month'),
                'active' => $f('boolean', ''), 'subscribers' => $f('integer', 'Active subscribers'), 'created_at' => $ts(),
            ],
            'Subscription' => [
                'id' => $f('string', ''), 'status' => $f('string', 'active or cancelled'), 'plan' => $f('object', 'id, name, amount, currency, summary'),
                'customer_name' => $f('string', ''), 'customer_email' => $f('string', ''), 'next_billing_at' => $ts('— next invoice'),
                'last_invoice_id' => $f('string', ''), 'created_at' => $ts(), 'cancelled_at' => $ts(),
            ],
            'Balance' => ['currency' => $f('string', 'USD'), 'available' => $f('number', ''), 'pending' => $f('number', ''), 'lifetime_credited' => $f('number', '')],
            'Account' => ['account_id' => $f('string', ''), 'email' => $f('string', ''), 'business_name' => $f('string', ''), 'fee_percent' => $f('number', ''), 'fixed_fee' => $f('number', ''), 'default_webhook' => $f('string', ''), 'created_at' => $ts()],
            'PayoutEstimate' => ['amount' => $f('number', ''), 'fee' => $f('number', ''), 'receive_estimate' => $f('number', ''), 'currency' => $f('string', ''), 'network' => $f('string', '')],
            'Payout' => [
                'id' => $f('string', ''), 'status' => $f('string', 'PROCESSING, COMPLETED or REJECTED'), 'amount' => $f('number', ''), 'fee' => $f('number', ''),
                'receive_estimate' => $f('number', ''), 'currency' => $f('string', ''), 'network' => $f('string', ''), 'address' => $f('string', ''),
                'tx_hash' => $f('string', 'Once sent'), 'note' => $f('string', 'Reason, when rejected'), 'created_at' => $ts(),
            ],
        ];
    }

    // ── OpenAPI ──────────────────────────────────────────────────────────────

    private static function schemaOf(array $fd): array
    {
        $t = $fd['type'];
        if (str_starts_with($t, 'object:')) $s = ['$ref' => '#/components/schemas/' . substr($t, 7)];
        elseif (str_starts_with($t, 'array<')) $s = ['type' => 'array', 'items' => self::schemaOf(['type' => substr($t, 6, -1)] + $fd)];
        else $s = ['type' => $t];
        return $s;
    }

    private static function objectSchema(array $fields): array
    {
        $props = []; $req = [];
        foreach ($fields as $k => $fd) {
            $p = self::schemaOf($fd);
            if ($fd['desc'] !== '' && !isset($p['$ref'])) $p['description'] = $fd['desc'];
            if ($fd['example'] !== null && !isset($p['$ref'])) $p['examples'] = [$fd['example']];
            $props[$k] = $p;
            if ($fd['req']) $req[] = $k;
        }
        $s = ['type' => 'object', 'properties' => $props ?: new stdClass()];
        if ($req) $s['required'] = $req;
        return $s;
    }

    private static function envelope(array $data): array
    {
        return ['type' => 'object', 'properties' => [
            'status' => ['type' => 'string', 'enum' => ['success']], 'message' => ['type' => 'string'],
            'data' => $data, 'timestamp' => ['type' => 'integer'],
        ]];
    }

    public static function spec(): array
    {
        $title = (string) setting('site_title', 'Payments');
        $paths = [];
        foreach (self::ops() as $op) {
            [$method, $path, $tag, $summary, $desc, $auth, $query, $body, $resp] = $op;
            $idem = $op[9] ?? false;
            $o = ['tags' => [$tag], 'summary' => $summary, 'operationId' => lcfirst(str_replace(' ', '', ucwords(preg_replace('/[^a-z0-9]+/i', ' ', $path)))) ];
            if ($desc !== '') $o['description'] = $desc;
            $o['security'] = match ($auth) {
                'none' => [], 'withdrawal' => [['WithdrawalKey' => []]],
                'test' => [['TestKey' => []]], 'api_or_test' => feature('test_mode') ? [['ApiKey' => []], ['TestKey' => []]] : [['ApiKey' => []]], default => [['ApiKey' => []]],
            };
            $params = [];
            foreach ($query as $k => $fd) {
                $p = ['name' => $k, 'in' => 'query', 'required' => $fd['req'], 'schema' => self::schemaOf($fd)];
                if ($fd['desc'] !== '') $p['description'] = $fd['desc'];
                if ($fd['example'] !== null) $p['example'] = $fd['example'];
                $params[] = $p;
            }
            if ($idem) $params[] = ['name' => 'Idempotency-Key', 'in' => 'header', 'required' => false, 'description' => 'Any unique string; a retry with the same key returns the first response for 24 hours', 'schema' => ['type' => 'string', 'maxLength' => 128]];
            if ($params) $o['parameters'] = $params;
            if ($body) {
                $example = [];
                foreach ($body as $k => $fd) if ($fd['example'] !== null) $example[$k] = $fd['example'];
                $o['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => self::objectSchema($body)] + ($example ? ['example' => $example] : [])]];
            }
            if (is_array($resp)) $data = self::objectSchema($resp);
            elseif (str_starts_with($resp, 'list:')) $data = ['type' => 'object', 'properties' => [
                'total' => ['type' => 'integer'], 'limit' => ['type' => 'integer'], 'offset' => ['type' => 'integer'],
                'items' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/' . substr($resp, 5)]],
            ]];
            else $data = ['$ref' => '#/components/schemas/' . $resp];
            $o['responses'] = [
                '200' => ['description' => 'OK', 'content' => ['application/json' => ['schema' => self::envelope($data)]]],
                'default' => ['$ref' => '#/components/responses/Error'],
            ];
            $paths[$path][strtolower($method)] = $o;
        }
        $schemas = [];
        foreach (self::schemas() as $name => $fields) $schemas[$name] = self::objectSchema($fields);
        $schemas['Error'] = ['type' => 'object', 'properties' => ['status' => ['type' => 'string', 'enum' => ['failed']], 'error' => ['type' => 'string'], 'timestamp' => ['type' => 'integer']]];
        $tags = [];
        foreach (self::ops() as $op) $tags[$op[2]] = true;
        $sec = [
            'ApiKey'        => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'Your API key (wl_live_…) from Developers in your dashboard'],
            'WithdrawalKey' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'Your withdrawal key (wl_wk_…), only for creating payouts'],
        ];
        if (feature('test_mode')) $sec['TestKey'] = ['type' => 'http', 'scheme' => 'bearer', 'description' => 'Your test key (wl_test_…): test payments only, no real money'];
        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => $title . ' API',
                'version' => WL_VERSION,
                'description' => 'Accept crypto payments, raise invoices and subscriptions, and withdraw your balance. Responses use the envelope {status, message, data, timestamp}; errors are {status: "failed", error}. Webhooks are signed with HMAC-SHA256 of the raw body using your API key (X-Webhook-Signature). Full guide: ' . abs_url('/docs'),
                'contact' => ['name' => $title, 'url' => abs_url('/')],
            ],
            'servers' => [['url' => abs_url('/api/v1')]],
            'tags' => array_map(fn($t) => ['name' => $t], array_keys($tags)),
            'paths' => $paths,
            'components' => [
                'securitySchemes' => $sec,
                'schemas' => $schemas,
                'responses' => ['Error' => ['description' => '401 bad key · 404 not found · 409 state conflict · 422 validation · 429 rate limited · 502/503 retry later',
                    'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]]],
            ],
        ];
    }

    public static function json(): string
    {
        return json_encode(self::spec(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    // ── YAML ─────────────────────────────────────────────────────────────────

    public static function yaml(): string
    {
        return self::yamlNode(json_decode(self::json(), false), 0) . "\n";
    }

    private static function yamlScalar($v): string
    {
        if ($v === null) return 'null';
        if (is_bool($v)) return $v ? 'true' : 'false';
        if (is_int($v) || is_float($v)) return json_encode($v);
        // Double-quoted JSON strings are valid YAML scalars and escape everything that matters.
        return json_encode((string) $v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private static function yamlKey(string $k): string
    {
        return preg_match('/^[A-Za-z_$][A-Za-z0-9_\-$]*$/', $k) && !in_array(strtolower($k), ['true', 'false', 'null', 'yes', 'no', 'on', 'off', 'y', 'n'], true) ? $k : self::yamlScalar($k);
    }

    private static function yamlNode($v, int $depth): string
    {
        $pad = str_repeat('  ', $depth);
        if ($v instanceof stdClass) {
            $vars = get_object_vars($v);
            if (!$vars) return '{}';
            $out = [];
            foreach ($vars as $k => $item) {
                $key = $pad . self::yamlKey((string) $k) . ':';
                $out[] = self::isContainer($item) && !self::isEmpty($item) ? $key . "\n" . self::yamlNode($item, $depth + 1) : $key . ' ' . self::yamlInline($item);
            }
            return implode("\n", $out);
        }
        if (is_array($v)) {
            if (!$v) return '[]';
            $out = [];
            foreach ($v as $item) {
                if (self::isContainer($item) && !self::isEmpty($item)) {
                    // "- " then the nested block with its first line pulled up onto the dash.
                    $block = self::yamlNode($item, $depth + 1);
                    $out[] = $pad . '- ' . ltrim($block);
                } else {
                    $out[] = $pad . '- ' . self::yamlInline($item);
                }
            }
            return implode("\n", $out);
        }
        return $pad . self::yamlScalar($v);
    }

    private static function yamlInline($v): string
    {
        if ($v instanceof stdClass) return '{}';
        if (is_array($v)) return '[]';
        return self::yamlScalar($v);
    }

    private static function isContainer($v): bool { return $v instanceof stdClass || is_array($v); }
    private static function isEmpty($v): bool { return $v instanceof stdClass ? !get_object_vars($v) : $v === []; }

    // ── Postman ──────────────────────────────────────────────────────────────

    public static function postman(?object $user = null): array
    {
        $title = (string) setting('site_title', 'Payments');
        $folders = [];
        foreach (self::ops() as $op) {
            [$method, $path, $tag, $summary, $desc, $auth, $query, $body] = $op;
            $segments = array_values(array_filter(explode('/', $path)));
            $q = [];
            foreach ($query as $k => $fd) $q[] = ['key' => $k, 'value' => $fd['example'] !== null ? (string) (is_bool($fd['example']) ? ($fd['example'] ? 'true' : 'false') : $fd['example']) : '', 'description' => $fd['desc'], 'disabled' => !$fd['req'] && $fd['example'] === null];
            $raw = '{{baseUrl}}' . $path . ($q ? '?' . implode('&', array_map(fn($p) => $p['key'] . '=' . $p['value'], array_filter($q, fn($p) => !$p['disabled']))) : '');
            $req = [
                'method' => $method,
                'header' => [],
                'url' => ['raw' => rtrim($raw, '?'), 'host' => ['{{baseUrl}}'], 'path' => $segments] + ($q ? ['query' => $q] : []),
                'description' => $desc,
            ];
            if ($auth === 'none') $req['auth'] = ['type' => 'noauth'];
            elseif ($auth === 'withdrawal') $req['auth'] = ['type' => 'bearer', 'bearer' => [['key' => 'token', 'value' => '{{withdrawalKey}}', 'type' => 'string']]];
            elseif ($auth === 'test') $req['auth'] = ['type' => 'bearer', 'bearer' => [['key' => 'token', 'value' => '{{testKey}}', 'type' => 'string']]];
            if ($body) {
                $ex = [];
                foreach ($body as $k => $fd) if ($fd['example'] !== null || $fd['req']) $ex[$k] = $fd['example'] ?? '';
                $req['header'][] = ['key' => 'Content-Type', 'value' => 'application/json'];
                $req['body'] = ['mode' => 'raw', 'raw' => json_encode($ex ?: new stdClass(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'options' => ['raw' => ['language' => 'json']]];
            }
            if ($op[9] ?? false) $req['header'][] = ['key' => 'Idempotency-Key', 'value' => '{{$guid}}', 'description' => 'Makes retries safe'];
            $folders[$tag][] = ['name' => $summary, 'request' => $req];
        }
        $vars = [
            ['key' => 'baseUrl', 'value' => abs_url('/api/v1')],
            ['key' => 'apiKey', 'value' => $user ? (string) $user->api_key : 'wl_live_YOUR_KEY'],
            ['key' => 'withdrawalKey', 'value' => 'wl_wk_YOUR_WITHDRAWAL_KEY'],
        ];
        if (feature('test_mode')) $vars[] = ['key' => 'testKey', 'value' => $user && !empty($user->test_api_key) ? (string) $user->test_api_key : 'wl_test_YOUR_TEST_KEY'];
        return [
            'info' => [
                '_postman_id' => self::uuid(abs_url('/') . '|postman'),
                'name' => $title . ' API',
                'description' => 'Requests for every endpoint. Set apiKey (and withdrawalKey for payouts) in the collection variables. Guide: ' . abs_url('/docs'),
                'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            ],
            'auth' => ['type' => 'bearer', 'bearer' => [['key' => 'token', 'value' => '{{apiKey}}', 'type' => 'string']]],
            'variable' => $vars,
            'item' => array_map(fn($name, $items) => ['name' => $name, 'item' => $items], array_keys($folders), array_values($folders)),
        ];
    }

    /** Stable per-site id so re-importing updates the same collection instead of adding a copy. */
    private static function uuid(string $seed): string
    {
        $h = md5($seed);
        return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-4' . substr($h, 13, 3) . '-' . dechex(8 | (hexdec($h[16]) & 3)) . substr($h, 17, 3) . '-' . substr($h, 20, 12);
    }
}
