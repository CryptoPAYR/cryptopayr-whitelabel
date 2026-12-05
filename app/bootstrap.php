<?php
/**
 * Application bootstrap. Included by index.php, install.php and the CLI test
 * harness. Loads config.php, registers the class autoloader, opens the
 * session and exposes the helper functions.
 */
declare(strict_types=1);

define('WL_ROOT', dirname(__DIR__));
define('WL_APP', __DIR__);
define('WL_VERSION', '1.2.5');

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// ── Autoload app classes (app/Foo.php and app/controllers/FooController.php). ─
spl_autoload_register(static function (string $class): void {
    $file = WL_APP . '/' . $class . '.php';
    if (is_file($file)) { require $file; return; }
    $file = WL_APP . '/controllers/' . $class . '.php';
    if (is_file($file)) { require $file; }
});

require_once WL_APP . '/Helpers.php';

// ── Configuration. ───────────────────────────────────────────────────────────
$configFile = WL_ROOT . '/config.php';
if (!defined('WL_INSTALLING')) {
    if (!is_file($configFile) || !is_file(WL_ROOT . '/install.lock')) {
        // Not installed yet: send the visitor to the installer.
        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        header('Location: ' . $base . '/install.php');
        exit;
    }
    require $configFile;
}

if (!defined('WL_CONFIG')) {
    define('WL_CONFIG', []);
}

date_default_timezone_set(wl_config('TIMEZONE', 'UTC'));

// ── Global error handling: log everything, never print internals. ───────────
set_error_handler(static function (int $no, string $str, string $file, int $line): bool {
    if (!(error_reporting() & $no)) return false;
    throw new ErrorException($str, 0, $no, $file, $line);
});
set_exception_handler(static function (Throwable $e): void {
    try { Log::error('EXCEPTION', $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine()); } catch (Throwable $x) {}
    error_log('[whitelabel] ' . $e);
    if (PHP_SAPI === 'cli') { fwrite(STDERR, $e . "\n"); exit(1); }
    http_response_code(500);
    if (wl_wants_json()) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'failed', 'error' => 'Internal error']);
    } else {
        echo '<!doctype html><meta charset="utf-8"><title>Error</title><body style="font-family:system-ui;padding:3rem;text-align:center"><h1>Something went wrong</h1><p>The error has been logged. Please try again shortly.</p></body>';
    }
    exit;
});

// ── Session (cookie-based, hardened). ────────────────────────────────────────
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE && !defined('WL_NO_SESSION')) {
    $secure = wl_is_https();
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => wl_base_path() ?: '/',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('wlsess');
    session_start();
}

// ── Schema upgrades after an update (one settings read when nothing to do). ──
if (!defined('WL_INSTALLING')) {
    try { Migrate::run(); } catch (Throwable $e) { error_log('[whitelabel] migration failed: ' . $e->getMessage()); }
}
