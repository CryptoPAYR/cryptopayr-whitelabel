<?php
/**
 * Fixed-window rate limiter backed by the `rate_limits` table. Fail-open.
 */
declare(strict_types=1);

class RateLimit
{
    /**
     * Atomic: every step is a single conditional statement, so parallel requests can't all
     * read "under the limit" and pass together (it guards 2FA codes and logins).
     */
    public static function check(string $bucket, int $limit, int $window): bool
    {
        // Buckets keyed on user input (emails) can outgrow the column; an insert error would
        // fail open, so long names are hashed instead.
        if (strlen($bucket) > 150) $bucket = 'h:' . hash('sha256', $bucket);
        try {
            $now = time();
            // 1. Make sure the bucket exists (a no-op when it does).
            Db::run(Db::isMysql()
                ? 'INSERT IGNORE INTO rate_limits (bucket, hits, reset_at) VALUES (:b, 0, :r)'
                : 'INSERT INTO rate_limits (bucket, hits, reset_at) VALUES (:b, 0, :r) ON CONFLICT(bucket) DO NOTHING',
                ['b' => $bucket, 'r' => $now + $window]);
            // 2. Start a new window if the old one ran out.
            Db::exec('UPDATE rate_limits SET hits = 0, reset_at = :r WHERE bucket = :b AND reset_at <= :now', ['r' => $now + $window, 'b' => $bucket, 'now' => $now]);
            // 3. Take a slot only while one is free.
            return Db::exec('UPDATE rate_limits SET hits = hits + 1 WHERE bucket = :b AND hits < :limit', ['b' => $bucket, 'limit' => $limit]) === 1;
        } catch (Throwable $e) {
            return true;
        }
    }

    /** Enforce: answers 429 and stops when exceeded. */
    public static function guard(string $bucket, int $limit, int $window): void
    {
        if (self::check($bucket, $limit, $window)) return;
        if (wl_wants_json()) api_error('Too many requests, slow down', 429);
        http_response_code(429);
        echo '<!doctype html><meta charset="utf-8"><title>Slow down</title><body style="font-family:system-ui;padding:3rem;text-align:center"><h1>Too many requests</h1><p>Please wait a minute and try again.</p></body>';
        wl_stop();
    }

    public static function purge(): void
    {
        try { Db::exec('DELETE FROM rate_limits WHERE reset_at < :t', ['t' => time() - 3600]); } catch (Throwable $e) {}
    }
}
