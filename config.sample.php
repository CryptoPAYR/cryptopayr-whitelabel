<?php
/**
 * Sample configuration. install.php writes the real config.php for you —
 * copy this file only if you prefer to configure by hand (then also create an
 * empty install.lock file next to it and apply app/schema.sql yourself).
 *
 * Any key can be overridden with a process environment variable prefixed WL_
 * (e.g. WL_CP_API_KEY) without editing this file.
 */
define('WL_CONFIG', [
    // MySQL
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '3306',
    'DB_NAME' => '',
    'DB_USER' => '',
    'DB_PASS' => '',

    // CryptoPayr — the ONE account everything runs through (cryptopayr.com → Developers)
    'CP_API_KEY'        => '',   // sk_live_… — payments, lookups, balance
    'CP_WITHDRAWAL_KEY' => '',   // wk_live_… — payouts (optional; payouts are disabled while empty)

    // Secrets — generate with: php -r "echo bin2hex(random_bytes(20));"
    'CRON_KEY' => '',
    'APP_KEY'  => '',

    // Site
    'SITE_URL'    => 'https://pay.example.com',  // public URL, no trailing slash
    'BASE_PATH'   => '',                         // '' at the domain root, '/pay' when installed in a folder
    'TIMEZONE'    => 'UTC',
    'TRUST_PROXY' => '',                         // '1' behind Cloudflare / a reverse proxy
]);
