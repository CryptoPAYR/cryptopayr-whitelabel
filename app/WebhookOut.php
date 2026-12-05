<?php
/**
 * Outgoing webhooks to merchants' own systems. Queued in `webhook_out`, signed
 * with the merchant's API key (HMAC-SHA256 of the raw body, header
 * X-Webhook-Signature), delivered immediately and retried by the cron with
 * backoff (1m, 5m, 30m, 2h, 12h, 10h — about 24 hours in all). Each attempt claims
 * the row first, so the inline send and a cron run can't deliver it twice.
 * Delivery never blocks a money flow.
 */
declare(strict_types=1);

class WebhookOut
{
    public const MAX_ATTEMPTS = 7;
    private const BACKOFF = [60, 300, 1800, 7200, 43200, 36000];

    public static function queuePayment(object $p, string $event): void
    {
        if (($p->webhook_url ?? '') === '') return;
        $payload = [
            'event'      => 'payment.' . strtolower($event),
            'id'         => $p->public_id,
            'status'     => strtoupper($event),
            'order_id'   => $p->order_id,
            'amount'     => (float) $p->amount,
            'currency'   => $p->currency,
            'amount_usd' => (float) $p->amount_usd,
            'net'        => (float) $p->net_amount,
            'coin'       => $p->coin,
            'network'    => $p->network,
            'customer_email' => $p->customer_email,
            'metadata'   => $p->metadata,
            'timestamp'  => time(),
        ];
        // What the buyer actually paid. Below `amount` only when the payment was
        // accepted short; integrations should deliver against `amount_paid`.
        if (strtoupper($event) === 'COMPLETED') {
            $payload['amount_paid'] = Payment::amountPaid($p);
            $payload['underpaid']   = Payment::isUnderpaid($p);
        }
        self::queue((int) $p->user_id, (int) $p->id, null, $payload['event'], (string) $p->webhook_url, $payload);
    }

    /** Test-mode twin of queuePayment: same payload plus "test": true, signed with the test key. */
    public static function queueTestPayment(object $tp, string $event): void
    {
        if (($tp->webhook_url ?? '') === '') return;
        $m = User::find((int) $tp->user_id);
        $api = TestPayment::toApi($tp);
        $payload = [
            'event'      => 'payment.' . strtolower($event),
            'id'         => $tp->public_id,
            'status'     => strtoupper($event),
            'order_id'   => $tp->order_id,
            'amount'     => (float) $tp->amount,
            'currency'   => $tp->currency,
            'amount_usd' => (float) $tp->amount,
            'net'        => (float) ($api['net'] ?? 0),
            'coin'       => strtoupper($event) === 'COMPLETED' ? 'USDT' : '',
            'network'    => strtoupper($event) === 'COMPLETED' ? 'TRON' : '',
            'customer_email' => $tp->customer_email,
            'metadata'   => $tp->metadata,
            'test'       => true,
            'timestamp'  => time(),
        ];
        // Same shape as live. A test payment is always paid in full.
        if (strtoupper($event) === 'COMPLETED') {
            $payload['amount_paid'] = (float) $tp->amount;
            $payload['underpaid']   = false;
        }
        if ($m) self::queue((int) $m->id, null, null, $payload['event'], (string) $tp->webhook_url, $payload, true);
    }

    public static function queuePayout(object $po, string $event): void
    {
        $u = User::find((int) $po->user_id);
        if (!$u || $u->webhook_url === '') return;
        $payload = [
            'event'     => 'payout.' . strtolower($event),
            'id'        => $po->public_id,
            'status'    => strtoupper($event),
            'amount'    => (float) $po->amount,
            'currency'  => $po->currency,
            'network'   => $po->network,
            'address'   => $po->address,
            'tx_hash'   => $po->tx_hash !== '' ? $po->tx_hash : null,
            'timestamp' => time(),
        ];
        self::queue((int) $u->id, null, (int) $po->id, $payload['event'], (string) $u->webhook_url, $payload);
    }

    private static function queue(int $userId, ?int $paymentId, ?int $payoutId, string $event, string $url, array $payload, bool $test = false): void
    {
        try {
            $id = Db::insert('webhook_out', [
                'user_id'         => $userId,
                'payment_id'      => $paymentId,
                'payout_id'       => $payoutId,
                'event'           => $event,
                'url'             => $url,
                'payload'         => json_encode($payload, JSON_UNESCAPED_SLASHES),
                'attempts'        => 0,
                'next_attempt_at' => now(),
                'is_test'         => $test ? 1 : 0,
                'created_at'      => now(),
            ]);
            self::deliver($id);
        } catch (Throwable $e) {
            Log::error('WEBHOOK_QUEUE', $e->getMessage(), $userId);
        }
    }

    /** One delivery attempt. */
    public static function deliver(int $id): bool
    {
        // Claim: push next_attempt_at out while this attempt runs. Only one caller wins.
        $claimed = Db::exec('UPDATE webhook_out SET next_attempt_at = :lease WHERE id = :id AND delivered_at IS NULL AND next_attempt_at IS NOT NULL AND next_attempt_at <= :now',
            ['lease' => gmdate('Y-m-d H:i:s', time() + 120), 'id' => $id, 'now' => now()]);
        $w = Db::one('SELECT * FROM webhook_out WHERE id = :id', ['id' => $id]);
        if (!$w || $w->delivered_at) return true;
        if ($claimed !== 1) return false;
        $u = User::find((int) $w->user_id);
        $test = (int) ($w->is_test ?? 0) === 1;
        $secret = (string) ($test ? ($u->test_api_key ?? '') : ($u->api_key ?? ''));
        $attempt = (int) $w->attempts + 1;

        $code = 0; $err = ''; $resp = '';
        $target = pinned_target((string) $w->url);
        if (!$target) {
            $err = 'URL rejected (not a public http(s) endpoint)';
        } else {
            $ch = curl_init((string) $w->url);
            curl_setopt_array($ch, [
                CURLOPT_RESOLVE        => [$target['resolve']],   // connect to the address we checked, nothing else
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $w->payload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS=> CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'User-Agent: ' . setting('site_title', 'Webhook') . '/' . WL_VERSION,
                    'X-Webhook-Signature: ' . hash_hmac('sha256', (string) $w->payload, $secret),
                    'X-Webhook-Event: ' . $w->event,
                    'X-Webhook-Attempt: ' . $attempt,
                    'X-Webhook-Test: ' . ($test ? '1' : '0'),
                ],
            ]);
            $out = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = (string) curl_error($ch);
            curl_close($ch);
            $resp = is_string($out) ? substr($out, 0, 2000) : '';
        }
        $ok = $code >= 200 && $code < 300;
        $upd = [
            'attempts'      => $attempt,
            'last_status'   => $code,
            'last_error'    => substr($err, 0, 500),
            'last_response' => $resp,
        ];
        if ($ok) {
            $upd['delivered_at'] = now();
            $upd['next_attempt_at'] = null;
        } else {
            $upd['next_attempt_at'] = $attempt >= self::MAX_ATTEMPTS ? null : gmdate('Y-m-d H:i:s', time() + (self::BACKOFF[$attempt - 1] ?? 86400));
        }
        Db::update('webhook_out', $upd, 'id = :id', ['id' => $id]);
        return $ok;
    }

    /** Cron: retry everything due. */
    public static function drain(int $max = 50): int
    {
        $rows = Db::all('SELECT id FROM webhook_out WHERE delivered_at IS NULL AND next_attempt_at IS NOT NULL AND next_attempt_at <= :t ORDER BY id ASC LIMIT ' . (int) $max, ['t' => now()]);
        $n = 0;
        foreach ($rows as $r) if (self::deliver((int) $r->id)) $n++;
        return $n;
    }

    public static function resend(int $id): bool
    {
        Db::update('webhook_out', ['delivered_at' => null, 'next_attempt_at' => now()], 'id = :id', ['id' => $id]);
        return self::deliver($id);
    }

    public static function forPayment(int $paymentId): array
    {
        return Db::all('SELECT * FROM webhook_out WHERE payment_id = :p ORDER BY id DESC', ['p' => $paymentId]);
    }

    public static function recent(int $userId, int $limit = 30): array
    {
        return Db::all('SELECT * FROM webhook_out WHERE user_id = :u ORDER BY id DESC LIMIT ' . (int) $limit, ['u' => $userId]);
    }
}
