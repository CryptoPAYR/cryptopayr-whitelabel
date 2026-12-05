<?php
/**
 * Customer-facing hosted invoice: /i/{token}. Shows the lines and status,
 * prints cleanly to PDF, and "Pay" hands off to the normal checkout.
 */
declare(strict_types=1);

class InvoiceController
{
    private function load(string $token): object
    {
        $inv = feature('invoices') || feature('subscriptions') ? Invoice::findByToken($token) : null;
        if (!$inv || $inv->status === 'draft') { http_response_code(404); View::render('errors/404', ['title' => 'Not found'], 'checkout'); wl_stop(); }
        return $inv;
    }

    public function show(string $token): void
    {
        $inv = $this->load($token);
        if ($inv->status === 'open' && $inv->payment_id) {
            $p = Payment::find((int) $inv->payment_id);
            if ($p && !in_array($p->status, Payment::FINAL, true)) $p = Payment::sync($p);
            if ($p && $p->status === 'COMPLETED') { Invoice::markPaid($inv, $p); $inv = Invoice::find((int) $inv->id); }
        }
        View::render('public/invoice', [
            'title' => t('inv.invoice') . ' ' . $inv->number, 'inv' => $inv, 'items' => Invoice::items((int) $inv->id),
            'merchant' => User::find((int) $inv->user_id), 'error' => '',
        ], 'checkout');
    }

    public function pay(string $token): void
    {
        csrf_check();
        $inv = $this->load($token);
        RateLimit::guard('invpay-ip:' . client_ip(), 20, 600);
        $r = Invoice::payable($inv);
        if ($r['ok']) redirect('/checkout/' . $r['payment']->public_id);
        flash('warning', $r['error']);
        redirect('/i/' . $inv->token);
    }
}
