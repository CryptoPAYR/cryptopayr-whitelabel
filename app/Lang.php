<?php
/**
 * Buyer-facing translations: checkout, test checkout, payment links, donation
 * and invoice pages. One flat `key => string` file per language in app/lang/;
 * en.php is the source of truth and every other file is merged over it, so a
 * missing key shows English rather than a raw key. The merchant portal and the
 * admin panel stay English (the reseller and their merchants chose this site).
 *
 * Language order: ?lang= (remembered in a cookie) → the wl_lang cookie → the
 * admin's fixed choice → the browser's Accept-Language → English.
 */
declare(strict_types=1);

class Lang
{
    public const LANGS = [
        'en' => 'English', 'es' => 'Español', 'de' => 'Deutsch', 'fr' => 'Français',
        'pt' => 'Português', 'it' => 'Italiano', 'nl' => 'Nederlands', 'tr' => 'Türkçe',
        'ru' => 'Русский', 'zh' => '中文',
    ];

    private static ?string $current = null;
    private static array $cache = [];

    public static function current(): string
    {
        if (self::$current !== null) return self::$current;
        $q = strtolower((string) ($_GET['lang'] ?? ''));
        if (isset(self::LANGS[$q])) {
            if (PHP_SAPI !== 'cli' && !headers_sent()) setcookie('wl_lang', $q, ['expires' => time() + 31536000, 'path' => wl_base_path() ?: '/', 'samesite' => 'Lax', 'secure' => wl_is_https()]);
            return self::$current = $q;
        }
        $c = strtolower((string) ($_COOKIE['wl_lang'] ?? ''));
        if (isset(self::LANGS[$c])) return self::$current = $c;
        $fixed = (string) setting('default_lang', 'auto');
        if (isset(self::LANGS[$fixed])) return self::$current = $fixed;
        return self::$current = self::fromHeader((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
    }

    /** Best supported match for an Accept-Language header, by q-weight. */
    public static function fromHeader(string $header): string
    {
        $best = 'en'; $bestQ = 0.0;
        foreach (explode(',', $header) as $part) {
            $bits = explode(';', trim($part));
            $tag = strtolower(substr(trim($bits[0]), 0, 2));
            $qv = 1.0;
            foreach (array_slice($bits, 1) as $b) if (preg_match('/q=([0-9.]+)/', $b, $m)) $qv = (float) $m[1];
            if (isset(self::LANGS[$tag]) && $qv > $bestQ) { $best = $tag; $bestQ = $qv; }
        }
        return $best;
    }

    /** Forget the resolved language (tests run many requests in one process). */
    public static function reset(): void
    {
        self::$current = null;
    }

    /** Force a language for this request (tests, emails in the customer's language). */
    public static function set(string $code): void
    {
        self::$current = isset(self::LANGS[$code]) ? $code : 'en';
    }

    /**
     * Run $fn in the language customer emails use: the site's fixed checkout language, else
     * English. Never the browser language of whoever triggered the send (a merchant in the
     * portal, or the API / cron with none).
     */
    public static function forCustomerEmail(callable $fn)
    {
        $prev = self::$current;
        $fixed = (string) setting('default_lang', 'auto');
        self::$current = isset(self::LANGS[$fixed]) ? $fixed : 'en';
        try { return $fn(); } finally { self::$current = $prev; }
    }

    public static function strings(string $code): array
    {
        if (isset(self::$cache[$code])) return self::$cache[$code];
        $en = self::load('en');
        return self::$cache[$code] = $code === 'en' ? $en : array_merge($en, self::load($code));
    }

    private static function load(string $code): array
    {
        $f = WL_APP . '/lang/' . $code . '.php';
        if (!isset(self::LANGS[$code]) || !is_file($f)) return [];
        $a = include $f;
        return is_array($a) ? $a : [];
    }

    public static function get(string $key, array $vars = []): string
    {
        $s = self::strings(self::current())[$key] ?? $key;
        foreach ($vars as $k => $v) $s = str_replace(':' . $k, (string) $v, $s);
        return $s;
    }

    /** Strings the checkout script needs, as JSON for a data attribute. */
    public static function js(array $keys): string
    {
        $out = [];
        foreach ($keys as $k) $out[$k] = self::get($k);
        return (string) json_encode($out, JSON_UNESCAPED_UNICODE);
    }
}
