<?php
/**
 * Two-factor login: TOTP (RFC 6238 — Google Authenticator, Authy, 1Password…)
 * plus ten one-time backup codes. No dependencies.
 *
 * The TOTP secret is stored encrypted with APP_KEY (AES-256-GCM) so a database
 * dump alone cannot mint codes. Backup codes are stored as SHA-256 hashes and
 * removed as they are used. A code is accepted once per 30-second step, so a
 * phished code cannot be replayed.
 */
declare(strict_types=1);

class TwoFactor
{
    private const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    public const BACKUP_COUNT = 10;

    public static function enabled(object $u): bool
    {
        return (int) ($u->totp_enabled ?? 0) === 1 && (string) ($u->totp_secret ?? '') !== '';
    }

    public static function newSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    /** otpauth:// URI for the QR code an authenticator app scans. */
    public static function uri(string $secret, string $account): string
    {
        $issuer = (string) setting('site_title', 'Payments');
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account)
            . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
    }

    public static function code(string $secret, ?int $step = null): string
    {
        $step = $step ?? intdiv(time(), 30);
        $key = self::base32Decode($secret);
        $h = hash_hmac('sha1', pack('N*', 0) . pack('N*', $step), $key, true);
        $o = ord($h[19]) & 0x0f;
        $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
        return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Check a 6-digit code against a plain secret (±1 step for clock drift). Returns the matching step or null. */
    public static function match(string $secret, string $code): ?int
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6 || $secret === '') return null;
        $now = intdiv(time(), 30);
        for ($i = -1; $i <= 1; $i++) {
            if (hash_equals(self::code($secret, $now + $i), $code)) return $now + $i;
        }
        return null;
    }

    /**
     * Verify a login code for a user: a TOTP code (once per step) or an unused
     * backup code (consumed). Rate limited per account.
     */
    public static function verifyLogin(object $u, string $input): bool
    {
        if (!RateLimit::check('2fa:' . $u->id, 8, 600)) return false;
        $input = trim($input);
        $secret = self::secretOf($u);
        if (preg_match('/^\d{3}\s?\d{3}$/', $input)) {
            $step = self::match($secret, $input);
            if ($step === null) return false;
            return RateLimit::check('2fa-used:' . $u->id . ':' . $step, 1, 120);
        }
        return self::consumeBackup($u, $input);
    }

    // ── Enrol / disable ──────────────────────────────────────────────────────

    /** Turn 2FA on once the user proves the app works. Returns the plain backup codes (shown once). */
    public static function enable(int $userId, string $secret, string $code): ?array
    {
        if (self::match($secret, $code) === null) return null;
        $codes = self::newBackupCodes();
        Db::update('users', [
            'totp_secret'  => self::seal($secret),
            'totp_enabled' => 1,
            'totp_backup'  => json_encode(array_map([self::class, 'hashCode'], $codes)),
            'updated_at'   => now(),
        ], 'id = :id', ['id' => $userId]);
        Log::info('2FA_ENABLED', '', $userId);
        return $codes;
    }

    public static function disable(int $userId, string $reason = 'user'): void
    {
        Db::update('users', ['totp_secret' => null, 'totp_enabled' => 0, 'totp_backup' => null, 'updated_at' => now()], 'id = :id', ['id' => $userId]);
        Log::warn('2FA_DISABLED', 'by ' . $reason, $userId);
    }

    public static function regenerateBackup(int $userId): array
    {
        $codes = self::newBackupCodes();
        Db::update('users', ['totp_backup' => json_encode(array_map([self::class, 'hashCode'], $codes)), 'updated_at' => now()], 'id = :id', ['id' => $userId]);
        return $codes;
    }

    public static function backupLeft(object $u): int
    {
        $list = json_decode((string) ($u->totp_backup ?? ''), true);
        return is_array($list) ? count($list) : 0;
    }

    // ── Internals ────────────────────────────────────────────────────────────

    public static function secretOf(object $u): string
    {
        return self::open((string) ($u->totp_secret ?? ''));
    }

    private static function consumeBackup(object $u, string $input): bool
    {
        $hash = self::hashCode($input);
        $list = json_decode((string) ($u->totp_backup ?? ''), true);
        if (!is_array($list) || !in_array($hash, $list, true)) return false;
        $left = array_values(array_filter($list, fn($h) => !hash_equals($h, $hash)));
        // Conditional on the stored list being unchanged: two requests racing one code consume it once.
        $n = Db::exec('UPDATE users SET totp_backup = :new WHERE id = :id AND totp_backup = :old',
            ['new' => json_encode($left), 'id' => (int) $u->id, 'old' => (string) $u->totp_backup]);
        if ($n === 1) Log::warn('2FA_BACKUP_USED', count($left) . ' backup codes left', (int) $u->id);
        return $n === 1;
    }

    private static function newBackupCodes(): array
    {
        $out = [];
        for ($i = 0; $i < self::BACKUP_COUNT; $i++) {
            $raw = strtolower(self::base32Encode(random_bytes(5)));   // 8 chars
            $out[] = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
        }
        return $out;
    }

    public static function hashCode(string $code): string
    {
        return hash('sha256', strtolower(preg_replace('/[^A-Za-z0-9]/', '', $code)));
    }

    private static function key(): string
    {
        $k = (string) wl_config('APP_KEY', '');
        return $k !== '' ? hash('sha256', 'totp|' . $k, true) : '';
    }

    public static function seal(string $plain): string
    {
        $key = self::key();
        if ($key === '') return 'p:' . $plain;
        $iv = random_bytes(12); $tag = '';
        $ct = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        return 'v1:' . base64_encode($iv . $tag . $ct);
    }

    public static function open(string $stored): string
    {
        if (str_starts_with($stored, 'p:')) return substr($stored, 2);
        if (!str_starts_with($stored, 'v1:')) return '';
        $raw = base64_decode(substr($stored, 3), true);
        $key = self::key();
        if ($raw === false || strlen($raw) < 29 || $key === '') return '';
        $out = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $out === false ? '' : $out;
    }

    public static function base32Encode(string $bin): string
    {
        $bits = '';
        foreach (str_split($bin) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        $out = '';
        foreach (str_split($bits, 5) as $chunk) $out .= self::B32[bindec(str_pad($chunk, 5, '0'))];
        return $out;
    }

    public static function base32Decode(string $s): string
    {
        $s = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s));
        $bits = '';
        foreach (str_split($s) as $c) $bits .= str_pad(decbin((int) strpos(self::B32, $c)), 5, '0', STR_PAD_LEFT);
        $out = '';
        foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
        return $out;
    }
}
