<?php
/**
 * Key/value settings stored in the `settings` table, loaded once per request.
 * Branding, fees, SMTP and cached upstream data all live here so the admin can
 * change them without touching config.php.
 */
declare(strict_types=1);

class Settings
{
    private static ?array $cache = null;

    public const DEFAULTS = [
        'site_title'          => 'Crypto Payments',
        'site_tagline'        => 'Accept crypto payments. Get paid in minutes.',
        'site_url'            => '',
        'support_email'       => '',
        'brand_color'         => '#08a05a',
        'logo_path'           => '',
        'favicon_path'        => '',
        'default_theme'       => 'light',
        'theme_preset'        => '',        // '' = emerald, or custom when brand_color was changed (pre-1.1 installs)
        'ui_font'             => 'grotesk',
        'ui_radius'           => 'soft',
        'ui_surface'          => 'outlined',
        'ui_backdrop'         => 'grid',
        'ui_buttons'          => 'solid',
        'ui_sidebar'          => 'light',
        'ui_header'           => 'glass',
        'ui_hero'             => 'split',
        'ui_checkout'         => 'card',
        'ui_density'          => 'comfortable',
        'registration_open'   => '1',
        'require_email_verify'=> '1',
        'fee_percent'         => '1.0',     // reseller markup on top of the CryptoPayr fee
        'fee_fixed'           => '0.00',
        'payout_fee_percent'  => '0.5',     // reseller markup on payouts (on top of CryptoPayr's)
        'min_payout_usd'      => '10',
        'max_payment_usd'     => '100000',
        'min_payment_usd'     => '1',
        'default_currency'    => 'USD',
        'upstream_fee_percent'=> '2.0',     // cached from GET /api/v1/account
        'upstream_fixed_fee'  => '0.10',
        'upstream_account_id' => '',
        'upstream_email'      => '',
        'methods_cache'       => '',
        'methods_cached_at'   => '0',
        'rates_cache'         => '',
        'rates_cached_at'     => '0',
        'smtp_host'           => '',
        'smtp_port'           => '587',
        'smtp_encryption'     => 'tls',
        'smtp_user'           => '',
        'smtp_pass'           => '',
        'smtp_from'           => '',
        'smtp_from_name'      => '',
        'cron_last_run'       => '0',
        'footer_text'         => '',
        'terms_url'           => '',
        'privacy_url'         => '',
        'welcome_html'        => '',
        // 1.2 — features the reseller can switch off in Admin → Settings → Features.
        'feature_links'       => '1',
        'feature_donations'   => '1',
        'feature_invoices'    => '1',
        'feature_subscriptions' => '1',
        'feature_pos'         => '1',
        'feature_test_mode'   => '1',
        'feature_plugins'     => '1',
        'require_admin_2fa'   => '0',
        'default_lang'        => 'auto',  // checkout language: auto = browser, else a Lang::LANGS code
        'custom_css'          => '',
        'custom_head_html'    => '',
        'custom_footer_html'  => '',
        'update_check'        => '1',
        'update_cache'        => '',
        'update_checked_at'   => '0',
        'schema_version'      => '0',
        'invoice_seq'         => '0',
    ];

    private static function load(): void
    {
        if (self::$cache !== null) return;
        self::$cache = self::DEFAULTS;
        try {
            foreach (Db::all('SELECT k, v FROM settings') as $r) {
                self::$cache[$r->k] = $r->v;
            }
        } catch (Throwable $e) {
            // Table missing (installer running) — defaults only.
        }
    }

    public static function get(string $key): ?string
    {
        self::load();
        return isset(self::$cache[$key]) ? (string) self::$cache[$key] : null;
    }

    public static function all(): array
    {
        self::load();
        return self::$cache;
    }

    public static function set(string $key, $value): void
    {
        self::load();
        $value = (string) $value;
        if (Db::isMysql()) {
            Db::run('INSERT INTO settings (k, v) VALUES (:k, :v) ON DUPLICATE KEY UPDATE v = VALUES(v)', ['k' => $key, 'v' => $value]);
        } else {
            Db::run('INSERT INTO settings (k, v) VALUES (:k, :v) ON CONFLICT(k) DO UPDATE SET v = excluded.v', ['k' => $key, 'v' => $value]);
        }
        self::$cache[$key] = $value;
    }

    public static function setMany(array $pairs): void
    {
        foreach ($pairs as $k => $v) self::set($k, $v);
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    public static function float(string $key): float
    {
        return (float) (self::get($key) ?? 0);
    }

    public static function bool(string $key): bool
    {
        return in_array(strtolower((string) self::get($key)), ['1', 'true', 'yes', 'on'], true);
    }
}
