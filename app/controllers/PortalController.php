<?php
/**
 * Merchant portal.
 */
declare(strict_types=1);

class PortalController
{
    private function gate(): object
    {
        $u = Auth::requireUser();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') csrf_check();
        return $u;
    }

    public function dashboard(): void
    {
        $u = $this->gate();
        View::render('portal/dashboard', [
            'title'   => 'Dashboard',
            'user'    => $u,
            'bal'     => Wallet::balance((int) $u->id),
            'stats'   => User::stats((int) $u->id),
            'vol'     => Payment::volumeStats((int) $u->id),
            'series'  => Payment::dailySeries(30, (int) $u->id),
            'recent'  => Payment::listFor((int) $u->id, [], 8),
            'payouts' => Payout::listFor((int) $u->id, 5),
        ], 'portal');
    }

    public function payments(): void
    {
        $u = $this->gate();
        $f = ['status' => (string) ($_GET['status'] ?? ''), 'q' => trim((string) ($_GET['q'] ?? ''))];
        $pg = View::pager(Payment::countFor((int) $u->id, $f), 25);
        View::render('portal/payments', [
            'title' => 'Payments', 'user' => $u, 'f' => $f, 'pg' => $pg,
            'rows'  => Payment::listFor((int) $u->id, $f, $pg['per'], $pg['offset']),
        ], 'portal');
    }

    public function newPayment(): void
    {
        $u = $this->gate();
        $error = ''; $old = ['currency' => setting('default_currency', 'USD')];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            RateLimit::guard('newpay:' . $u->id, 60, 600);
            $old = array_map(fn($v) => is_string($v) ? trim($v) : '', $_POST);
            $r = Payment::create($u, $old, 'portal');
            if (!$r['ok']) $error = $r['error'];
            else {
                $p = $r['payment'];
                if (!empty($old['send_email']) && $p->customer_email !== '' && RateLimit::check('mail-user:' . $u->id, 30, 3600) && RateLimit::check('mail-to:' . strtolower($p->customer_email), 5, 3600)) {
                    $m = Mailer::customerInvoice($p, $u->business_name ?: setting('site_title'));
                    flash($m['ok'] ? 'success' : 'warning', $m['ok'] ? 'Payment link emailed to ' . $p->customer_email : 'Payment created, but the email could not be sent.');
                } else {
                    flash('success', 'Payment created. Share the checkout link with your customer.');
                }
                redirect('/portal/payments/' . $p->public_id);
            }
        }
        View::render('portal/payment-new', ['title' => 'New payment', 'user' => $u, 'error' => $error, 'old' => $old, 'currencies' => ['USD', 'EUR', 'GBP', 'CAD', 'AUD', 'CHF', 'JPY', 'INR', 'BRL', 'TRY', 'NGN', 'ZAR']], 'portal');
    }

    private function ownPayment(object $u, string $id): object
    {
        $p = Payment::findByPublicId($id);
        if (!$p || (int) $p->user_id !== (int) $u->id) { http_response_code(404); View::render('errors/404', ['title' => 'Not found'], 'portal'); wl_stop(); }
        return $p;
    }

    public function payment(string $id): void
    {
        $u = $this->gate();
        $p = $this->ownPayment($u, $id);
        if (!in_array($p->status, Payment::FINAL, true)) $p = Payment::sync($p);
        View::render('portal/payment', ['title' => 'Payment ' . $p->public_id, 'user' => $u, 'p' => $p, 'hooks' => WebhookOut::forPayment((int) $p->id)], 'portal');
    }

    public function paymentAction(string $id): void
    {
        $u = $this->gate();
        $p = $this->ownPayment($u, $id);
        $a = (string) ($_POST['action'] ?? '');
        if ($a === 'cancel') {
            $r = Payment::cancel($p);
            flash($r['ok'] ? 'success' : 'danger', $r['ok'] ? 'Payment cancelled.' : $r['error']);
        } elseif ($a === 'resend_webhook') {
            $hooks = WebhookOut::forPayment((int) $p->id);
            if ($hooks) { $ok = WebhookOut::resend((int) $hooks[0]->id); flash($ok ? 'success' : 'warning', $ok ? 'Webhook delivered.' : 'Webhook re-sent but the endpoint did not answer 2xx.'); }
            elseif ($p->webhook_url !== '' && $p->status === 'COMPLETED') { WebhookOut::queuePayment($p, 'COMPLETED'); flash('success', 'Webhook sent.'); }
            else flash('warning', 'No webhook URL on this payment.');
        } elseif ($a === 'email') {
            RateLimit::guard('mail-user:' . $u->id, 30, 3600);
            if (!RateLimit::check('mail-to:' . strtolower($p->customer_email), 5, 3600)) { flash('danger', 'This customer has been emailed several times already — try again later.'); redirect('/portal/payments/' . $p->public_id); }
            $m = Mailer::customerInvoice($p, $u->business_name ?: setting('site_title'));
            flash($m['ok'] ? 'success' : 'danger', $m['ok'] ? 'Payment link emailed.' : ('Could not send: ' . $m['error']));
        }
        redirect('/portal/payments/' . $p->public_id);
    }

    public function payouts(): void
    {
        $u = $this->gate();
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            RateLimit::guard('payout:' . $u->id, 10, 600);
            if (empty($_POST['confirm'])) $error = 'Tick the confirmation box: crypto transfers cannot be reversed.';
            else {
                $r = Payout::request($u, (float) ($_POST['amount'] ?? 0), (string) ($_POST['currency'] ?? ''), (string) ($_POST['network'] ?? ''), (string) ($_POST['address'] ?? ''), 'portal');
                if ($r['ok']) {
                    flash('success', !empty($r['ambiguous']) ? 'Payout submitted and awaiting confirmation.' : 'Payout submitted. It usually confirms within minutes.');
                    redirect('/portal/payouts');
                }
                $error = $r['error'];
            }
        }
        $pg = View::pager(Payout::countFor((int) $u->id), 20);
        View::render('portal/payouts', [
            'title' => 'Payouts', 'user' => $u, 'error' => $error, 'pg' => $pg,
            'bal'   => Wallet::balance((int) $u->id),
            'coins' => Payout::coins(),
            'rows'  => Payout::listFor((int) $u->id, $pg['per'], $pg['offset']),
            'min'   => max(1.0, Settings::float('min_payout_usd')),
            'old'   => $_POST,
        ], 'portal');
    }

    public function payoutEstimate(): void
    {
        $u = Auth::requireUser();
        RateLimit::guard('poest:' . $u->id, 60, 60);
        $amt = (float) ($_GET['amount'] ?? 0);
        if ($amt <= 0) api_error('amount required', 422);
        $prev = Payout::feePreview($u, $amt, (string) ($_GET['currency'] ?? 'BTC'), (string) ($_GET['network'] ?? ''));
        api_ok(['amount' => $prev['amount'], 'fee' => $prev['fee'], 'receive_estimate' => $prev['receive_estimate'], 'currency' => $prev['currency'], 'network' => $prev['network']]);
    }

    public function ledger(): void
    {
        $u = $this->gate();
        $total = (int) Db::val('SELECT COUNT(*) FROM ledger WHERE user_id = :u', ['u' => $u->id]);
        $pg = View::pager($total, 50);
        if (($_GET['export'] ?? '') === 'csv') {
            header('Content-Type: text/csv'); header('Content-Disposition: attachment; filename="ledger.csv"');
            $out = fopen('php://output', 'w');
            fputcsv($out, ['date', 'type', 'reference', 'amount', 'balance_after', 'note']);
            foreach (Db::all('SELECT * FROM ledger WHERE user_id = :u ORDER BY id ASC', ['u' => $u->id]) as $r) {
                fputcsv($out, [$r->created_at, $r->type, $r->ref_type . '#' . $r->ref_id, $r->amount, $r->balance_after, $r->note]);
            }
            fclose($out); wl_stop();
        }
        View::render('portal/ledger', ['title' => 'Balance history', 'user' => $u, 'pg' => $pg, 'rows' => Wallet::history((int) $u->id, $pg['per'], $pg['offset']), 'bal' => Wallet::balance((int) $u->id)], 'portal');
    }

    public function developers(): void
    {
        $u = $this->gate();
        $newWk = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $a = (string) ($_POST['action'] ?? '');
            if ($a === 'rotate_api') { User::rotateApiKey((int) $u->id); Log::info('API_KEY_ROTATED', '', (int) $u->id); flash('warning', 'API key rotated. Update your integration — the old key stopped working.'); }
            elseif ($a === 'rotate_wk') { $newWk = User::rotateWithdrawalKey((int) $u->id); Log::info('WK_ROTATED', '', (int) $u->id); flash('success', 'Withdrawal key generated. Copy it now — it is shown once.'); }
            elseif ($a === 'rotate_test' && feature('test_mode')) { User::rotateTestKey((int) $u->id); flash('success', 'Test key rotated.'); }
            elseif ($a === 'test_payment' && feature('test_mode')) {
                $r = TestPayment::create($u, ['amount' => 10, 'currency' => 'USD', 'description' => 'Test payment', 'order_id' => 'TEST-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6))]);
                if ($r['ok']) flash('success', 'Test payment created: open its checkout from the list below and pick an outcome.');
            }
            elseif ($a === 'test_complete' && feature('test_mode')) {
                $tp = TestPayment::findByPublicId((string) ($_POST['id'] ?? ''));
                if ($tp && (int) $tp->user_id === (int) $u->id && ($_POST['status'] ?? '') !== '') {
                    $r = TestPayment::complete($tp, (string) $_POST['status']);
                    flash($r['ok'] ? 'success' : 'danger', $r['ok'] ? 'Test payment set to ' . $r['payment']->status . ($tp->webhook_url !== '' ? ' — webhook sent.' : ' (no webhook URL set).') : $r['error']);
                }
            }
            elseif ($a === 'urls') {
                $upd = [];
                foreach (['webhook_url', 'success_url', 'cancel_url'] as $k) {
                    $v = trim((string) ($_POST[$k] ?? ''));
                    if ($v !== '' && !safe_public_url($v)) { flash('danger', ucfirst(str_replace('_', ' ', $k)) . ' must be a public http(s) URL.'); redirect('/portal/developers'); }
                    $upd[$k] = substr($v, 0, 500);
                }
                Db::update('users', $upd + ['updated_at' => now()], 'id = :id', ['id' => (int) $u->id]);
                flash('success', 'URLs saved.');
            }
            if ($newWk === null) redirect('/portal/developers');
            $u = User::find((int) $u->id);
        }
        View::render('portal/developers', [
            'title' => 'Developers', 'user' => $u, 'newWk' => $newWk, 'hooks' => WebhookOut::recent((int) $u->id, 20),
            'testKey' => feature('test_mode') ? User::testKey($u) : '',
            'tests'   => feature('test_mode') ? TestPayment::listFor((int) $u->id, 8) : [],
        ], 'portal');
    }

    public function settings(): void
    {
        $u = $this->gate();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $a = (string) ($_POST['action'] ?? '');
            if ($a === 'profile') {
                $web = trim((string) ($_POST['website'] ?? ''));
                if ($web !== '' && !http_url($web)) { flash('danger', 'Website must be a full URL.'); redirect('/portal/settings'); }
                Db::update('users', [
                    'name'          => substr(trim((string) ($_POST['name'] ?? '')), 0, 120),
                    'business_name' => substr(trim((string) ($_POST['business_name'] ?? '')), 0, 120),
                    'website'       => substr($web, 0, 255),
                    'updated_at'    => now(),
                ], 'id = :id', ['id' => (int) $u->id]);
                flash('success', 'Profile saved.');
            } elseif ($a === 'password') {
                if (!password_verify((string) ($_POST['current'] ?? ''), $u->password_hash)) flash('danger', 'Current password is wrong.');
                elseif (strlen((string) ($_POST['password'] ?? '')) < 8) flash('danger', 'New password must be at least 8 characters.');
                elseif ($_POST['password'] !== ($_POST['password2'] ?? '')) flash('danger', 'Passwords do not match.');
                else { User::setPassword((int) $u->id, (string) $_POST['password']); Log::info('PASSWORD_CHANGED', '', (int) $u->id); flash('success', 'Password changed.'); }
            } elseif ($a === '2fa_start') {
                $_SESSION['2fa_setup'] = TwoFactor::newSecret();
            } elseif ($a === '2fa_cancel') {
                unset($_SESSION['2fa_setup']);
            } elseif ($a === '2fa_enable') {
                $secret = (string) ($_SESSION['2fa_setup'] ?? '');
                $codes = $secret !== '' && !TwoFactor::enabled($u) ? TwoFactor::enable((int) $u->id, $secret, (string) ($_POST['code'] ?? '')) : null;
                if ($codes === null) flash('danger', 'That code did not match. Scan the QR code again and enter the current 6-digit code.');
                else { unset($_SESSION['2fa_setup']); $_SESSION['2fa_codes'] = $codes; flash('success', 'Two-factor authentication is on.'); }
            } elseif ($a === '2fa_disable' || $a === '2fa_backup') {
                $okPw = $a === '2fa_backup' || password_verify((string) ($_POST['current'] ?? ''), $u->password_hash);
                if (!TwoFactor::enabled($u)) flash('warning', 'Two-factor authentication is already off.');
                elseif (!$okPw || !TwoFactor::verifyLogin($u, (string) ($_POST['code'] ?? ''))) flash('danger', $okPw ? 'That code did not work.' : 'Current password is wrong.');
                elseif ($a === '2fa_disable') { TwoFactor::disable((int) $u->id); flash('warning', 'Two-factor authentication is off.'); }
                else { $_SESSION['2fa_codes'] = TwoFactor::regenerateBackup((int) $u->id); flash('success', 'New backup codes generated. The old ones no longer work.'); }
            }
            redirect('/portal/settings' . (str_starts_with($a, '2fa') ? '#security' : ''));
        }
        $codes = $_SESSION['2fa_codes'] ?? null;
        unset($_SESSION['2fa_codes']);
        View::render('portal/settings', ['title' => 'Settings', 'user' => $u, 'setupSecret' => (string) ($_SESSION['2fa_setup'] ?? ''), 'backupCodes' => $codes], 'portal');
    }

    // ── Payment links & donation pages ───────────────────────────────────────

    private function linksEnabled(): bool
    {
        return feature('links') || feature('donations');
    }

    private function notFound(): never
    {
        http_response_code(404); View::render('errors/404', ['title' => 'Not found'], 'portal'); wl_stop();
    }

    public function links(): void
    {
        $u = $this->gate();
        if (!$this->linksEnabled()) $this->notFound();
        $error = ''; $old = ['kind' => feature('links') ? 'link' : 'donation', 'currency' => setting('default_currency', 'USD'), 'collect_email' => 1, 'amount_type' => 'fixed'];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            RateLimit::guard('links:' . $u->id, 30, 600);
            $old = $_POST;
            [$data, $error] = PaymentLink::clean($_POST);
            if ($data && !feature($data['kind'] === 'donation' ? 'donations' : 'links')) { $data = null; $error = 'That type is switched off on this site.'; }
            if ($data) {
                $id = PaymentLink::create($u, $data);
                flash('success', ($data['kind'] === 'donation' ? 'Donation page' : 'Payment link') . ' created. Share the link below.');
                redirect('/portal/links/' . PaymentLink::find($id)->public_id);
            }
        }
        $rows = PaymentLink::listFor((int) $u->id);
        $stats = [];
        foreach ($rows as $l) $stats[$l->id] = PaymentLink::stats($l);
        View::render('portal/links', ['title' => 'Payment links', 'user' => $u, 'rows' => $rows, 'stats' => $stats, 'error' => $error, 'old' => $old], 'portal');
    }

    public function link(string $id): void
    {
        $u = $this->gate();
        if (!$this->linksEnabled()) $this->notFound();
        $l = Db::one('SELECT * FROM payment_links WHERE public_id = :p AND user_id = :u', ['p' => $id, 'u' => (int) $u->id]);
        if (!$l) $this->notFound();
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $a = (string) ($_POST['action'] ?? '');
            if ($a === 'toggle') { PaymentLink::update($l, ['active' => $l->active ? 0 : 1]); flash('success', $l->active ? 'Link paused — it no longer accepts payments.' : 'Link is live again.'); redirect('/portal/links/' . $l->public_id); }
            if ($a === 'delete') { Db::exec('DELETE FROM payment_links WHERE id = :id', ['id' => (int) $l->id]); flash('success', 'Link deleted. Payments made through it are kept.'); redirect('/portal/links'); }
            [$data, $error] = PaymentLink::clean($_POST + ['kind' => $l->kind]);
            if ($data) { unset($data['kind']); PaymentLink::update($l, $data); flash('success', 'Saved.'); redirect('/portal/links/' . $l->public_id); }
        }
        $payments = Db::all('SELECT * FROM payments WHERE user_id = :u AND metadata = :m ORDER BY id DESC LIMIT 15', ['u' => (int) $u->id, 'm' => $l->public_id]);
        View::render('portal/link', ['title' => $l->title, 'user' => $u, 'l' => $l, 'stats' => PaymentLink::stats($l), 'payments' => $payments, 'error' => $error], 'portal');
    }

    // ── Invoices ─────────────────────────────────────────────────────────────

    public function invoices(): void
    {
        $u = $this->gate();
        if (!feature('invoices')) $this->notFound();
        $st = (string) ($_GET['status'] ?? '');
        $pg = View::pager(Invoice::countFor((int) $u->id, $st), 25);
        View::render('portal/invoices', ['title' => 'Invoices', 'user' => $u, 'status' => $st, 'pg' => $pg, 'rows' => Invoice::listFor((int) $u->id, $st, $pg['per'], $pg['offset'])], 'portal');
    }

    public function newInvoice(): void
    {
        $u = $this->gate();
        if (!feature('invoices')) $this->notFound();
        $error = ''; $old = ['currency' => setting('default_currency', 'USD'), 'item_desc' => [''], 'item_qty' => ['1'], 'item_price' => ['']];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            RateLimit::guard('inv:' . $u->id, 60, 600);
            $old = $_POST;
            [$data, $items, $error] = Invoice::clean($_POST);
            if ($data) {
                $id = Invoice::create($u, $data, $items);
                $inv = Invoice::find($id);
                if (($_POST['then'] ?? '') === 'send') {
                    $r = Invoice::send($inv);
                    flash('success', $r['emailed'] ? 'Invoice sent to ' . $inv->customer_email . '.' : 'Invoice finalised. Copy its link to share it.');
                } else {
                    flash('success', 'Draft saved.');
                }
                redirect('/portal/invoices/' . $inv->public_id);
            }
        }
        View::render('portal/invoice-edit', ['title' => 'New invoice', 'user' => $u, 'error' => $error, 'old' => $old, 'inv' => null], 'portal');
    }

    public function invoice(string $id): void
    {
        $u = $this->gate();
        if (!feature('invoices') && !feature('subscriptions')) $this->notFound();
        $inv = Invoice::findOwned((int) $u->id, $id);
        if (!$inv) $this->notFound();
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $a = (string) ($_POST['action'] ?? '');
            if ($a === 'send') {
                RateLimit::guard('mail-user:' . $u->id, 30, 3600);
                if ($inv->customer_email !== '' && !RateLimit::check('mail-to:' . strtolower($inv->customer_email), 5, 3600)) { flash('danger', 'This customer has been emailed several times already — try again later.'); redirect('/portal/invoices/' . $inv->public_id); }
                $r = Invoice::send($inv); flash($r['ok'] ? 'success' : 'danger', $r['ok'] ? ($r['emailed'] ? 'Invoice emailed to ' . $inv->customer_email . '.' : 'Invoice is open. Share its link with your customer.') : $r['error']); redirect('/portal/invoices/' . $inv->public_id);
            }
            if ($a === 'void') { $ok = Invoice::void($inv); flash($ok ? 'success' : 'danger', $ok ? 'Invoice voided.' : 'This invoice is paid, or the customer has already started paying — it can no longer be voided.'); redirect('/portal/invoices/' . $inv->public_id); }
            if ($a === 'save' && $inv->status === 'draft') {
                [$data, $items, $error] = Invoice::clean($_POST);
                if ($data) { Invoice::updateDraft($inv, $data, $items); flash('success', 'Draft saved.'); redirect('/portal/invoices/' . $inv->public_id); }
            }
        }
        if ($inv->status === 'draft' && ($_GET['edit'] ?? '') === '1' || $error !== '') {
            $items = Invoice::items((int) $inv->id);
            $old = (array) $inv + ['item_desc' => array_column($items, 'description'), 'item_qty' => array_column($items, 'quantity'), 'item_price' => array_column($items, 'unit_price')];
            if ($error !== '') $old = $_POST;
            View::render('portal/invoice-edit', ['title' => 'Edit ' . $inv->number, 'user' => $u, 'error' => $error, 'old' => $old, 'inv' => $inv], 'portal');
            return;
        }
        $p = $inv->payment_id ? Payment::find((int) $inv->payment_id) : null;
        View::render('portal/invoice', ['title' => $inv->number, 'user' => $u, 'inv' => $inv, 'items' => Invoice::items((int) $inv->id), 'payment' => $p], 'portal');
    }

    // ── Subscriptions ────────────────────────────────────────────────────────

    public function subscriptions(): void
    {
        $u = $this->gate();
        if (!feature('subscriptions')) $this->notFound();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $a = (string) ($_POST['action'] ?? '');
            RateLimit::guard('subs:' . $u->id, 60, 600);
            if ($a === 'plan') {
                $r = Subscription::createPlan($u, $_POST);
                flash($r['ok'] ? 'success' : 'danger', $r['ok'] ? 'Plan created. Add a subscriber to start billing.' : $r['error']);
            } elseif ($a === 'plan_toggle') {
                $pl = Subscription::plan((int) $u->id, (string) ($_POST['id'] ?? ''));
                if ($pl) { Db::update('subscription_plans', ['active' => $pl->active ? 0 : 1], 'id = :id', ['id' => (int) $pl->id]); flash('success', $pl->active ? 'Plan archived: no new subscribers, existing ones keep billing.' : 'Plan restored.'); }
            } elseif ($a === 'subscribe') {
                $pl = Subscription::plan((int) $u->id, (string) ($_POST['plan'] ?? ''));
                $r = $pl && $pl->active ? Subscription::subscribe($u, $pl, $_POST) : ['ok' => false, 'error' => 'Pick an active plan.'];
                flash($r['ok'] ? 'success' : 'danger', $r['ok'] ? 'Subscriber added. Their first invoice goes out on the start date.' : $r['error']);
            } elseif ($a === 'cancel') {
                $sub = Subscription::find((int) $u->id, (string) ($_POST['id'] ?? ''));
                if ($sub && $sub->status === 'active') { Subscription::cancel($sub); flash('success', 'Subscription cancelled. No further invoices will be sent.'); }
            }
            redirect('/portal/subscriptions');
        }
        View::render('portal/subscriptions', ['title' => 'Subscriptions', 'user' => $u, 'plans' => Subscription::plans((int) $u->id), 'subs' => Subscription::listFor((int) $u->id)], 'portal');
    }

    // ── Point of sale ────────────────────────────────────────────────────────

    public function pos(): void
    {
        $u = $this->gate();
        if (!feature('pos')) $this->notFound();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            RateLimit::guard('pos:' . $u->id, 120, 600);
            $amount = round((float) str_replace(',', '.', (string) ($_POST['amount'] ?? '')), 2);
            if ($amount <= 0) api_error('Enter an amount', 422);
            $r = Payment::create($u, ['amount' => $amount, 'currency' => (string) ($_POST['currency'] ?? setting('default_currency', 'USD')), 'description' => substr(trim((string) ($_POST['note'] ?? '')), 0, 120) ?: 'In-store sale', 'order_id' => 'POS-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8))], 'pos');
            if (!$r['ok']) api_error($r['error'], (int) $r['code']);
            $p = $r['payment'];
            api_ok(['id' => $p->public_id, 'checkout_url' => Payment::checkoutUrl($p), 'amount' => number_format((float) $p->amount, 2) . ' ' . $p->currency, 'status_url' => url('/portal/pos/' . $p->public_id)]);
        }
        View::render('portal/pos', ['title' => 'Point of sale', 'user' => $u, 'currency' => setting('default_currency', 'USD')], 'portal');
    }

    public function posStatus(string $id): void
    {
        $u = Auth::requireUser();
        $p = Payment::findByPublicId($id);
        if (!$p || (int) $p->user_id !== (int) $u->id) api_error('Not found', 404);
        RateLimit::guard('posst:' . $u->id, 240, 60);
        $p = Payment::sync($p);
        api_ok(['status' => $p->status, 'coin' => $p->coin]);
    }

    // ── Shop plugins ─────────────────────────────────────────────────────────

    public function plugins(): void
    {
        $u = $this->gate();
        if (!feature('plugins')) $this->notFound();
        View::render('portal/plugins', ['title' => 'Shop plugins', 'user' => $u, 'names' => PluginBuilder::names()], 'portal');
    }

    public function pluginDownload(string $type): void
    {
        $u = Auth::requireUser();
        if (!feature('plugins') || !isset(PluginBuilder::PLUGINS[$type])) $this->notFound();
        RateLimit::guard('plugindl:' . $u->id, 30, 600);
        $zip = PluginBuilder::build($type);
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . PluginBuilder::fileName($type) . '"');
        header('Content-Length: ' . filesize($zip));
        readfile($zip);
        @unlink($zip);
        Log::info('PLUGIN_DOWNLOAD', $type, (int) $u->id);
        wl_stop();
    }
}
