<?php
/**
 * Merchant REST API (this site's own — merchants never talk to CryptoPayr).
 * Auth: Authorization: Bearer wl_live_… (wl_wk_… for payout/create).
 * JSON or form bodies; responses {status, message, data, timestamp}.
 */
declare(strict_types=1);

class ApiController
{
    private function body(): array
    {
        $b = json_decode((string) file_get_contents('php://input'), true);
        return is_array($b) ? $b : $_POST;
    }

    private function idemKey(): string
    {
        $k = trim((string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ''));
        return preg_match('/^[A-Za-z0-9_\-:.]{1,128}$/', $k) ? $k : '';
    }

    private function replay(int $userId, string $scope, string $key): void
    {
        if ($key === '') return;
        $r = Db::one('SELECT id, response FROM idempotency_keys WHERE user_id = :u AND scope = :s AND idem_key = :k', ['u' => $userId, 's' => $scope, 'k' => $key]);
        if (!$r) return;
        if ($r->response === '') api_error('A request with this Idempotency-Key is still being processed — retry in a moment', 409);
        // A payment that has since expired or been cancelled is not handed back: shop plugins
        // reuse one key per order, and the customer must be able to try again.
        if ($scope === 'payment') {
            $pid = (string) (json_decode($r->response, true)['data']['id'] ?? '');
            $p = $pid !== '' ? Payment::findByPublicId($pid) : null;
            if ($p && in_array($p->status, ['EXPIRED', 'CANCELLED'], true)) { Db::exec('DELETE FROM idempotency_keys WHERE id = :id', ['id' => (int) $r->id]); return; }
        }
        header('Idempotency-Replayed: true'); header('Content-Type: application/json'); echo $r->response; wl_stop();
    }

    private function remember(int $userId, string $scope, string $key, array $payload): void
    {
        if ($key === '') return;
        $json = json_encode(['status' => 'success', 'message' => 'OK', 'data' => $payload, 'timestamp' => time()], JSON_UNESCAPED_SLASHES);
        try {
            // Fills a claim() placeholder, or stores fresh.
            if (Db::exec("UPDATE idempotency_keys SET response = :r WHERE user_id = :u AND scope = :s AND idem_key = :k AND response = ''", ['r' => $json, 'u' => $userId, 's' => $scope, 'k' => $key]) === 1) return;
            Db::insert('idempotency_keys', ['user_id' => $userId, 'scope' => $scope, 'idem_key' => $key, 'response' => $json, 'created_at' => now()]);
        } catch (Throwable $e) {}
    }

    /**
     * Reserve the key BEFORE doing the work (money-out endpoints): two concurrent requests
     * with the same key can't both pass — the loser gets a replay or a 409.
     */
    private function claim(int $userId, string $scope, string $key): void
    {
        if ($key === '') return;
        try {
            Db::insert('idempotency_keys', ['user_id' => $userId, 'scope' => $scope, 'idem_key' => $key, 'response' => '', 'created_at' => now()]);
        } catch (Throwable $e) {
            $this->replay($userId, $scope, $key);
            api_error('Idempotency-Key conflict — retry in a moment', 409);
        }
    }

    /** A claimed request that failed: free the key so a corrected retry can go through. */
    private function unclaim(int $userId, string $scope, string $key): void
    {
        if ($key !== '') Db::exec("DELETE FROM idempotency_keys WHERE user_id = :u AND scope = :s AND idem_key = :k AND response = ''", ['u' => $userId, 's' => $scope, 'k' => $key]);
    }

    // ── Payments ─────────────────────────────────────────────────────────────

    public function paymentCreate(): void
    {
        [$u, $test] = Auth::apiUserOrTest();
        $scope = $test ? 'test_payment' : 'payment';
        $idem = $this->idemKey();
        $this->replay((int) $u->id, $scope, $idem);
        $b = $this->body();
        // Test payments never reach upstream, so they are held to the same USD limits here
        // (live payments are checked in Payment::create, for every currency).
        $cur = strtoupper((string) ($b['currency'] ?? setting('default_currency', 'USD')));
        if ($test && $cur === 'USD' && ($err = Payment::limitError((float) ($b['amount'] ?? 0)))) api_error($err, 422);
        $r = $test ? TestPayment::create($u, $b) : Payment::create($u, $b, 'api');
        if (!$r['ok']) api_error($r['error'], (int) $r['code']);
        $out = $test ? TestPayment::toApi($r['payment']) : Payment::toApi($r['payment']);
        $this->remember((int) $u->id, $scope, $idem, $out);
        api_ok($out, $test ? 'Test payment created' : 'Payment created');
    }

    private function ownPayment(object $u): object
    {
        $id = (string) ($_GET['id'] ?? ($this->body()['id'] ?? ''));
        if (TestPayment::isTestId($id)) api_error('That is a test payment — use your wl_test_ key to read it', 404);
        $p = $id !== '' ? Payment::findByPublicId($id) : null;
        if (!$p || (int) $p->user_id !== (int) $u->id) api_error('Not found', 404);
        return $p;
    }

    /** A test payment owned by this merchant, or a 404 (a live id with a test key is a 404 too). */
    private function ownTestPayment(object $u): object
    {
        $id = (string) ($_GET['id'] ?? ($this->body()['id'] ?? ''));
        $tp = TestPayment::findByPublicId($id);
        if (!$tp || (int) $tp->user_id !== (int) $u->id) api_error('Not found (test keys only see test payments)', 404);
        return $tp;
    }

    public function paymentLookup(): void
    {
        [$u, $test] = Auth::apiUserOrTest();
        if ($test) api_ok(TestPayment::toApi($this->ownTestPayment($u)));
        $p = $this->ownPayment($u);
        if (!in_array($p->status, Payment::FINAL, true)) $p = Payment::sync($p);
        api_ok(Payment::toApi($p));
    }

    public function paymentCancel(): void
    {
        [$u, $test] = Auth::apiUserOrTest();
        if ($test) {
            $tp = $this->ownTestPayment($u);
            // Same answers as live: a completed payment is a 409, an already-closed one returns as is.
            if ($tp->status === 'COMPLETED') api_error('A completed payment cannot be cancelled', 409);
            if (in_array($tp->status, ['EXPIRED', 'CANCELLED'], true)) api_ok(TestPayment::toApi($tp));
            api_ok(TestPayment::toApi(TestPayment::complete($tp, 'CANCELLED')['payment']));
        }
        $p = $this->ownPayment($u);
        $r = Payment::cancel($p);
        if (!$r['ok']) api_error($r['error'], (int) $r['code']);
        api_ok(Payment::toApi(Payment::find((int) $p->id)));
    }

    /** POST /api/v1/payment/test-complete {id, status} — test key only. */
    public function paymentTestComplete(): void
    {
        [$u, $test] = Auth::apiUserOrTest();
        if (!$test) api_error('test-complete only works with your wl_test_ key', 403);
        $tp = $this->ownTestPayment($u);
        $r = TestPayment::complete($tp, (string) ($this->body()['status'] ?? 'COMPLETED'));
        if (!$r['ok']) api_error($r['error'], (int) $r['code']);
        api_ok(TestPayment::toApi($r['payment']), 'Test payment set to ' . $r['payment']->status);
    }

    public function payments(): void
    {
        [$u, $test] = Auth::apiUserOrTest();
        $limit = max(1, min(100, (int) ($_GET['limit'] ?? 25)));
        $offset = max(0, (int) ($_GET['offset'] ?? 0));
        $oid = trim((string) ($_GET['order_id'] ?? ''));
        if ($test) {
            $st = (string) ($_GET['status'] ?? '');
            api_ok([
                'total' => TestPayment::countFor((int) $u->id, $st, $oid), 'limit' => $limit, 'offset' => $offset,
                'items' => array_map([TestPayment::class, 'toApi'], TestPayment::listFor((int) $u->id, $limit, $offset, $st, $oid)),
            ]);
        }
        $f = ['status' => (string) ($_GET['status'] ?? ''), 'order_id' => $oid];
        api_ok([
            'total' => Payment::countFor((int) $u->id, $f), 'limit' => $limit, 'offset' => $offset,
            'items' => array_map([Payment::class, 'toApi'], Payment::listFor((int) $u->id, $f, $limit, $offset)),
        ]);
    }

    // ── Account ──────────────────────────────────────────────────────────────

    public function balance(): void
    {
        $u = Auth::apiUser();
        $b = Wallet::balance((int) $u->id);
        api_ok(['currency' => 'USD', 'available' => round($b['available'], 2), 'pending' => round($b['pending'], 2), 'lifetime_credited' => round($b['lifetime'], 2)]);
    }

    public function account(): void
    {
        $u = Auth::apiUser();
        api_ok([
            'account_id'    => $u->public_id,
            'email'         => $u->email,
            'business_name' => $u->business_name ?: null,
            'fee_percent'   => User::totalFeePercent($u),
            'fixed_fee'     => User::totalFeeFixed($u),
            'default_webhook' => $u->webhook_url ?: null,
            'created_at'    => gmdate('c', strtotime($u->created_at . ' UTC')),
        ]);
    }

    // ── Payouts ──────────────────────────────────────────────────────────────

    public function payoutEstimate(): void
    {
        $u = Auth::apiUser();
        $amt = (float) ($_GET['amount'] ?? 0);
        if ($amt <= 0) api_error('amount must be greater than zero', 422);
        $p = Payout::feePreview($u, $amt, (string) ($_GET['currency'] ?? 'BTC'), (string) ($_GET['network'] ?? ''));
        api_ok(['amount' => $p['amount'], 'fee' => $p['fee'], 'receive_estimate' => $p['receive_estimate'], 'currency' => $p['currency'], 'network' => $p['network']]);
    }

    public function payoutCreate(): void
    {
        $u = Auth::apiUser(true);
        $idem = $this->idemKey();
        $this->replay((int) $u->id, 'payout', $idem);
        $b = $this->body();
        RateLimit::guard('api-payout:' . $u->id, 20, 600);
        $this->claim((int) $u->id, 'payout', $idem);
        try {
            $r = Payout::request($u, (float) ($b['amount'] ?? 0), (string) ($b['currency'] ?? ''), (string) ($b['network'] ?? ''), (string) ($b['address'] ?? ''), 'api', $idem);
        } catch (Throwable $e) {
            $this->unclaim((int) $u->id, 'payout', $idem);
            throw $e;
        }
        if (!$r['ok']) { $this->unclaim((int) $u->id, 'payout', $idem); api_error($r['error'], (int) $r['code']); }
        $out = Payout::toApi($r['payout']);
        $this->remember((int) $u->id, 'payout', $idem, $out);
        api_ok($out, 'Payout requested');
    }

    public function payoutLookup(): void
    {
        $u = Auth::apiUser();
        $po = Payout::findByPublicId((string) ($_GET['id'] ?? ''));
        if (!$po || (int) $po->user_id !== (int) $u->id) api_error('Not found', 404);
        if ($po->status === 'PROCESSING' && (!$po->last_checked_at || time() - strtotime($po->last_checked_at . ' UTC') > 30)) $po = Payout::sync($po);
        api_ok(Payout::toApi($po));
    }

    public function payouts(): void
    {
        $u = Auth::apiUser();
        $limit = max(1, min(100, (int) ($_GET['limit'] ?? 25)));
        $offset = max(0, (int) ($_GET['offset'] ?? 0));
        api_ok(['total' => Payout::countFor((int) $u->id), 'limit' => $limit, 'offset' => $offset, 'items' => array_map([Payout::class, 'toApi'], Payout::listFor((int) $u->id, $limit, $offset))]);
    }

    // ── Payment links & donation pages ───────────────────────────────────────

    /** 404 unless at least one of these features is switched on. */
    private function needFeature(string ...$names): void
    {
        foreach ($names as $n) if (feature($n)) return;
        api_error('This feature is switched off on this site', 404);
    }

    private function page(): array
    {
        return [max(1, min(100, (int) ($_GET['limit'] ?? 25))), max(0, (int) ($_GET['offset'] ?? 0))];
    }

    private function ownLink(object $u): object
    {
        $id = (string) ($_GET['id'] ?? ($this->body()['id'] ?? ''));
        $l = $id !== '' ? Db::one('SELECT * FROM payment_links WHERE public_id = :p AND user_id = :u', ['p' => $id, 'u' => (int) $u->id]) : null;
        if (!$l) api_error('Not found', 404);
        return $l;
    }

    public function links(): void
    {
        $this->needFeature('links', 'donations');
        $u = Auth::apiUser();
        [$limit, $offset] = $this->page();
        $w = 'user_id = :u'; $p = ['u' => (int) $u->id];
        $kind = (string) ($_GET['kind'] ?? '');
        if (in_array($kind, PaymentLink::KINDS, true)) { $w .= ' AND kind = :k'; $p['k'] = $kind; }
        $rows = Db::all('SELECT * FROM payment_links WHERE ' . $w . ' ORDER BY id DESC LIMIT ' . $limit . ' OFFSET ' . $offset, $p);
        api_ok(['total' => (int) Db::val('SELECT COUNT(*) FROM payment_links WHERE ' . $w, $p), 'limit' => $limit, 'offset' => $offset,
            'items' => array_map([PaymentLink::class, 'toApi'], $rows)]);
    }

    public function linkCreate(): void
    {
        $this->needFeature('links', 'donations');
        $u = Auth::apiUser();
        $idem = $this->idemKey();
        $this->replay((int) $u->id, 'link', $idem);
        RateLimit::guard('api-links:' . $u->id, 60, 600);
        $b = $this->body();
        if (!isset($b['amount_type'])) $b['amount_type'] = isset($b['amount']) && $b['amount'] !== null && $b['amount'] !== '' ? 'fixed' : 'open';
        if (is_array($b['suggested'] ?? null)) $b['suggested'] = implode(',', $b['suggested']);
        if (!array_key_exists('collect_email', $b)) $b['collect_email'] = 1;
        [$data, $err] = PaymentLink::clean($b);
        if (!$data) api_error($err, 422);
        if (!feature($data['kind'] === 'donation' ? 'donations' : 'links')) api_error(($data['kind'] === 'donation' ? 'Donation pages' : 'Payment links') . ' are switched off on this site', 422);
        $out = PaymentLink::toApi(PaymentLink::find(PaymentLink::create($u, $data)));
        $this->remember((int) $u->id, 'link', $idem, $out);
        api_ok($out, $data['kind'] === 'donation' ? 'Donation page created' : 'Payment link created');
    }

    public function linkLookup(): void
    {
        $this->needFeature('links', 'donations');
        api_ok(PaymentLink::toApi($this->ownLink(Auth::apiUser())));
    }

    /** POST /link/update {id, …fields to change, active} — fields you leave out keep their value. */
    public function linkUpdate(): void
    {
        $this->needFeature('links', 'donations');
        $u = Auth::apiUser();
        $l = $this->ownLink($u);
        $b = $this->body();
        $cur = [
            'kind' => $l->kind, 'title' => $l->title, 'description' => $l->description,
            'amount_type' => $l->amount === null ? 'open' : 'fixed', 'amount' => $l->amount, 'currency' => $l->currency,
            'min_amount' => $l->min_amount, 'suggested' => $l->suggested, 'success_url' => $l->success_url, 'collect_email' => (int) $l->collect_email,
        ];
        if (is_array($b['suggested'] ?? null)) $b['suggested'] = implode(',', $b['suggested']);
        if (array_key_exists('amount', $b) && !isset($b['amount_type'])) $b['amount_type'] = $b['amount'] === null || $b['amount'] === '' ? 'open' : 'fixed';
        foreach (array_keys($cur) as $k) if ($k !== 'kind' && array_key_exists($k, $b)) $cur[$k] = $b[$k] ?? '';
        [$data, $err] = PaymentLink::clean($cur);
        if (!$data) api_error($err, 422);
        unset($data['kind']);
        if (array_key_exists('active', $b)) $data['active'] = filter_var($b['active'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        PaymentLink::update($l, $data);
        api_ok(PaymentLink::toApi(PaymentLink::find((int) $l->id)), 'Saved');
    }

    // ── Invoices ─────────────────────────────────────────────────────────────

    private function ownInvoice(object $u): object
    {
        $inv = Invoice::findOwned((int) $u->id, (string) ($_GET['id'] ?? ($this->body()['id'] ?? '')));
        if (!$inv) api_error('Not found', 404);
        return $inv;
    }

    public function invoices(): void
    {
        $this->needFeature('invoices');
        $u = Auth::apiUser();
        [$limit, $offset] = $this->page();
        $st = (string) ($_GET['status'] ?? '');
        api_ok(['total' => Invoice::countFor((int) $u->id, $st), 'limit' => $limit, 'offset' => $offset,
            'items' => array_map([Invoice::class, 'toApi'], Invoice::listFor((int) $u->id, $st, $limit, $offset))]);
    }

    /**
     * POST /invoice/create {customer_email, customer_name, currency, due_date, notes,
     * items: [{description, quantity, unit_price}], send: bool}
     */
    public function invoiceCreate(): void
    {
        $this->needFeature('invoices');
        $u = Auth::apiUser();
        $idem = $this->idemKey();
        $this->replay((int) $u->id, 'invoice', $idem);
        RateLimit::guard('api-invoices:' . $u->id, 60, 600);
        $b = $this->body();
        $items = is_array($b['items'] ?? null) ? array_values($b['items']) : [];
        foreach ($items as $i => $it) {
            if (!is_array($it)) api_error('items[' . $i . '] must be an object with description, quantity and unit_price', 422);
            $b['item_desc'][$i]  = (string) ($it['description'] ?? '');
            $b['item_qty'][$i]   = (string) ($it['quantity'] ?? 1);
            $b['item_price'][$i] = (string) ($it['unit_price'] ?? 0);
        }
        [$data, $lines, $err] = Invoice::clean($b);
        if (!$data) api_error($err, 422);
        $send = filter_var($b['send'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($send && $data['customer_email'] === '') api_error('customer_email is required to send the invoice', 422);
        if ($send) $this->mailGuard($u, $data['customer_email']);
        $inv = Invoice::find(Invoice::create($u, $data, $lines));
        if ($send) Invoice::send($inv);
        $out = Invoice::toApi(Invoice::find((int) $inv->id));
        $this->remember((int) $u->id, 'invoice', $idem, $out);
        api_ok($out, $send ? 'Invoice created and sent' : 'Invoice created');
    }

    public function invoiceLookup(): void
    {
        $this->needFeature('invoices');
        $inv = $this->ownInvoice(Auth::apiUser());
        if ($inv->status === 'open' && $inv->payment_id) {
            $p = Payment::find((int) $inv->payment_id);
            if ($p && $p->status === 'COMPLETED') { Invoice::markPaid($inv, $p); $inv = Invoice::find((int) $inv->id); }
        }
        api_ok(Invoice::toApi($inv));
    }

    /** POST /invoice/send {id, email: true} — finalise a draft (or re-send), emailing the customer unless email=false. */
    public function invoiceSend(): void
    {
        $this->needFeature('invoices');
        $u = Auth::apiUser();
        $inv = $this->ownInvoice($u);
        RateLimit::guard('api-invoice-send:' . $u->id, 30, 600);
        $email = filter_var($this->body()['email'] ?? true, FILTER_VALIDATE_BOOLEAN);
        if ($email && $inv->customer_email !== '') $this->mailGuard($u, $inv->customer_email);
        $r = Invoice::send($inv, $email);
        if (!$r['ok']) api_error($r['error'], 409);
        $out = Invoice::toApi(Invoice::find((int) $inv->id));
        $out['emailed'] = (bool) $r['emailed'];
        api_ok($out, $r['emailed'] ? 'Invoice sent to ' . $inv->customer_email : 'Invoice is open');
    }

    public function invoiceVoid(): void
    {
        $this->needFeature('invoices');
        $inv = $this->ownInvoice(Auth::apiUser());
        if ($inv->status === 'void') api_error('This invoice is already void', 409);
        if (!Invoice::void($inv)) api_error('This invoice is paid, or its customer has already started paying — it cannot be voided', 409);
        api_ok(Invoice::toApi(Invoice::find((int) $inv->id)), 'Invoice voided');
    }

    /** Emails to customers go out through this site's mail server: cap per merchant and per recipient. */
    private function mailGuard(object $u, string $to): void
    {
        RateLimit::guard('mail-user:' . $u->id, 30, 3600);
        if (!RateLimit::check('mail-to:' . strtolower($to), 5, 3600)) api_error('This customer has been emailed several times in the last hour — try again later', 429);
    }

    // ── Subscriptions ────────────────────────────────────────────────────────

    private function ownPlan(object $u, string $field = 'id'): object
    {
        $pl = Subscription::plan((int) $u->id, (string) ($_GET[$field] ?? ($this->body()[$field] ?? '')));
        if (!$pl) api_error('Plan not found', 404);
        return $pl;
    }

    private function ownSubscription(object $u): object
    {
        $sub = Subscription::find((int) $u->id, (string) ($_GET['id'] ?? ($this->body()['id'] ?? '')));
        if (!$sub) api_error('Not found', 404);
        return $sub;
    }

    public function plans(): void
    {
        $this->needFeature('subscriptions');
        $u = Auth::apiUser();
        $rows = Subscription::plans((int) $u->id, filter_var($_GET['active'] ?? false, FILTER_VALIDATE_BOOLEAN));
        api_ok(['total' => count($rows), 'items' => array_map([Subscription::class, 'planToApi'], $rows)]);
    }

    public function planCreate(): void
    {
        $this->needFeature('subscriptions');
        $u = Auth::apiUser();
        $idem = $this->idemKey();
        $this->replay((int) $u->id, 'plan', $idem);
        RateLimit::guard('api-plans:' . $u->id, 60, 600);
        $r = Subscription::createPlan($u, $this->body());
        if (!$r['ok']) api_error($r['error'], 422);
        $out = Subscription::planToApi(Db::one('SELECT * FROM subscription_plans WHERE id = :id', ['id' => (int) $r['id']]));
        $this->remember((int) $u->id, 'plan', $idem, $out);
        api_ok($out, 'Plan created');
    }

    /** POST /subscription/plan/update {id, active} — archive or restore. Existing subscribers keep billing either way. */
    public function planUpdate(): void
    {
        $this->needFeature('subscriptions');
        $pl = $this->ownPlan(Auth::apiUser());
        $b = $this->body();
        if (!array_key_exists('active', $b)) api_error('Send active: true or false', 422);
        Db::update('subscription_plans', ['active' => filter_var($b['active'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0], 'id = :id', ['id' => (int) $pl->id]);
        api_ok(Subscription::planToApi(Db::one('SELECT * FROM subscription_plans WHERE id = :id', ['id' => (int) $pl->id])), 'Saved');
    }

    public function subscriptions(): void
    {
        $this->needFeature('subscriptions');
        $u = Auth::apiUser();
        [$limit, $offset] = $this->page();
        $w = 'user_id = :u'; $p = ['u' => (int) $u->id];
        $st = (string) ($_GET['status'] ?? '');
        if (in_array($st, ['active', 'cancelled'], true)) { $w .= ' AND status = :s'; $p['s'] = $st; }
        $rows = Db::all('SELECT * FROM subscriptions WHERE ' . $w . ' ORDER BY id DESC LIMIT ' . $limit . ' OFFSET ' . $offset, $p);
        api_ok(['total' => (int) Db::val('SELECT COUNT(*) FROM subscriptions WHERE ' . $w, $p), 'limit' => $limit, 'offset' => $offset,
            'items' => array_map([Subscription::class, 'toApi'], $rows)]);
    }

    /** POST /subscription/create {plan_id, customer_email, customer_name, start_date} */
    public function subscriptionCreate(): void
    {
        $this->needFeature('subscriptions');
        $u = Auth::apiUser();
        $idem = $this->idemKey();
        $this->replay((int) $u->id, 'subscription', $idem);
        RateLimit::guard('api-subs:' . $u->id, 60, 600);
        $pl = $this->ownPlan($u, 'plan_id');
        if (!$pl->active) api_error('This plan is archived — restore it or pick another', 422);
        $r = Subscription::subscribe($u, $pl, $this->body());
        if (!$r['ok']) api_error($r['error'], 422);
        $out = Subscription::toApi(Db::one('SELECT * FROM subscriptions WHERE id = :id', ['id' => (int) $r['id']]));
        $this->remember((int) $u->id, 'subscription', $idem, $out);
        api_ok($out, 'Subscription created');
    }

    public function subscriptionLookup(): void
    {
        $this->needFeature('subscriptions');
        api_ok(Subscription::toApi($this->ownSubscription(Auth::apiUser())));
    }

    public function subscriptionCancel(): void
    {
        $this->needFeature('subscriptions');
        $sub = $this->ownSubscription(Auth::apiUser());
        if ($sub->status !== 'active') api_error('This subscription is already cancelled', 409);
        Subscription::cancel($sub);
        api_ok(Subscription::toApi(Db::one('SELECT * FROM subscriptions WHERE id = :id', ['id' => (int) $sub->id])), 'Subscription cancelled');
    }

    // ── Public ───────────────────────────────────────────────────────────────

    public function methods(): void
    {
        RateLimit::guard('methods:' . client_ip(), 60, 60);
        $coins = CryptoPayr::methods();
        api_ok(['coins' => $coins, 'count' => count($coins)]);
    }

    public function rates(): void
    {
        RateLimit::guard('rates:' . client_ip(), 60, 60);
        $rates = CryptoPayr::rates();
        $coin = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['coin'] ?? '')));
        if ($coin !== '') {
            if (!isset($rates[$coin])) api_error('Unknown currency: ' . $coin, 404);
            api_ok(['currency' => $coin, 'usd_rate' => (float) $rates[$coin], 'base' => 'USD']);
        }
        api_ok(['base' => 'USD', 'rates' => $rates, 'count' => count($rates)]);
    }
}
