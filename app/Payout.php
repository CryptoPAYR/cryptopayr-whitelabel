<?php
/**
 * Merchant payouts, dispatched through the ONE upstream account's withdrawal key.
 *
 *   request()  reserve the merchant's balance atomically → payout/create upstream
 *              → PROCESSING (or release the reserve when upstream refused outright)
 *   sync()     poll payout/lookup → COMPLETED (settle reserve) / REJECTED (release)
 *
 * The site's payout markup is kept back before the upstream call: the merchant
 * asks for $100, we send $100 − markup to CryptoPayr, which then deducts its
 * own fee + the network fee. The merchant only ever sees one combined fee line.
 */
declare(strict_types=1);

class Payout
{
    public static function find(int $id): ?object
    {
        return Db::one('SELECT * FROM payouts WHERE id = :id', ['id' => $id]);
    }

    public static function findByPublicId(string $pid): ?object
    {
        if (!preg_match('/^po_[A-Za-z0-9]{20}$/', $pid)) return null;
        return Db::one('SELECT * FROM payouts WHERE public_id = :p', ['p' => $pid]);
    }

    public static function listFor(int $userId, int $limit = 50, int $offset = 0): array
    {
        return Db::all('SELECT * FROM payouts WHERE user_id = :u ORDER BY id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset, ['u' => $userId]);
    }

    public static function countFor(int $userId): int
    {
        return (int) Db::val('SELECT COUNT(*) FROM payouts WHERE user_id = :u', ['u' => $userId]);
    }

    public static function listAll(string $status = '', int $limit = 50, int $offset = 0): array
    {
        $w = $status !== '' ? 'WHERE p.status = :s' : '';
        return Db::all('SELECT p.*, u.email AS merchant_email, u.business_name FROM payouts p JOIN users u ON u.id = p.user_id ' . $w . ' ORDER BY p.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset, $status !== '' ? ['s' => $status] : []);
    }

    public static function countAll(string $status = ''): int
    {
        return (int) Db::val('SELECT COUNT(*) FROM payouts p ' . ($status !== '' ? 'WHERE p.status = :s' : ''), $status !== '' ? ['s' => $status] : []);
    }

    /**
     * Coins a merchant can be paid out in. CryptoPayr flags every coin in its
     * catalogue with `payout` (can the account send it today?), so the list
     * follows upstream automatically — a coin that becomes sendable appears
     * here with no update. Only a catalogue without flags (an older API) falls
     * back to the one known gap: USDT on the converting account.
     */
    public static function coins(): array
    {
        $methods = CryptoPayr::methods();
        $flagged = $methods && array_key_exists('payout', $methods[0]);
        $out = [];
        foreach ($methods as $c) {
            $ok = $flagged ? !empty($c['payout']) : $c['ticker'] !== 'USDT';
            if ($ok) $out[] = $c;
        }
        return $out;
    }

    /** Pay-in coins that cannot be paid out right now (shown to merchants so nothing is a surprise). */
    public static function unavailableCoins(): array
    {
        $payable = array_column(self::coins(), 'ticker');
        return array_values(array_diff(array_column(CryptoPayr::methods(), 'ticker'), $payable));
    }

    public static function feePreview(object $u, float $amount, string $currency, string $network): array
    {
        $amount = round($amount, 2);
        $markup = round($amount * User::payoutFeePercent($u) / 100, 2);
        $send   = round($amount - $markup, 2);
        $est = CryptoPayr::payoutEstimate($send, $currency, $network);
        $upFee = $est['ok'] ? (float) ($est['data']['platform_fee'] ?? 0) : round($send * 0.02, 2);
        $netFee = $est['ok'] ? (float) ($est['data']['network_fee'] ?? 0) : 0.0;
        $receive = $est['ok'] ? (float) ($est['data']['receive_estimate'] ?? 0) : max(0, $send - $upFee - $netFee);
        return [
            'amount'           => $amount,
            'fee'              => round($markup + $upFee + $netFee, 2), // the ONE number the merchant sees
            'fee_platform'     => $markup,
            'fee_upstream'     => $upFee,
            'network_fee'      => $netFee,
            'amount_sent'      => $send,
            'receive_estimate' => round($receive, 2),
            'currency'         => strtoupper($currency),
            'network'          => strtoupper($network),
            'estimated'        => $est['ok'],
        ];
    }

    /**
     * Request + dispatch. Returns ['ok'=>true,'payout'=>row] or ['ok'=>false,'error','code'].
     */
    public static function request(object $u, float $amount, string $currency, string $network, string $address, string $source = 'portal', string $idemKey = ''): array
    {
        $amount   = round($amount, 2);
        $currency = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $currency));
        $network  = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $network));
        $address  = trim($address);
        $min = max(1.0, Settings::float('min_payout_usd'));

        if ($amount < $min) return ['ok' => false, 'error' => 'Minimum payout is $' . number_format($min, 2), 'code' => 422];
        if ($currency === '') return ['ok' => false, 'error' => 'currency is required', 'code' => 422];
        if ($network === '') {
            // Default to the coin's first payable network (as the API docs say).
            foreach (self::coins() as $c) if ($c['ticker'] === $currency && !empty($c['networks'])) { $network = strtoupper((string) $c['networks'][0]['network']); break; }
            if ($network === '') return ['ok' => false, 'error' => 'That coin is not available for payouts', 'code' => 422];
        }
        if ($address === '' || strlen($address) < 10 || strlen($address) > 190 || !preg_match('/^[A-Za-z0-9:_\-\.]+$/', $address)) return ['ok' => false, 'error' => 'Enter a valid wallet address', 'code' => 422];
        if (CryptoPayr::withdrawalKey() === '') return ['ok' => false, 'error' => 'Payouts are temporarily unavailable', 'code' => 503];

        // Validate the pair against the payable catalogue.
        $valid = false;
        foreach (self::coins() as $c) {
            if ($c['ticker'] !== $currency) continue;
            foreach ($c['networks'] as $n) if (strtoupper((string) $n['network']) === $network) $valid = true;
        }
        if (!$valid) return ['ok' => false, 'error' => 'That coin/network is not available for payouts', 'code' => 422];

        $preview = self::feePreview($u, $amount, $currency, $network);
        if ($preview['receive_estimate'] <= 0) return ['ok' => false, 'error' => 'Amount is too small to cover the network fee', 'code' => 422];

        $pid = public_id('po');
        $id = Db::insert('payouts', [
            'public_id'        => $pid,
            'user_id'          => (int) $u->id,
            'amount'           => number_format($amount, 2, '.', ''),
            'fee_platform'     => number_format($preview['fee_platform'], 2, '.', ''),
            'amount_sent'      => number_format($preview['amount_sent'], 2, '.', ''),
            'fee_upstream'     => number_format($preview['fee_upstream'], 2, '.', ''),
            'network_fee'      => number_format($preview['network_fee'], 2, '.', ''),
            'receive_estimate' => number_format($preview['receive_estimate'], 2, '.', ''),
            'currency'         => $currency,
            'network'          => $network,
            'address'          => $address,
            'status'           => 'PENDING',
            'source'           => $source,
            'ip'               => PHP_SAPI === 'cli' ? '' : client_ip(),
            'created_at'       => now(),
        ]);

        // Reserve BEFORE anything leaves: never negative, atomic.
        if (!Wallet::reserve((int) $u->id, $amount, 'payout', $id, 'Payout ' . $pid)) {
            Db::update('payouts', ['status' => 'REJECTED', 'note' => 'Insufficient balance', 'updated_at' => now()], 'id = :id', ['id' => $id]);
            return ['ok' => false, 'error' => 'Insufficient available balance', 'code' => 422];
        }

        // Upstream idempotency: tied to the merchant's own key when they sent one, so a retry
        // of the same request can never produce a second send even if it slips past us.
        $upKey = $idemKey !== '' ? 'wl-' . (int) $u->id . '-' . substr(hash('sha256', $idemKey), 0, 40) : 'wl-' . $pid;
        $r = CryptoPayr::payoutCreate($preview['amount_sent'], $currency, $network, $address, $upKey);
        if ($r['ok'] && !empty($r['data']['payout_id'])) {
            Db::update('payouts', [
                'status'           => 'PROCESSING',
                'upstream_poid'    => (string) $r['data']['payout_id'],
                'receive_estimate' => number_format((float) ($r['data']['receive_estimate'] ?? $preview['receive_estimate']), 2, '.', ''),
                'updated_at'       => now(),
            ], 'id = :id', ['id' => $id]);
            Log::info('PAYOUT_SENT', $pid . ' $' . number_format($amount, 2) . ' → ' . $currency . '/' . $network . ' upstream #' . $r['data']['payout_id'], (int) $u->id);
            $po = self::find($id);
            try { Mailer::payoutUpdate($u, $po); } catch (Throwable $e) {}
            return ['ok' => true, 'payout' => $po];
        }

        // Refused outright (a 4xx with a message) → nothing was sent; give the money back.
        // Ambiguous (timeout / 5xx / 502 "contact support") → keep the reserve; the cron / admin resolves it.
        $outright = !$r['ok'] && empty($r['transport']) && $r['http'] >= 400 && $r['http'] < 500 && $r['http'] !== 429;
        if ($outright) {
            Wallet::release((int) $u->id, $amount, 'payout', $id, 'Payout ' . $pid . ' refused');
            Db::update('payouts', ['status' => 'REJECTED', 'note' => substr($r['error'], 0, 500), 'updated_at' => now()], 'id = :id', ['id' => $id]);
            Log::warn('PAYOUT_REFUSED', $pid . ': ' . $r['error'], (int) $u->id);
            return ['ok' => false, 'error' => 'Payout refused: ' . $r['error'], 'code' => 422];
        }
        Db::update('payouts', ['status' => 'PROCESSING', 'note' => 'Awaiting confirmation: ' . substr($r['error'], 0, 400), 'updated_at' => now()], 'id = :id', ['id' => $id]);
        Log::error('PAYOUT_AMBIGUOUS', $pid . ' upstream answer unclear (' . $r['http'] . '): ' . $r['error'], (int) $u->id);
        return ['ok' => true, 'payout' => self::find($id), 'ambiguous' => true];
    }

    /** Poll upstream for a PROCESSING payout and settle/release accordingly. */
    public static function sync(object $po): object
    {
        if ($po->status !== 'PROCESSING') return $po;
        Db::update('payouts', ['last_checked_at' => now()], 'id = :id', ['id' => (int) $po->id]);

        if ($po->upstream_poid === '') {
            // Ambiguous dispatch with no id: after 24h with no upstream record we can't resolve it automatically.
            return $po;
        }
        $r = CryptoPayr::payoutLookup((string) $po->upstream_poid);
        if (!$r['ok']) return $po;
        $st = strtoupper((string) ($r['data']['status'] ?? ''));
        $upd = ['updated_at' => now()];
        if (!empty($r['data']['tx_hash'])) $upd['tx_hash'] = substr((string) $r['data']['tx_hash'], 0, 190);
        if (isset($r['data']['receive_estimate'])) $upd['receive_estimate'] = number_format((float) $r['data']['receive_estimate'], 2, '.', '');

        if ($st === 'COMPLETED') {
            $n = Db::exec("UPDATE payouts SET status = 'COMPLETED', updated_at = :t WHERE id = :id AND status = 'PROCESSING'", ['t' => now(), 'id' => (int) $po->id]);
            if ($n === 1) {
                Wallet::settle((int) $po->user_id, (float) $po->amount, 'payout', (int) $po->id, 'Payout ' . $po->public_id . ' completed');
                Log::info('PAYOUT_COMPLETED', $po->public_id, (int) $po->user_id);
                self::notify((int) $po->id, 'COMPLETED');
            }
        } elseif (in_array($st, ['REJECTED', 'FAILED', 'CANCELLED'], true)) {
            $n = Db::exec("UPDATE payouts SET status = 'REJECTED', note = :n, updated_at = :t WHERE id = :id AND status = 'PROCESSING'", ['n' => 'Processor reported ' . $st, 't' => now(), 'id' => (int) $po->id]);
            if ($n === 1) {
                Wallet::release((int) $po->user_id, (float) $po->amount, 'payout', (int) $po->id, 'Payout ' . $po->public_id . ' rejected');
                Log::warn('PAYOUT_REJECTED', $po->public_id . ' ' . $st, (int) $po->user_id);
                self::notify((int) $po->id, 'REJECTED');
            }
        }
        Db::update('payouts', $upd, 'id = :id', ['id' => (int) $po->id]);
        return self::find((int) $po->id);
    }

    private static function notify(int $id, string $status): void
    {
        $po = self::find($id);
        $u = $po ? User::find((int) $po->user_id) : null;
        if (!$po || !$u) return;
        WebhookOut::queuePayout($po, $status);
        try { Mailer::payoutUpdate($u, $po); } catch (Throwable $e) {}
    }

    /** Admin: force-resolve an ambiguous / stuck payout by hand. */
    public static function adminResolve(int $id, string $to, int $adminId, string $note = ''): bool
    {
        $po = self::find($id);
        if (!$po || $po->status !== 'PROCESSING') return false;
        if ($to === 'COMPLETED') {
            $n = Db::exec("UPDATE payouts SET status = 'COMPLETED', note = :n, updated_at = :t WHERE id = :id AND status = 'PROCESSING'", ['n' => substr('Marked completed by admin. ' . $note, 0, 500), 't' => now(), 'id' => $id]);
            if ($n === 1) { Wallet::settle((int) $po->user_id, (float) $po->amount, 'payout', $id, 'Payout ' . $po->public_id . ' completed (admin)'); self::notify($id, 'COMPLETED'); }
        } elseif ($to === 'REJECTED') {
            $n = Db::exec("UPDATE payouts SET status = 'REJECTED', note = :n, updated_at = :t WHERE id = :id AND status = 'PROCESSING'", ['n' => substr('Rejected by admin. ' . $note, 0, 500), 't' => now(), 'id' => $id]);
            if ($n === 1) { Wallet::release((int) $po->user_id, (float) $po->amount, 'payout', $id, 'Payout ' . $po->public_id . ' rejected (admin)'); self::notify($id, 'REJECTED'); }
        } else {
            return false;
        }
        Log::info('PAYOUT_ADMIN', $po->public_id . ' → ' . $to . ' by admin #' . $adminId, (int) $po->user_id);
        return $n === 1;
    }

    /**
     * A payout left PENDING for 10+ minutes was interrupted mid-dispatch (worker killed during
     * the upstream call). With a reserve on the ledger it may have been sent, so it becomes
     * PROCESSING for the admin to resolve; without one nothing moved and it is simply rejected.
     */
    public static function recoverInterrupted(): int
    {
        $n = 0;
        foreach (Db::all("SELECT * FROM payouts WHERE status = 'PENDING' AND created_at < :t ORDER BY id LIMIT 50", ['t' => gmdate('Y-m-d H:i:s', time() - 600)]) as $po) {
            $reserved = (int) Db::val("SELECT COUNT(*) FROM ledger WHERE ref_type = 'payout' AND ref_id = :id AND type = 'reserve'", ['id' => (int) $po->id]) > 0;
            $n += $reserved
                ? Db::exec("UPDATE payouts SET status = 'PROCESSING', note = 'Interrupted while sending — check with the processor, then resolve', updated_at = :t WHERE id = :id AND status = 'PENDING'", ['t' => now(), 'id' => (int) $po->id])
                : Db::exec("UPDATE payouts SET status = 'REJECTED', note = 'Interrupted before anything was sent', updated_at = :t WHERE id = :id AND status = 'PENDING'", ['t' => now(), 'id' => (int) $po->id]);
            if ($reserved) Log::error('PAYOUT_INTERRUPTED', $po->public_id . ' was left pending with the balance reserved — needs a manual check', (int) $po->user_id);
        }
        return $n;
    }

    public static function reconcileProcessing(int $max = 50): int
    {
        self::recoverInterrupted();
        // Payouts with an upstream id first: ambiguous ones (no id) can't be polled and must
        // never crowd out the ones that can.
        $rows = Db::all("SELECT * FROM payouts WHERE status = 'PROCESSING' ORDER BY CASE WHEN upstream_poid = '' THEN 1 ELSE 0 END, id ASC LIMIT " . (int) $max);
        $n = 0;
        foreach ($rows as $po) {
            $f = self::sync($po);
            if ($f->status !== $po->status) $n++;
        }
        return $n;
    }

    public static function toApi(object $po): array
    {
        return [
            'id'               => $po->public_id,
            'status'           => $po->status,
            'amount'           => (float) $po->amount,
            'fee'              => round((float) $po->fee_platform + (float) $po->fee_upstream + (float) $po->network_fee, 2),
            'receive_estimate' => (float) $po->receive_estimate,
            'currency'         => $po->currency,
            'network'          => $po->network,
            'address'          => $po->address,
            'tx_hash'          => $po->tx_hash !== '' ? $po->tx_hash : null,
            'note'             => $po->status === 'REJECTED' ? $po->note : null,
            'created_at'       => gmdate('c', strtotime($po->created_at . ' UTC')),
        ];
    }
}
