<?php
/**
 * Schema upgrades for existing installs. Runs once per version bump, on the
 * first request after the new files are uploaded: re-applies schema.sql (new
 * tables are CREATE TABLE IF NOT EXISTS) and adds columns older installs lack.
 * Never drops or rewrites anything.
 */
declare(strict_types=1);

class Migrate
{
    /** Bump when schema.sql gains a table or a column. */
    public const VERSION = 3;

    /** Columns added after 1.0, per table: name => MySQL definition. */
    private const COLUMNS = [
        'users' => [
            'totp_secret'  => 'VARCHAR(255) NULL',
            'totp_enabled' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'totp_backup'  => 'TEXT NULL',
            'test_api_key' => 'VARCHAR(80) NULL',
        ],
        'webhook_out' => [
            'is_test' => 'TINYINT(1) NOT NULL DEFAULT 0',
        ],
        'subscriptions' => [
            'anchor_day' => 'TINYINT UNSIGNED NULL',
        ],
    ];

    /**
     * Columns that exist but were created too small, per table: name => MySQL definition.
     * 1.2.0 made totp_secret VARCHAR(64); the encrypted secret is ~83 characters, so
     * turning on 2FA failed on MySQL (SQLite ignores lengths).
     */
    private const WIDEN = [
        'users' => ['totp_secret' => 'VARCHAR(255) NULL'],
    ];

    public static function needed(): bool
    {
        return (int) Settings::get('schema_version') < self::VERSION;
    }

    /** Idempotent. Returns true when an upgrade ran. */
    public static function run(): bool
    {
        if (!self::needed()) return false;
        Db::installSchema();
        foreach (self::COLUMNS as $table => $cols) {
            $have = self::columns($table);
            foreach ($cols as $col => $def) {
                if (in_array($col, $have, true)) continue;
                if (!Db::isMysql()) $def = preg_replace(['/TINYINT\(1\)/i', '/VARCHAR\(\d+\)/i'], ['INTEGER', 'TEXT'], $def);
                Db::pdo()->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $col . ' ' . $def);
            }
        }
        if (Db::isMysql()) {
            foreach (self::WIDEN as $table => $cols) {
                foreach ($cols as $col => $def) Db::pdo()->exec('ALTER TABLE ' . $table . ' MODIFY COLUMN ' . $col . ' ' . $def);
            }
        }
        Settings::set('schema_version', (string) self::VERSION);
        Log::info('SCHEMA_UPGRADED', 'schema version ' . self::VERSION);
        return true;
    }

    /** @return string[] */
    private static function columns(string $table): array
    {
        if (Db::isMysql()) {
            return array_map(fn($r) => (string) $r->Field, Db::all('SHOW COLUMNS FROM ' . $table));
        }
        return array_map(fn($r) => (string) $r->name, Db::all('PRAGMA table_info(' . $table . ')'));
    }
}
