<?php
/**
 * Merchant / admin accounts (`users` table).
 */
declare(strict_types=1);

class User
{
    public static function find(int $id): ?object
    {
        return Db::one('SELECT * FROM users WHERE id = :id', ['id' => $id]);
    }

    public static function findByEmail(string $email): ?object
    {
        return Db::one('SELECT * FROM users WHERE email = :e', ['e' => strtolower(trim($email))]);
    }

    public static function findByPublicId(string $pid): ?object
    {
        return Db::one('SELECT * FROM users WHERE public_id = :p', ['p' => $pid]);
    }

    public static function findByApiKey(string $key): ?object
    {
        if ($key === '' || !str_starts_with($key, 'wl_live_')) return null;
        $u = Db::one('SELECT * FROM users WHERE api_key = :k', ['k' => $key]);
        return ($u && $u->status === 'active') ? $u : null;
    }

    public static function findByTestKey(string $key): ?object
    {
        if ($key === '' || !str_starts_with($key, 'wl_test_')) return null;
        $u = Db::one('SELECT * FROM users WHERE test_api_key = :k', ['k' => $key]);
        return ($u && $u->status === 'active') ? $u : null;
    }

    /** The merchant's test key, minted on first use. */
    public static function testKey(object $u): string
    {
        if ((string) ($u->test_api_key ?? '') !== '') return (string) $u->test_api_key;
        return self::rotateTestKey((int) $u->id);
    }

    public static function rotateTestKey(int $id): string
    {
        $k = random_key('wl_test_');
        Db::update('users', ['test_api_key' => $k, 'updated_at' => now()], 'id = :id', ['id' => $id]);
        return $k;
    }

    public static function findByWithdrawalKey(string $key): ?object
    {
        if ($key === '' || !str_starts_with($key, 'wl_wk_')) return null;
        $u = Db::one('SELECT * FROM users WHERE withdrawal_key = :k', ['k' => $key]);
        return ($u && $u->status === 'active') ? $u : null;
    }

    public static function create(array $data): int
    {
        $email = strtolower(trim((string) $data['email']));
        $now = now();
        return Db::insert('users', [
            'public_id'      => public_id('usr'),
            'email'          => $email,
            'password_hash'  => password_hash((string) $data['password'], PASSWORD_DEFAULT),
            'name'           => substr(trim((string) ($data['name'] ?? '')), 0, 120),
            'business_name'  => substr(trim((string) ($data['business_name'] ?? '')), 0, 120),
            'website'        => substr(trim((string) ($data['website'] ?? '')), 0, 255),
            'role'           => ($data['role'] ?? 'merchant') === 'admin' ? 'admin' : 'merchant',
            'status'         => 'active',
            'email_verified' => (int) ($data['email_verified'] ?? 0),
            'verify_token'   => empty($data['email_verified']) ? bin2hex(random_bytes(24)) : null,
            'api_key'        => random_key('wl_live_'),
            'withdrawal_key' => null,
            'created_at'     => $now,
            'last_ip'        => PHP_SAPI === 'cli' ? '' : client_ip(),
        ]);
    }

    public static function rotateApiKey(int $id): string
    {
        $k = random_key('wl_live_');
        Db::update('users', ['api_key' => $k, 'updated_at' => now()], 'id = :id', ['id' => $id]);
        return $k;
    }

    public static function rotateWithdrawalKey(int $id): string
    {
        $k = random_key('wl_wk_');
        Db::update('users', ['withdrawal_key' => $k, 'updated_at' => now()], 'id = :id', ['id' => $id]);
        return $k;
    }

    public static function setPassword(int $id, string $password): void
    {
        Db::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'reset_token' => null, 'reset_expires' => null, 'updated_at' => now()], 'id = :id', ['id' => $id]);
    }

    /** Effective processing fee this merchant pays: their override, else the site default (on top of CryptoPayr's own fee). */
    public static function feePercent(object $u): float
    {
        return $u->fee_percent !== null ? (float) $u->fee_percent : Settings::float('fee_percent');
    }

    public static function feeFixed(object $u): float
    {
        return $u->fee_fixed !== null ? (float) $u->fee_fixed : Settings::float('fee_fixed');
    }

    public static function payoutFeePercent(object $u): float
    {
        return $u->payout_fee_percent !== null ? (float) $u->payout_fee_percent : Settings::float('payout_fee_percent');
    }

    /** Fee schedule as shown to the merchant: one combined number (CryptoPayr + reseller markup). */
    public static function totalFeePercent(object $u): float
    {
        return round(Settings::float('upstream_fee_percent') + self::feePercent($u), 3);
    }

    public static function totalFeeFixed(object $u): float
    {
        return round(Settings::float('upstream_fixed_fee') + self::feeFixed($u), 2);
    }

    public static function count(string $where = '1=1', array $params = []): int
    {
        return (int) Db::val('SELECT COUNT(*) FROM users WHERE ' . $where, $params);
    }

    public static function list(string $q = '', int $limit = 50, int $offset = 0): array
    {
        $where = '1=1'; $p = [];
        if ($q !== '') {
            $where = '(email LIKE :q OR name LIKE :q2 OR business_name LIKE :q3 OR public_id = :q4)';
            $p = ['q' => '%' . $q . '%', 'q2' => '%' . $q . '%', 'q3' => '%' . $q . '%', 'q4' => $q];
        }
        return Db::all('SELECT * FROM users WHERE ' . $where . ' ORDER BY id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset, $p);
    }

    public static function stats(int $userId): array
    {
        $r = Db::one("SELECT COUNT(*) AS n, COALESCE(SUM(CASE WHEN status='COMPLETED' THEN amount_usd ELSE 0 END),0) AS vol,
            COALESCE(SUM(CASE WHEN status='COMPLETED' THEN 1 ELSE 0 END),0) AS paid FROM payments WHERE user_id = :u", ['u' => $userId]);
        return ['payments' => (int) $r->n, 'paid' => (int) $r->paid, 'volume' => (float) $r->vol];
    }
}
