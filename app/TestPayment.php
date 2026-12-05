<?php
/**
 * Test mode. A merchant's wl_test_ key creates payments in `test_payments`,
 * a table nothing else reads: no upstream call, no balance, no stats, no
 * payout. The checkout for a test payment has buttons that simulate the
 * outcome, and every status change fires the same webhook a live payment
 * would — with "test": true, an X-Webhook-Test header, and signed with the
 * TEST key, so a live endpoint that verifies signatures can never accept it.
 */
declare(strict_types=1);

class TestPayment
{
    public const PREFIX   = 'tpay';
    public const STATUSES = ['PENDING', 'COMPLETED', 'EXPIRED', 'CANCELLED'];

    public static function isTestId(string $id): bool
    {
        return (bool) preg_match('/^tpay_[A-Za-z0-9]{20}$/', $id);
    }

    public static function find(int $id): ?object
    {
        return Db::one('SELECT * FROM test_payments WHERE id = :id', ['id' => $id]);
    }

    public static function findByPublicId(string $pid): ?object
    {
        if (!self::isTestId($pid)) return null;
        return Db::one('SELECT * FROM test_payments WHERE public_id = :p', ['p' => $pid]);
    }

    public static function listFor(int $userId, int $limit = 25, int $offset = 0, string $status = '', string $orderId = ''): array
    {
        $w = 'user_id = :u'; $p = ['u' => $userId];
        if ($status !== '') { $w .= ' AND status = :s'; $p['s'] = strtoupper($status); }
        if ($orderId !== '') { $w .= ' AND order_id = :o'; $p['o'] = $orderId; }
        return Db::all('SELECT * FROM test_payments WHERE ' . $w . ' ORDER BY id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset, $p);
    }

    public static function countFor(int $userId, string $status = '', string $orderId = ''): int
    {
        $w = 'user_id = :u'; $p = ['u' => $userId];
        if ($status !== '') { $w .= ' AND status = :s'; $p['s'] = strtoupper($status); }
        if ($orderId !== '') { $w .= ' AND order_id = :o'; $p['o'] = $orderId; }
        return (int) Db::val('SELECT COUNT(*) FROM test_payments WHERE ' . $w, $p);
    }

    /** Same validation as a live payment, so an integration that passes here passes live. */
    public static function create(object $merchant, array $in): array
    {
        $amount   = round((float) ($in['amount'] ?? 0), 2);
        $currency = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) ($in['currency'] ?? setting('default_currency', 'USD'))));
        if ($amount <= 0 || strlen($currency) !== 3) return ['ok' => false, 'error' => 'amount (> 0) and a 3-letter currency are required', 'code' => 422];
        foreach (['success_url', 'cancel_url', 'webhook_url'] as $k) {
            $v = trim((string) ($in[$k] ?? ''));
            if (strlen($v) > 500) return ['ok' => false, 'error' => $k . ' is too long (500 characters max)', 'code' => 422];
            if ($v !== '' && !safe_public_url($v)) return ['ok' => false, 'error' => $k . ' must be a public http(s) URL', 'code' => 422];
            $in[$k] = $v;
        }
        $email = trim((string) ($in['customer_email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'error' => 'customer_email is invalid', 'code' => 422];

        $id = Db::insert('test_payments', [
            'public_id'      => public_id(self::PREFIX),
            'user_id'        => (int) $merchant->id,
            'order_id'       => substr(trim((string) ($in['order_id'] ?? '')), 0, 120),
            'description'    => substr(trim((string) ($in['description'] ?? '')), 0, 255),
            'customer_email' => substr($email, 0, 190),
            'amount'         => number_format($amount, 2, '.', ''),
            'currency'       => $currency,
            'status'         => 'CREATED',
            'metadata'       => substr((string) ($in['metadata'] ?? ''), 0, 255),
            'success_url'    => $in['success_url'] ?: (string) $merchant->success_url,
            'cancel_url'     => $in['cancel_url'] ?: (string) $merchant->cancel_url,
            'webhook_url'    => $in['webhook_url'] ?: (string) $merchant->webhook_url,
            'created_at'     => now(),
        ]);
        return ['ok' => true, 'payment' => self::find($id)];
    }

    /** Drive a test payment to a status and fire its webhook. Any status, any number of times. */
    public static function complete(object $tp, string $status): array
    {
        $status = strtoupper($status);
        if (!in_array($status, self::STATUSES, true)) return ['ok' => false, 'error' => 'status must be one of ' . implode(', ', self::STATUSES), 'code' => 422];
        Db::update('test_payments', [
            'status'       => $status,
            'completed_at' => $status === 'COMPLETED' ? now() : null,
            'updated_at'   => now(),
        ], 'id = :id', ['id' => (int) $tp->id]);
        $tp = self::find((int) $tp->id);
        // Same events as live: there is no payment.pending webhook.
        if ($status !== 'PENDING') WebhookOut::queueTestPayment($tp, $status);
        return ['ok' => true, 'payment' => $tp];
    }

    public static function checkoutUrl(object $tp): string
    {
        return abs_url('/checkout/' . $tp->public_id);
    }

    public static function toApi(object $tp): array
    {
        // The merchant's real fee schedule, so a test "net" matches what live would credit.
        $m = $tp->status === 'COMPLETED' ? User::find((int) $tp->user_id) : null;
        $fee = $m ? round((float) $tp->amount * User::totalFeePercent($m) / 100 + User::totalFeeFixed($m), 2) : null;
        $out = [
            'id'             => $tp->public_id,
            'status'         => $tp->status,
            'amount'         => (float) $tp->amount,
            'currency'       => $tp->currency,
            'amount_usd'     => (float) $tp->amount,
            'order_id'       => $tp->order_id,
            'description'    => $tp->description,
            'customer_email' => $tp->customer_email,
            'metadata'       => $tp->metadata,
            'checkout_url'   => self::checkoutUrl($tp),
            'created_at'     => gmdate('c', strtotime($tp->created_at . ' UTC')),
            'expires_at'     => gmdate('c', strtotime($tp->created_at . ' UTC') + 3600),
            'completed_at'   => $tp->completed_at ? gmdate('c', strtotime($tp->completed_at . ' UTC')) : null,
            'test'           => true,
        ];
        if ($tp->status === 'COMPLETED') {
            $out['amount_paid'] = (float) $tp->amount;
            $out['underpaid']   = false;
        }
        if ($fee !== null) { $out['fee'] = $fee; $out['net'] = round((float) $tp->amount - $fee, 2); }
        return $out;
    }

    public static function returnUrl(object $tp, string $result): string
    {
        $base = $result === 'completed' ? $tp->success_url : $tp->cancel_url;
        if ($base === '') return '';
        return $base . (str_contains($base, '?') ? '&' : '?') . http_build_query(['payment_id' => $tp->public_id, 'order_id' => $tp->order_id, 'status' => $result, 'test' => 1]);
    }
}
