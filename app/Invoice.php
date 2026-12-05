<?php
/**
 * Invoices: line items, a per-merchant number (INV-0001…), a hosted invoice
 * page at /i/{token} and an email to the customer. Paying goes through an
 * ordinary Payment (source 'invoice', metadata = invoice public id) and the
 * normal checkout; the invoice only mirrors that payment's status. A checkout
 * window is an hour, so "Pay" mints a fresh payment whenever the last one
 * expired — the invoice itself never expires.
 */
declare(strict_types=1);

class Invoice
{
    /** `partial`: its payment completed short (accepted under the upstream underpayment tolerance). */
    public const STATUSES = ['draft', 'open', 'paid', 'partial', 'void'];

    /** Paid or part-paid: money arrived, so it can't be paid again or voided. */
    public static function settled(object $inv): bool
    {
        return in_array($inv->status, ['paid', 'partial'], true);
    }

    public static function find(int $id): ?object
    {
        return Db::one('SELECT * FROM invoices WHERE id = :id', ['id' => $id]);
    }

    public static function findOwned(int $userId, string $pid): ?object
    {
        return Db::one('SELECT * FROM invoices WHERE public_id = :p AND user_id = :u', ['p' => $pid, 'u' => $userId]);
    }

    public static function findByToken(string $token): ?object
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) return null;
        return Db::one('SELECT * FROM invoices WHERE token = :t', ['t' => $token]);
    }

    public static function items(int $invoiceId): array
    {
        return Db::all('SELECT * FROM invoice_items WHERE invoice_id = :i ORDER BY id', ['i' => $invoiceId]);
    }

    public static function listFor(int $userId, string $status = '', int $limit = 50, int $offset = 0): array
    {
        $w = 'user_id = :u'; $p = ['u' => $userId];
        if (in_array($status, self::STATUSES, true)) { $w .= ' AND status = :s'; $p['s'] = $status; }
        return Db::all('SELECT * FROM invoices WHERE ' . $w . ' ORDER BY id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset, $p);
    }

    public static function countFor(int $userId, string $status = ''): int
    {
        $w = 'user_id = :u'; $p = ['u' => $userId];
        if (in_array($status, self::STATUSES, true)) { $w .= ' AND status = :s'; $p['s'] = $status; }
        return (int) Db::val('SELECT COUNT(*) FROM invoices WHERE ' . $w, $p);
    }

    public static function url(object $inv): string
    {
        return abs_url('/i/' . $inv->token);
    }

    /**
     * Validate the portal form. Items come as parallel arrays item_desc[],
     * item_qty[], item_price[]. Returns [data, items, error].
     */
    public static function clean(array $in): array
    {
        $currency = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) ($in['currency'] ?? 'USD')));
        if (strlen($currency) !== 3) return [null, [], 'Pick a currency.'];
        $email = trim((string) ($in['customer_email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return [null, [], 'Customer email is invalid.'];
        $due = trim((string) ($in['due_date'] ?? ''));
        if ($due !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) return [null, [], 'Due date must be a date.'];
        $items = []; $total = 0.0;
        $desc = (array) ($in['item_desc'] ?? []); $qty = (array) ($in['item_qty'] ?? []); $price = (array) ($in['item_price'] ?? []);
        foreach ($desc as $i => $d) {
            $d = substr(trim((string) $d), 0, 255);
            $q = round(max(0, (float) str_replace(',', '.', (string) ($qty[$i] ?? 1))), 2);
            $pr = round(max(0, (float) str_replace(',', '.', (string) ($price[$i] ?? 0))), 2);
            if ($d === '' && $pr <= 0) continue;
            if ($d === '') return [null, [], 'Every line needs a description.'];
            $amt = round($q * $pr, 2);
            $items[] = ['description' => $d, 'quantity' => number_format($q, 2, '.', ''), 'unit_price' => number_format($pr, 2, '.', ''), 'amount' => number_format($amt, 2, '.', '')];
            $total += $amt;
        }
        if (!$items || $total <= 0) return [null, [], 'Add at least one line with a price.'];
        if (count($items) > 50) return [null, [], 'An invoice can have at most 50 lines.'];
        return [[
            'customer_name'  => substr(trim((string) ($in['customer_name'] ?? '')), 0, 120),
            'customer_email' => substr($email, 0, 190),
            'currency'       => $currency,
            'total'          => number_format($total, 2, '.', ''),
            'notes'          => substr(trim((string) ($in['notes'] ?? '')), 0, 2000),
            'due_date'       => $due !== '' ? $due : null,
        ], $items, null];
    }

    public static function create(object $merchant, array $data, array $items, ?int $subscriptionId = null): int
    {
        $n = 1 + (int) Db::val('SELECT COUNT(*) FROM invoices WHERE user_id = :u', ['u' => (int) $merchant->id]);
        Db::begin();
        try {
            $id = Db::insert('invoices', $data + [
                'public_id'       => public_id('inv'),
                'user_id'         => (int) $merchant->id,
                'number'          => 'INV-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT),
                'token'           => bin2hex(random_bytes(16)),
                'status'          => 'draft',
                'subscription_id' => $subscriptionId,
                'created_at'      => now(),
            ]);
            foreach ($items as $it) Db::insert('invoice_items', $it + ['invoice_id' => $id]);
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            throw $e;
        }
        return $id;
    }

    /** Replace the lines of a draft. */
    public static function updateDraft(object $inv, array $data, array $items): bool
    {
        if ($inv->status !== 'draft') return false;
        Db::begin();
        try {
            Db::update('invoices', $data + ['updated_at' => now()], 'id = :id', ['id' => (int) $inv->id]);
            Db::exec('DELETE FROM invoice_items WHERE invoice_id = :i', ['i' => (int) $inv->id]);
            foreach ($items as $it) Db::insert('invoice_items', $it + ['invoice_id' => (int) $inv->id]);
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            throw $e;
        }
        return true;
    }

    /**
     * Make sure the invoice has a payment that can still be paid, minting a
     * fresh one when there is none or the last one expired / was cancelled.
     */
    public static function payable(object $inv): array
    {
        if (self::settled($inv) || $inv->status === 'void') return ['ok' => false, 'error' => t('inv.not_payable')];
        $p = $inv->payment_id ? Payment::find((int) $inv->payment_id) : null;
        if ($p && $p->status === 'COMPLETED') { self::markPaid($inv, $p); return ['ok' => false, 'error' => t('inv.already_paid')]; }
        if ($p && !in_array($p->status, Payment::FINAL, true)) return ['ok' => true, 'payment' => $p];
        $m = User::find((int) $inv->user_id);
        if (!$m || $m->status !== 'active') return ['ok' => false, 'error' => t('inv.not_payable')];
        $r = Payment::create($m, [
            'amount'         => (float) $inv->total,
            'currency'       => $inv->currency,
            'description'    => 'Invoice ' . $inv->number,
            'customer_email' => $inv->customer_email,
            'order_id'       => $inv->number,
            'metadata'       => $inv->public_id,
        ], 'invoice');
        if (!$r['ok']) return ['ok' => false, 'error' => t('lk.error')];
        // Back to the invoice after paying. Our own URL, so it is set directly rather than
        // through the public-URL check merchant-supplied URLs go through.
        Db::update('payments', ['success_url' => self::url($inv)], 'id = :id', ['id' => (int) $r['payment']->id]);
        $r['payment'] = Payment::find((int) $r['payment']->id);
        Db::update('invoices', ['payment_id' => (int) $r['payment']->id, 'status' => $inv->status === 'draft' ? 'open' : $inv->status, 'updated_at' => now()], 'id = :id', ['id' => (int) $inv->id]);
        return $r;
    }

    /** Finalise and email the customer the hosted invoice page. */
    public static function send(object $inv, bool $email = true): array
    {
        if (self::settled($inv) || $inv->status === 'void') return ['ok' => false, 'error' => 'This invoice is ' . ($inv->status === 'partial' ? 'part-paid' : $inv->status) . '.'];
        Db::update('invoices', ['status' => 'open', 'sent_at' => now(), 'updated_at' => now()], 'id = :id', ['id' => (int) $inv->id]);
        $inv = self::find((int) $inv->id);
        if (!$email) return ['ok' => true, 'emailed' => false];
        if ($inv->customer_email === '') return ['ok' => true, 'emailed' => false];
        $m = User::find((int) $inv->user_id);
        $r = Mailer::invoice($inv, $m ? ($m->business_name ?: $m->name ?: setting('site_title')) : setting('site_title'));
        return ['ok' => true, 'emailed' => (bool) $r['ok'], 'error' => $r['error'] ?? ''];
    }

    /**
     * Void an unpaid invoice. Refused once money has started arriving: the payment would still
     * settle and credit the merchant while the customer's invoice page said "void".
     */
    public static function void(object $inv): bool
    {
        if (self::settled($inv)) return false;
        $p = $inv->payment_id ? Payment::find((int) $inv->payment_id) : null;
        if ($p && !in_array($p->status, Payment::FINAL, true)) {
            $p = Payment::sync($p, true);
            if ($p->status === 'COMPLETED') { self::markPaid($inv, $p); return false; }
            if ((float) $p->received_crypto > 0) return false;
            if (!in_array($p->status, Payment::FINAL, true) && !Payment::cancel($p)['ok']) return false;
        }
        Db::update('invoices', ['status' => 'void', 'updated_at' => now()], 'id = :id AND status IN (\'draft\',\'open\')', ['id' => (int) $inv->id]);
        return true;
    }

    /**
     * Mirror a completed payment onto its invoice (conditional, so it runs once).
     * A payment accepted short makes it `partial`, not `paid`: the merchant is
     * credited only what arrived, and the invoice says the same.
     */
    public static function markPaid(object $inv, object $p): void
    {
        $status = Payment::isUnderpaid($p) ? 'partial' : 'paid';
        Db::exec("UPDATE invoices SET status = :s, paid_at = :t, payment_id = :pid, updated_at = :t2 WHERE id = :id AND status IN ('draft','open')",
            ['s' => $status, 't' => $p->completed_at ?: now(), 't2' => now(), 'pid' => (int) $p->id, 'id' => (int) $inv->id]);
        if ($status === 'partial') {
            Log::info('INVOICE_PARTIAL', $inv->number . ': received ' . number_format(Payment::amountPaid($p), 2) . ' of ' . number_format((float) $inv->total, 2) . ' ' . $inv->currency, (int) $inv->user_id);
        }
    }

    /** What was paid towards this invoice, in its currency (0 before any payment completed). */
    public static function amountPaid(object $inv): float
    {
        if (!self::settled($inv) || !$inv->payment_id) return 0.0;
        $p = Payment::find((int) $inv->payment_id);
        return $p ? min((float) $inv->total, Payment::amountPaid($p)) : 0.0;
    }

    /** Called when any payment completes (Payment::settle) — never throws into the money path. */
    public static function onPaymentCompleted(object $p): void
    {
        try {
            if ($p->source !== 'invoice' || !str_starts_with((string) $p->metadata, 'inv_')) return;
            $inv = Db::one('SELECT * FROM invoices WHERE public_id = :p AND user_id = :u', ['p' => $p->metadata, 'u' => (int) $p->user_id]);
            if ($inv) self::markPaid($inv, $p);
        } catch (Throwable $e) {
            Log::error('INVOICE_SYNC', $e->getMessage(), (int) $p->user_id);
        }
    }

    /** Cron backstop: open invoices whose current payment completed. */
    public static function reconcile(int $max = 100): int
    {
        $n = 0;
        foreach (Db::all("SELECT i.* FROM invoices i JOIN payments p ON p.id = i.payment_id WHERE i.status = 'open' AND p.status = 'COMPLETED' LIMIT " . (int) $max) as $inv) {
            self::markPaid($inv, Payment::find((int) $inv->payment_id));
            $n++;
        }
        return $n;
    }

    public static function toApi(object $inv): array
    {
        $p = $inv->payment_id ? Payment::find((int) $inv->payment_id) : null;
        $sub = $inv->subscription_id ? Db::val('SELECT public_id FROM subscriptions WHERE id = :id', ['id' => (int) $inv->subscription_id]) : null;
        return [
            'id'             => $inv->public_id,
            'number'         => $inv->number,
            'status'         => $inv->status,
            'customer_name'  => $inv->customer_name,
            'customer_email' => $inv->customer_email,
            'currency'       => $inv->currency,
            'total'          => (float) $inv->total,
            'amount_paid'    => self::amountPaid($inv),
            'due_date'       => $inv->due_date ?: null,
            'notes'          => $inv->notes,
            'url'            => self::url($inv),
            'payment_id'     => $p ? $p->public_id : null,
            'subscription_id' => $sub ?: null,
            'items'          => array_map(fn($it) => [
                'description' => $it->description,
                'quantity'    => (float) $it->quantity,
                'unit_price'  => (float) $it->unit_price,
                'amount'      => (float) $it->amount,
            ], self::items((int) $inv->id)),
            'created_at'     => iso_time($inv->created_at),
            'sent_at'        => iso_time($inv->sent_at),
            'paid_at'        => iso_time($inv->paid_at),
        ];
    }
}
