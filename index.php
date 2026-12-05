<?php
/**
 * Front controller. Every request is rewritten here by .htaccess.
 */
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

$router = require __DIR__ . '/app/routes.php';
$router->dispatch();
