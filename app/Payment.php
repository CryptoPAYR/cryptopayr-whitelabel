<?php
/**
 * Payments: a local row per order, mirrored to ONE upstream CryptoPayr payment.
 *
 * Lifecycle: CREATED → PENDING (deposit address issued) → COMPLETED
 *            ↘ EXPIRED / CANCELLED
 *
 * Settlement is decided by the upstream status — a signed webhook, a lookup
 * from the buyer's polling, or the cron reconciler — and credited exactly once
 * (`credited` claimed with a conditional UPDATE before any balance moves).
 */
declare(strict_types=1);

class Payment
{
    public const FINAL = ['COMPLETED', 'EXPIRED', 'CANCELLED'];

    /** Whether the last sync() reached upstream (reconcileOpen only expires locally when it didn't). */
    public static bool $lastLookupOk = false;
    public const TTL   = 3600; // upstream invoice lifetime

    // ── Reads ────────────────────────────────────────────────────────────────

    public static function find(int $id): ?object
    {
        return Db::one('SELECT * FROM payments WHERE id = :id', ['id' => $id]);
    }

    public static function findByPublicId(string $pid): ?object
    {
        if (!preg_match('/^pay_[A-Za-z0-9]{20}$/', $pid)) return null;
        return Db::one('SELECT * FROM payments WHERE public_id = :p', ['p' => $pid]);
    }

    public static function findByUpstream(string $tid): ?object
    {
        return Db::one('SELECT * FROM payments WHERE upstream_tid = :t', ['t' => $tid]);
    }

    public static function listFor(int $userId, array $f = [], int $limit = 50, int $offset = 0): array
    {
        [$where, $p] = self::filters($f, $userId);
        return Db::all('SELECT * FROM payments WHERE ' . $where . ' ORDER BY id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset, $p);
    }

    public static function countFor(int $userId, array $f = []): int
    {
        [$where, $p] = self::filters($f, $userId);
        return (int) Db::val('SELECT COUNT(*) FROM payments WHERE ' . $where, $p);
    }

    public static function listAll(array $f = [], int $limit = 50, int $offset = 0): array
    {
        [$where, $p] = self::filters($f, 0);
        return Db::all('SELECT p.*, u.email AS merchant_email, u.business_name FROM payments p JOIN users u ON u.id = p.user_id WHERE ' . $where . ' ORDER BY p.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset, $p);
    }

    public static function countAll(array $f = []): int
    {
        [$where, $p] = self::filters($f, 0);
        return (int) Db::val('SELECT COUNT(*) FROM payments p WHERE ' . $where, $p);
    }

    private static function filters(array $f, int $userId): array
    {
        $w = []; $p = [];
        $pre = $userId ? '' : 'p.';
        if ($userId) { $w[] = 'user_id = :uid'; $p['uid'] = $userId; }
        if (!empty($f['status'])) { $w[] = $pre . 'status = :st'; $p['st'] = strtoupper((string) $f['status']); }
        if (!empty($f['q'])) {
            $w[] = '(' . $pre . 'public_id = :q1 OR ' . $pre . 'order_id LIKE :q2 OR ' . $pre . 'customer_email LIKE :q3 OR ' . $pre . 'upstream_tid = :q4)';
            $p['q1'] = $f['q']; $p['q2'] = '%' . $f['q'] . '%'; $p['q3'] = '%' . $f['q'] . '%'; $p['q4'] = $f['q'];
        }
        if (!empty($f['order_id'])) { $w[] = $pre . 'order_id = :oid'; $p['oid'] = (string) $f['order_id']; }
        if (!empty($f['merchant'])) { $w[] = $pre . 'user_id = :m'; $p['m'] = (int) $f['merchant']; }
        return [$w ? implode(' AND ', $w) : '1=1', $p];
    }

    // ── Create ───────────────────────────────────────────────────────────────

    /**
     * Create a local payment and its upstream twin.
     * Returns ['ok'=>true,'payment'=>row] or ['ok'=>false,'error'=>..,'code'=>..].
     */
    public static function create(object $merchant, array $in, string $source = 'api'): array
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
        if ($currency === 'USD' && ($err = self::limitError($amount))) return ['ok' => false, 'error' => $err, 'code' => 422];

        $pid = public_id('pay');
        $now = now();
        $id = Db::insert('payments', [
            'public_id'      => $pid,
            'user_id'        => (int) $merchant->id,
            'upstream_tid'   => '',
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
            'source'         => $source,
            'ip'             => PHP_SAPI === 'cli' ? '' : client_ip(),
            'expires_at'     => gmdate('Y-m-d H:i:s', time() + self::TTL),
            'created_at'     => $now,
        ]);

        // Upstream twin: metadata carries OUR id so the webhook can be matched even
        // if the tid mapping were ever lost; the webhook URL is always ours.
        $r = CryptoPayr::createPayment($amount, $currency, $pid, CryptoPayr::webhookUrl(), $pid);
        if (!$r['ok'] || empty($r['data']['tid'])) {
            Db::update('payments', ['status' => 'CANCELLED', 'updated_at' => now()], 'id = :id', ['id' => $id]);
            Log::error('UPSTREAM_CREATE', 'payment/create failed for ' . $pid . ': ' . $r['error'], (int) $merchant->id);
            return ['ok' => false, 'error' => 'Payment could not be created right now. Please try again.', 'code' => 502];
        }
        Db::update('payments', ['upstream_tid' => (string) $r['data']['tid'], 'updated_at' => now()], 'id = :id', ['id' => $id]);

        // USD valuation for fees + stats (upstream prices it; fetch once).
        $lk = CryptoPayr::lookup((string) $r['data']['tid']);
        if ($lk['ok']) {
            Db::update('payments', [
                'amount_usd' => number_format((float) ($lk['data']['amount_usd'] ?? ($currency === 'USD' ? $amount : 0)), 2, '.', ''),
                'expires_at' => !empty($lk['data']['expires_at']) ? gmdate('Y-m-d H:i:s', strtotime((string) $lk['data']['expires_at'])) : gmdate('Y-m-d H:i:s', time() + self::TTL),
            ], 'id = :id', ['id' => $id]);
        } elseif ($currency === 'USD') {
            Db::update('payments', ['amount_usd' => number_format($amount, 2, '.', '')], 'id = :id', ['id' => $id]);
        }
        // Other currencies: the site's limits are in USD, so they are checked on upstream's valuation.
        if ($currency !== 'USD' && $lk['ok'] && (float) ($lk['data']['amount_usd'] ?? 0) > 0 && ($err = self::limitError((float) $lk['data']['amount_usd']))) {
            CryptoPayr::cancel((string) $r['data']['tid']);
            Db::update('payments', ['status' => 'CANCELLED', 'updated_at' => now()], 'id = :id', ['id' => $id]);
            return ['ok' => false, 'error' => $err . ' (' . number_format($amount, 2) . ' ' . $currency . ' ≈ $' . number_format((float) $lk['data']['amount_usd'], 2) . ')', 'code' => 422];
        }

        Log::info('PAYMENT_CREATED', $pid . ' ' . number_format($amount, 2) . ' ' . $currency . ' via ' . $source, (int) $merchant->id);
        return ['ok' => true, 'payment' => self::find($id)];
    }

    /** The site's payment limits (Admin → Settings), in USD. Null when the amount is fine. */
    public static function limitError(float $usd): ?string
    {
        $min = Settings::float('min_payment_usd'); $max = Settings::float('max_payment_usd');
        if ($usd < $min) return 'Minimum amount is $' . number_format($min, 2);
        if ($max > 0 && $usd > $max) return 'Maximum amount is $' . number_format($max, 2);
        return null;
    }

    public static function checkoutUrl(object $p): string
    {
        return abs_url('/checkout/' . $p->public_id);
    }

    // ── Checkout ─────────────────────────────────────────────────────────────

    /** Mint (or re-display) the deposit address for a coin. */
    public static function prepareDeposit(object $p, string $coin, string $network = ''): array
    {
        if (in_array($p->status, self::FINAL, true)) return ['ok' => false, 'error' => 'This payment is ' . strtolower($p->status), 'code' => 409];
        $coin = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $coin));
        $network = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $network));
        if ($coin === '') return ['ok' => false, 'error' => 'Pick a coin', 'code' => 422];

        $r = CryptoPayr::address((string) $p->upstream_tid, $coin, $network);
        if (!$r['ok']) {
            // An upstream 409 means the payment has already finished — sync and report.
            if ($r['http'] === 409) self::sync($p, true);
            return ['ok' => false, 'error' => $r['error'] ?: 'Could not prepare the deposit', 'code' => $r['http'] ?: 502];
        }
        $d = $r['data'];
        Db::update('payments', [
            'status'        => 'PENDING',
            'coin'          => (string) ($d['coin'] ?? $coin),
            'network'       => (string) ($d['network'] ?? $network),
            'address'       => (string) ($d['address'] ?? ''),
            'crypto_amount' => number_format((float) ($d['amount'] ?? 0), 8, '.', ''),
            'qr_string'     => substr((string) ($d['qr'] ?? ''), 0, 255),
            'expires_at'    => !empty($d['expires_at']) ? gmdate('Y-m-d H:i:s', strtotime((string) $d['expires_at'])) : $p->expires_at,
            'updated_at'    => now(),
        ], 'id = :id AND status IN (\'CREATED\',\'PENDING\')', ['id' => (int) $p->id]);
        return ['ok' => true, 'data' => $d, 'payment' => self::find((int) $p->id)];
    }

    /**
     * Pull the upstream status and apply it locally. Throttled to one upstream
     * call per 5 seconds per payment unless $force.
     */
    public static function sync(object $p, bool $force = false): object
    {
        self::$lastLookupOk = false;
        if ($p->status === 'COMPLETED' || (int) $p->credited === 1 || $p->upstream_tid === '') return $p;
        // An expired / cancelled payment that was shown a deposit address is still polled:
        // upstream settles a deposit that confirms after the window, and its webhook is sent once.
        $late = in_array($p->status, self::FINAL, true);
        if ($late && $p->coin === '') return $p;
        if (!$force && $p->last_checked_at && (time() - strtotime($p->last_checked_at . ' UTC')) < ($late ? 60 : 5)) return $p;
        Db::update('payments', ['last_checked_at' => now()], 'id = :id', ['id' => (int) $p->id]);

        $r = CryptoPayr::lookup((string) $p->upstream_tid);
        if (!$r['ok']) return $p;
        self::$lastLookupOk = true;
        $d = $r['data'];
        $status = strtoupper((string) ($d['status'] ?? ''));

        $upd = ['updated_at' => now()];
        if (isset($d['received'])) $upd['received_crypto'] = number_format((float) $d['received'], 8, '.', '');
        if (isset($d['crypto_amount']) && (float) $d['crypto_amount'] > 0) $upd['crypto_amount'] = number_format((float) $d['crypto_amount'], 8, '.', '');
        if (!empty($d['coin']) && $p->coin === '') $upd['coin'] = strtoupper((string) $d['coin']);
        if (isset($d['amount_usd']) && (float) $d['amount_usd'] > 0) $upd['amount_usd'] = number_format((float) $d['amount_usd'], 2, '.', '');
        Db::update('payments', $upd, 'id = :id', ['id' => (int) $p->id]);

        if ($status === 'COMPLETED') {
            self::settle((int) $p->id, (float) ($d['amount_usd'] ?? $p->amount_usd), 'lookup');
        } elseif (in_array($status, ['EXPIRED', 'CANCELLED'], true)) {
            self::finish((int) $p->id, $status);
        } elseif ($status === 'PENDING' && $p->status === 'CREATED') {
            Db::update('payments', ['status' => 'PENDING'], 'id = :id AND status = \'CREATED\'', ['id' => (int) $p->id]);
        }
        return self::find((int) $p->id);
    }

    /** Ask upstream to re-scan the chain for this deposit (buyer's "check now" button). */
    public static function recheck(object $p): array
    {
        if (in_array($p->status, self::FINAL, true)) return ['status' => $p->status, 'settled' => $p->status === 'COMPLETED', 'message' => ''];
        $r = CryptoPayr::recheck((string) $p->upstream_tid);
        $fresh = self::sync($p, true);
        return [
            'status'  => $fresh->status,
            'settled' => $fresh->status === 'COMPLETED',
            'message' => (string) ($r['data']['message'] ?? ($r['ok'] ? '' : $r['error'])),
            'partial' => (int) ($r['data']['partial'] ?? 0),
        ];
    }

    // ── What actually arrived ────────────────────────────────────────────────

    /**
     * The share of the order that arrived (0..1): received / expected crypto,
     * capped at 1. 1 when there is no crypto context. The same ratio settle()
     * credits the merchant with, so every figure agrees.
     */
    public static function paidShare(object $p): float
    {
        $expected = (float) ($p->crypto_amount ?? 0); $received = (float) ($p->received_crypto ?? 0);
        if ($expected <= 0 || $received <= 0) return 1.0;
        return min(1.0, $received / $expected);
    }

    /** What the buyer paid, in the order currency. */
    public static function amountPaid(object $p): float
    {
        return round((float) $p->amount * self::paidShare($p), 2);
    }

    /** Completed short, under the upstream underpayment tolerance. */
    public static function isUnderpaid(object $p): bool
    {
        return ($p->status ?? '') === 'COMPLETED' && self::paidShare($p) < 0.9999;
    }

    // ── Settlement ───────────────────────────────────────────────────────────

    /**
     * Mark COMPLETED and credit the merchant exactly once.
     * The `credited` flag is claimed conditionally first, so a webhook racing
     * a lookup can never credit twice.
     */
    public static function settle(int $id, float $amountUsd, string $via): bool
    {
        $claimed = Db::exec("UPDATE payments SET credited = 1, status = 'COMPLETED', completed_at = :t, updated_at = :t2 WHERE id = :id AND credited = 0",
            ['t' => now(), 't2' => now(), 'id' => $id]);
        if ($claimed !== 1) return false;

        $p = self::find($id);
        $m = User::find((int) $p->user_id);
        $usd = $amountUsd > 0 ? round($amountUsd, 2) : (float) $p->amount_usd;
        if ($usd <= 0 && $p->currency === 'USD') $usd = (float) $p->amount;
        // An underpayment upstream accepted (within its tolerance) is credited to us only for
        // the share that arrived, so the merchant is credited the same share — never the shortfall.
        // Overpayments stay at the order value, exactly as upstream credits them.
        $expected = (float) $p->crypto_amount; $received = (float) $p->received_crypto;
        if ($expected > 0 && $received > 0 && $received < $expected) $usd = round($usd * $received / $expected, 2);

        // Fees: what CryptoPayr keeps (cached schedule) + what this site keeps.
        $feeUp  = round($usd * Settings::float('upstream_fee_percent') / 100 + Settings::float('upstream_fixed_fee'), 2);
        $feePl  = $m ? round($usd * User::feePercent($m) / 100 + User::feeFixed($m), 2) : 0.0;
        $net    = max(0.0, round($usd - $feeUp - $feePl, 2));

        Db::update('payments', [
            'amount_usd'   => number_format($usd, 2, '.', ''),
            'fee_upstream' => number_format($feeUp, 2, '.', ''),
            'fee_platform' => number_format($feePl, 2, '.', ''),
            'net_amount'   => number_format($net, 2, '.', ''),
        ], 'id = :id', ['id' => $id]);

        if ($m && $net > 0) {
            Wallet::credit((int) $m->id, $net, 'payment', $id, 'Payment ' . $p->public_id . ($p->order_id !== '' ? ' / ' . $p->order_id : ''));
        }
        Log::info('PAYMENT_COMPLETED', $p->public_id . ' $' . number_format($usd, 2) . ' net $' . number_format($net, 2) . ' via ' . $via, (int) $p->user_id);

        $p = self::find($id);
        WebhookOut::queuePayment($p, 'COMPLETED');
        Invoice::onPaymentCompleted($p);
        try { if ($m) Mailer::paymentReceived($m, $p); } catch (Throwable $e) {}
        return true;
    }

    public static function finish(int $id, string $status): void
    {
        $n = Db::exec("UPDATE payments SET status = :s, updated_at = :t WHERE id = :id AND status IN ('CREATED','PENDING')", ['s' => $status, 't' => now(), 'id' => $id]);
        if ($n === 1) {
            $p = self::find($id);
            WebhookOut::queuePayment($p, $status);
        }
    }

    /**
     * Cancel only once upstream agrees. If it refuses (a deposit already arrived) or can't be
     * reached, the payment is re-read instead of being marked cancelled locally — marking it
     * cancelled here while upstream settles it would leave the merchant uncredited.
     */
    public static function cancel(object $p): array
    {
        if ($p->status === 'COMPLETED') return ['ok' => false, 'error' => 'A completed payment cannot be cancelled', 'code' => 409];
        if (in_array($p->status, self::FINAL, true)) return ['ok' => true, 'status' => $p->status];
        if ($p->upstream_tid !== '') {
            $r = CryptoPayr::cancel((string) $p->upstream_tid);
            if (!$r['ok'] && (int) ($r['http'] ?? 0) !== 404) {
                $fresh = self::sync($p, true);
                if ($fresh->status === 'COMPLETED') return ['ok' => false, 'error' => 'This payment has already been paid', 'code' => 409];
                if (in_array($fresh->status, self::FINAL, true)) return ['ok' => true, 'status' => $fresh->status];
                $http = (int) ($r['http'] ?? 0);
                return ['ok' => false, 'error' => $http >= 400 && $http < 500 && $r['error'] !== '' ? $r['error'] : 'Could not cancel right now — try again in a minute', 'code' => $http >= 400 && $http < 500 ? 409 : 502];
            }
        }
        self::finish((int) $p->id, 'CANCELLED');
        return ['ok' => true, 'status' => 'CANCELLED'];
    }

    // ── Views ────────────────────────────────────────────────────────────────

    public static function toApi(object $p): array
    {
        $out = [
            'id'             => $p->public_id,
            'status'         => $p->status,
            'amount'         => (float) $p->amount,
            'currency'       => $p->currency,
            'amount_usd'     => (float) $p->amount_usd,
            'order_id'       => $p->order_id,
            'description'    => $p->description,
            'customer_email' => $p->customer_email,
            'metadata'       => $p->metadata,
            'checkout_url'   => self::checkoutUrl($p),
            'created_at'     => gmdate('c', strtotime($p->created_at . ' UTC')),
            'expires_at'     => $p->expires_at ? gmdate('c', strtotime($p->expires_at . ' UTC')) : null,
            'completed_at'   => $p->completed_at ? gmdate('c', strtotime($p->completed_at . ' UTC')) : null,
        ];
        if ($p->coin !== '') {
            $out['coin']            = $p->coin;
            $out['network']         = $p->network;
            $out['crypto_amount']   = (float) $p->crypto_amount;
            $out['received_crypto'] = (float) $p->received_crypto;
        }
        if ($p->status === 'COMPLETED') {
            $out['fee'] = round((float) $p->fee_upstream + (float) $p->fee_platform, 2);
            $out['net'] = (float) $p->net_amount;
            // Below `amount` only on a payment accepted short: deliver against this.
            $out['amount_paid'] = self::amountPaid($p);
            $out['underpaid']   = self::isUnderpaid($p);
        }
        return $out;
    }

    /** Buyer-facing status (polled by the checkout page). */
    public static function publicStatus(object $p): array
    {
        $exp = $p->expires_at ? strtotime($p->expires_at . ' UTC') : 0;
        $out = [
            'id'         => $p->public_id,
            'status'     => $p->status,
            'expires_in' => $exp ? max(0, $exp - time()) : 0,
        ];
        if ($p->coin !== '') {
            $expected = (float) $p->crypto_amount; $received = (float) $p->received_crypto;
            $out['coin']      = $p->coin;
            $out['expected']  = crypto_fmt($expected);
            $out['received']  = crypto_fmt($received);
            $out['remaining'] = crypto_fmt(max(0, $expected - $received));
            $out['partial']   = ($received > 0 && $received < $expected) ? 1 : 0;
        }
        if ($p->status === 'COMPLETED' && $p->success_url !== '') $out['redirect'] = self::returnUrl($p, 'completed');
        return $out;
    }

    public static function returnUrl(object $p, string $result): string
    {
        $base = $result === 'completed' ? $p->success_url : $p->cancel_url;
        if ($base === '') return '';
        $sep = str_contains($base, '?') ? '&' : '?';
        return $base . $sep . http_build_query(['payment_id' => $p->public_id, 'order_id' => $p->order_id, 'status' => $result]);
    }

    /** Expire locally whatever upstream has already expired (cron). */
    public static function reconcileOpen(int $max = 50): int
    {
        $rows = Db::all("SELECT * FROM payments WHERE status IN ('CREATED','PENDING') AND upstream_tid <> '' AND created_at > :old ORDER BY id ASC LIMIT " . (int) $max,
            ['old' => gmdate('Y-m-d H:i:s', time() - 86400 * 3)]);
        $n = 0;
        foreach ($rows as $p) {
            $fresh = self::sync($p, true);
            if ($fresh->status !== $p->status) $n++;
            // Locally stale (past TTL + grace) and upstream unreachable: expire ourselves.
            // When upstream answered, its status stands (a part-paid order can stay PENDING).
            if (!self::$lastLookupOk && !in_array($fresh->status, self::FINAL, true) && $fresh->expires_at && strtotime($fresh->expires_at . ' UTC') < time() - 900) {
                self::finish((int) $fresh->id, 'EXPIRED'); $n++;
            }
        }
        // Late deposits: expired / cancelled payments that were shown an address, re-read every
        // 10 minutes for a week. Upstream still completes them, and its webhook is sent only once.
        $late = Db::all("SELECT * FROM payments WHERE status IN ('EXPIRED','CANCELLED') AND credited = 0 AND coin <> '' AND upstream_tid <> ''
            AND created_at > :old AND (last_checked_at IS NULL OR last_checked_at < :recent) ORDER BY last_checked_at ASC, id ASC LIMIT " . (int) $max,
            ['old' => gmdate('Y-m-d H:i:s', time() - 86400 * 7), 'recent' => gmdate('Y-m-d H:i:s', time() - 600)]);
        foreach ($late as $p) {
            if (self::sync($p, true)->status === 'COMPLETED') $n++;
        }
        // Anything older than 3 days still open is dead (webhook sent like any expiry).
        foreach (Db::all("SELECT id FROM payments WHERE status IN ('CREATED','PENDING') AND created_at <= :old ORDER BY id LIMIT 200",
            ['old' => gmdate('Y-m-d H:i:s', time() - 86400 * 3)]) as $r) {
            self::finish((int) $r->id, 'EXPIRED'); $n++;
        }
        return $n;
    }

    public static function volumeStats(?int $userId = null): array
    {
        $w = $userId ? 'AND user_id = :u' : '';
        $p = $userId ? ['u' => $userId] : [];
        $q = fn(string $since) => (float) Db::val("SELECT COALESCE(SUM(amount_usd),0) FROM payments WHERE status = 'COMPLETED' AND completed_at >= :s " . $w, $p + ['s' => $since]);
        return [
            'today' => $q(gmdate('Y-m-d 00:00:00')),
            'week'  => $q(gmdate('Y-m-d H:i:s', time() - 7 * 86400)),
            'month' => $q(gmdate('Y-m-d H:i:s', time() - 30 * 86400)),
            'all'   => $q('1970-01-01 00:00:00'),
        ];
    }

    /** Daily completed volume for the last N days (dashboard chart). */
    public static function dailySeries(int $days = 30, ?int $userId = null): array
    {
        $w = $userId ? 'AND user_id = :u' : '';
        $p = $userId ? ['u' => $userId] : [];
        $rows = Db::all("SELECT SUBSTR(completed_at,1,10) AS d, SUM(amount_usd) AS v, COUNT(*) AS n FROM payments WHERE status='COMPLETED' AND completed_at >= :s $w GROUP BY SUBSTR(completed_at,1,10) ORDER BY d",
            $p + ['s' => gmdate('Y-m-d 00:00:00', time() - ($days - 1) * 86400)]);
        $map = [];
        foreach ($rows as $r) $map[$r->d] = ['v' => (float) $r->v, 'n' => (int) $r->n];
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = gmdate('Y-m-d', time() - $i * 86400);
            $out[] = ['date' => $d, 'volume' => $map[$d]['v'] ?? 0.0, 'count' => $map[$d]['n'] ?? 0];
        }
        return $out;
    }
}
