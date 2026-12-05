<?php
/**
 * Thin PDO wrapper. One shared connection, always bound parameters.
 */
declare(strict_types=1);

class Db
{
    private static ?PDO $pdo = null;
    /** Override for the installer / tests (a DSN + creds not yet in config.php). */
    public static ?array $override = null;

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) return self::$pdo;
        $c = self::$override ?? [
            'dsn'  => wl_config('DB_DSN', 'mysql:host=' . wl_config('DB_HOST', '127.0.0.1') . ';port=' . wl_config('DB_PORT', '3306') . ';dbname=' . wl_config('DB_NAME', '') . ';charset=utf8mb4'),
            'user' => wl_config('DB_USER', ''),
            'pass' => wl_config('DB_PASS', ''),
        ];
        $pdo = new PDO((string) $c['dsn'], (string) ($c['user'] ?? ''), (string) ($c['pass'] ?? ''), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        if (self::isMysql($pdo)) {
            $pdo->exec("SET NAMES utf8mb4");
            $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
            $pdo->exec("SET time_zone = '+00:00'");
        } elseif ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = ON');
        }
        self::$pdo = $pdo;
        return $pdo;
    }

    /** Drop the shared connection (tests switch databases). */
    public static function reset(): void
    {
        self::$pdo = null;
    }

    public static function isMysql(?PDO $pdo = null): bool
    {
        return ($pdo ?? self::pdo())->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }

    public static function run(string $sql, array $params = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        foreach ($params as $k => $v) {
            $type = PDO::PARAM_STR;
            if (is_int($v)) $type = PDO::PARAM_INT;
            elseif (is_bool($v)) $type = PDO::PARAM_BOOL;
            elseif ($v === null) $type = PDO::PARAM_NULL;
            $st->bindValue(is_int($k) ? $k + 1 : (str_starts_with((string) $k, ':') ? $k : ':' . $k), $v, $type);
        }
        $st->execute();
        return $st;
    }

    public static function one(string $sql, array $params = []): ?object
    {
        $r = self::run($sql, $params)->fetch();
        return $r === false ? null : $r;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    public static function val(string $sql, array $params = [])
    {
        $v = self::run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    /** Execute and return affected rows — what conditional money updates check. */
    public static function exec(string $sql, array $params = []): int
    {
        return self::run($sql, $params)->rowCount();
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', array_map(fn($c) => ':' . $c, $cols)) . ')';
        self::run($sql, $data);
        return (int) self::pdo()->lastInsertId();
    }

    public static function update(string $table, array $data, string $where, array $params = []): int
    {
        $set = implode(', ', array_map(fn($c) => $c . ' = :' . $c, array_keys($data)));
        return self::exec('UPDATE ' . $table . ' SET ' . $set . ' WHERE ' . $where, array_merge($data, $params));
    }

    public static function begin(): void { self::pdo()->beginTransaction(); }
    public static function commit(): void { if (self::pdo()->inTransaction()) self::pdo()->commit(); }
    public static function rollback(): void { if (self::pdo()->inTransaction()) self::pdo()->rollBack(); }

    /** Apply schema.sql (idempotent: CREATE TABLE IF NOT EXISTS). */
    public static function installSchema(): void
    {
        $sql = (string) file_get_contents(WL_APP . '/schema.sql');
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);   // drop comment lines
        if (!self::isMysql()) {
            // SQLite (test harness only): translate the MySQL dialect.
            $sql = preg_replace('/\bINT(EGER)?\s+UNSIGNED\s+NOT NULL AUTO_INCREMENT PRIMARY KEY/i', 'INTEGER PRIMARY KEY AUTOINCREMENT', $sql);
            $sql = preg_replace('/\s+UNSIGNED/i', '', $sql);
            $sql = preg_replace('/\)\s*ENGINE=InnoDB[^;]*;/i', ');', $sql);
            $sql = preg_replace('/,\s*(UNIQUE\s+)?(KEY|INDEX)\s+\w+\s*\([^)]*\)/i', '', $sql);
            $sql = preg_replace('/\bENUM\([^)]*\)/i', 'TEXT', $sql);
            $sql = preg_replace('/\bDATETIME\s+DEFAULT\s+CURRENT_TIMESTAMP\s+ON UPDATE CURRENT_TIMESTAMP/i', 'DATETIME DEFAULT CURRENT_TIMESTAMP', $sql);
            $sql = preg_replace('/\bLONGTEXT\b|\bMEDIUMTEXT\b|\bTINYTEXT\b/i', 'TEXT', $sql);
            $sql = preg_replace('/\bDECIMAL\(\d+,\s*\d+\)/i', 'NUMERIC', $sql);
            $sql = preg_replace('/\bTINYINT\(1\)/i', 'INTEGER', $sql);
            $sql = preg_replace('/\bBIGINT\b/i', 'INTEGER', $sql);
            $sql = preg_replace('/\s+COLLATE\s+\w+/i', '', $sql);
            $sql = preg_replace('/\s+CHARACTER SET\s+\w+/i', '', $sql);
        }
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
            if ($stmt === '') continue;
            self::pdo()->exec($stmt);
        }
    }
}
