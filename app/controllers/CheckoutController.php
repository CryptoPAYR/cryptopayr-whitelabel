<?php
/**
 * Buyer-facing hosted checkout. Fully on this domain: coin picker → deposit
 * page (address + QR + timer) → confirmation. Settlement is decided upstream
 * and mirrored by Payment::sync(); the browser never declares a payment paid.
 */
declare(strict_types=1);

class CheckoutController
{
    private function load(string $id): object
    {
        $p = Payment::findByPublicId($id);
        if (!$p) { http_response_code(404); View::render('errors/404', ['title' => t('err.404_title')], 'checkout'); wl_stop(); }
        return $p;
    }

    public function show(string $id): void
    {
        if (TestPayment::isTestId($id)) { $this->showTest($id); return; }
        $p = $this->load($id);
        $p = Payment::sync($p);
        $merchant = User::find((int) $p->user_id);
        $coins = [];
        if (!in_array($p->status, Payment::FINAL, true) && $p->address === '') {
            $coins = CryptoPayr::methods();
        }
        View::render('checkout/checkout', [
            'title'    => t('cx.title', ['amount' => number_format((float) $p->amount, 2) . ' ' . $p->currency]),
            'p'        => $p,
            'merchant' => $merchant,
            'coins'    => $coins,
            'rates'    => $coins ? CryptoPayr::rates() : [],
        ], 'checkout');
    }

    private function loadTest(string $id): object
    {
        $tp = feature('test_mode') ? TestPayment::findByPublicId($id) : null;
        if (!$tp) { http_response_code(404); View::render('errors/404', ['title' => t('err.404_title')], 'checkout'); wl_stop(); }
        return $tp;
    }

    /** Test checkout: nothing real can happen here, so the buyer picks the outcome. */
    private function showTest(string $id): void
    {
        $tp = $this->loadTest($id);
        $merchant = User::find((int) $tp->user_id);
        View::render('checkout/test', ['title' => t('tp.title'), 'p' => $tp, 'merchant' => $merchant], 'checkout');
    }

    public function simulate(string $id): void
    {
        csrf_check();
        $tp = $this->loadTest($id);
        RateLimit::guard('simulate:' . $tp->id, 30, 300);
        $outcome = (string) ($_POST['outcome'] ?? '');
        $map = ['paid' => 'COMPLETED', 'expired' => 'EXPIRED', 'cancelled' => 'CANCELLED'];
        if (isset($map[$outcome]) && !in_array($tp->status, ['COMPLETED', 'EXPIRED', 'CANCELLED'], true)) {
            $tp = TestPayment::complete($tp, $map[$outcome])['payment'];
            $to = TestPayment::returnUrl($tp, $tp->status === 'COMPLETED' ? 'completed' : 'cancelled');
            if ($to !== '' && $tp->status !== 'EXPIRED') redirect($to);
        }
        redirect('/checkout/' . $tp->public_id);
    }

    public function pickCoin(string $id): void
    {
        $p = $this->load($id);
        RateLimit::guard('pick:' . $p->id, 20, 300);
        $r = Payment::prepareDeposit($p, (string) ($_POST['coin'] ?? ''), (string) ($_POST['network'] ?? ''));
        // Buyer-facing: a translated sentence, plus upstream's detail when it is actionable
        // (e.g. a per-coin minimum), which only upstream knows.
        if (!$r['ok']) $r['error'] = t('cx.deposit_error') . ((int) $r['code'] === 422 && $r['error'] !== '' ? ' (' . $r['error'] . ')' : '');
        if (wl_wants_json() || isset($_POST['ajax'])) {
            if (!$r['ok']) api_error($r['error'], (int) $r['code']);
            api_ok(['redirect' => url('/checkout/' . $p->public_id)]);
        }
        if (!$r['ok']) flash('danger', $r['error']);
        redirect('/checkout/' . $p->public_id);
    }

    public function status(string $id): void
    {
        $p = $this->load($id);
        $p = Payment::sync($p);
        api_ok(Payment::publicStatus($p));
    }

    public function recheck(string $id): void
    {
        $p = $this->load($id);
        RateLimit::guard('recheck-ip:' . client_ip(), 12, 300);
        if (!RateLimit::check('recheck:' . $p->id, 1, 120)) {
            api_ok(['status' => $p->status, 'settled' => $p->status === 'COMPLETED', 'cooldown' => 1, 'message' => t('cx.cooldown')]);
        }
        $r = Payment::recheck($p);
        $fresh = Payment::find((int) $p->id);
        api_ok($r + Payment::publicStatus($fresh));
    }

    public function cancel(string $id): void
    {
        $p = $this->load($id);
        // A buyer may only abandon an unpaid order; nothing moves. Re-read first — the stored
        // figures can be seconds behind a deposit that just arrived.
        RateLimit::guard('cancel-ip:' . client_ip(), 20, 300);   // each click re-reads upstream
        if (!in_array($p->status, Payment::FINAL, true)) $p = Payment::sync($p, true);
        if (!in_array($p->status, Payment::FINAL, true) && (float) $p->received_crypto <= 0) {
            Payment::cancel($p);
            $p = Payment::find((int) $p->id);
        }
        $to = Payment::returnUrl($p, 'cancelled');
        if ($to !== '') redirect($to);
        redirect('/checkout/' . $p->public_id);
    }
}
