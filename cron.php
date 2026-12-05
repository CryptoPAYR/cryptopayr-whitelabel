<?php
/**
 * Shell cron entry point (alternative to GET /cron?key=…).
 * Crontab: every 2 minutes → "php /path/to/cron.php"
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('cli only'); }
define('WL_NO_SESSION', true);
require __DIR__ . '/app/bootstrap.php';
echo json_encode(['ok' => true] + Cron::run(), JSON_PRETTY_PRINT), "\n";
