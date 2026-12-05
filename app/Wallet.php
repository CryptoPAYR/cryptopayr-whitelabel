<?php
/**
 * Merchant USD wallet ledger. Every movement is an atomic conditional UPDATE
 * plus a ledger row — the balance is never read-then-written.
 *
 *   credit()   payment settled            balance += net
 *   reserve()  payout requested           balance -= amount, pending += amount (only if balance >= amount)
 *   settle()   payout confirmed on-chain  pending -= amount
 *   release()  payout rejected            pending -= amount, balance += amount
 *   adjust()   admin correction           balance += delta (may be negative, never below zero)
 */
declare(strict_types=1);

class Wallet
{
    public static function balance(int $userId): array
    {
        $r = Db::one('SELECT balance, pending, lifetime_credited FROM users WHERE id = :id', ['id' => $userId]);
        return [
            'available' => round((float) ($r->balance ?? 0), 2),
            'pending'   => round((float) ($r->pending ?? 0), 2),
            'lifetime'  => round((float) ($r->lifetime_credited ?? 0), 2),
        ];
    }

    private static function ledger(int $userId, string $type, string $refType, int $refId, float $amount, string $note = ''): void
    {
        $after = (float) Db::val('SELECT balance FROM users WHERE id = :id', ['id' => $userId]);
        Db::insert('ledger', [
            'user_id'       => $userId,
            'type'          => $type,
            'ref_type'      => $refType,
            'ref_id'        => $refId,
            'amount'        => number_format($amount, 2, '.', ''),
            'balance_after' => number_format($after, 2, '.', ''),
            'note'          => substr($note, 0, 255),
            'created_at'    => now(),
        ]);
    }

    public static function credit(int $userId, float $amount, string $refType, int $refId, string $note = ''): bool
    {
        $amount = round($amount, 2);
        if ($amount <= 0) return false;
        $n = Db::exec('UPDATE users SET balance = balance + :a, lifetime_credited = lifetime_credited + :b, updated_at = :t WHERE id = :id',
            ['a' => $amount, 'b' => $amount, 't' => now(), 'id' => $userId]);
        if ($n !== 1) return false;
        self::ledger($userId, 'credit', $refType, $refId, $amount, $note);
        return true;
    }

    /** Move funds from available to pending. Fails (false) when the balance can't cover it. */
    public static function reserve(int $userId, float $amount, string $refType, int $refId, string $note = ''): bool
    {
        $amount = round($amount, 2);
        if ($amount <= 0) return false;
        $n = Db::exec('UPDATE users SET balance = balance - :a, pending = pending + :b, updated_at = :t WHERE id = :id AND balance >= :c',
            ['a' => $amount, 'b' => $amount, 'c' => $amount, 't' => now(), 'id' => $userId]);
        if ($n !== 1) return false;
        self::ledger($userId, 'reserve', $refType, $refId, -$amount, $note);
        return true;
    }

    public static function settle(int $userId, float $amount, string $refType, int $refId, string $note = ''): void
    {
        $amount = round($amount, 2);
        Db::exec('UPDATE users SET pending = CASE WHEN pending >= :a THEN pending - :b ELSE 0 END, updated_at = :t WHERE id = :id',
            ['a' => $amount, 'b' => $amount, 't' => now(), 'id' => $userId]);
        self::ledger($userId, 'settle', $refType, $refId, 0.0, $note);
    }

    public static function release(int $userId, float $amount, string $refType, int $refId, string $note = ''): void
    {
        $amount = round($amount, 2);
        Db::exec('UPDATE users SET pending = CASE WHEN pending >= :a THEN pending - :b ELSE 0 END, balance = balance + :c, updated_at = :t WHERE id = :id',
            ['a' => $amount, 'b' => $amount, 'c' => $amount, 't' => now(), 'id' => $userId]);
        self::ledger($userId, 'release', $refType, $refId, $amount, $note);
    }

    /** Admin adjustment. A negative delta is refused when it would drive the balance below zero. */
    public static function adjust(int $userId, float $delta, string $note, int $adminId): bool
    {
        $delta = round($delta, 2);
        if ($delta == 0.0) return false;
        if ($delta > 0) {
            $n = Db::exec('UPDATE users SET balance = balance + :a, updated_at = :t WHERE id = :id', ['a' => $delta, 't' => now(), 'id' => $userId]);
        } else {
            $abs = abs($delta);
            $n = Db::exec('UPDATE users SET balance = balance - :a, updated_at = :t WHERE id = :id AND balance >= :b', ['a' => $abs, 'b' => $abs, 't' => now(), 'id' => $userId]);
        }
        if ($n !== 1) return false;
        self::ledger($userId, 'adjust', 'admin', $adminId, $delta, $note);
        return true;
    }

    public static function history(int $userId, int $limit = 50, int $offset = 0): array
    {
        return Db::all('SELECT * FROM ledger WHERE user_id = :u ORDER BY id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset, ['u' => $userId]);
    }

    /** Totals across every merchant — what the reseller owes its merchants. */
    public static function totals(): array
    {
        $r = Db::one("SELECT COALESCE(SUM(balance),0) AS b, COALESCE(SUM(pending),0) AS p, COALESCE(SUM(lifetime_credited),0) AS l FROM users WHERE role <> 'admin' OR balance > 0 OR pending > 0");
        return ['available' => (float) $r->b, 'pending' => (float) $r->p, 'lifetime' => (float) $r->l];
    }
}
