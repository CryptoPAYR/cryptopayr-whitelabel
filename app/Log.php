<?php
/**
 * System log (`logs` table). Never throws into the calling flow.
 */
declare(strict_types=1);

class Log
{
    public static function write(string $level, string $event, string $message, ?int $userId = null): void
    {
        try {
            Db::insert('logs', [
                'level'      => $level,
                'event'      => substr($event, 0, 64),
                'message'    => substr($message, 0, 2000),
                'user_id'    => $userId,
                'ip'         => PHP_SAPI === 'cli' ? 'cli' : client_ip(),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            error_log('[whitelabel log] ' . $event . ': ' . $message);
        }
    }

    public static function info(string $event, string $message, ?int $userId = null): void { self::write('info', $event, $message, $userId); }
    public static function warn(string $event, string $message, ?int $userId = null): void { self::write('warn', $event, $message, $userId); }
    public static function error(string $event, string $message, ?int $userId = null): void { self::write('error', $event, $message, $userId); }
}
