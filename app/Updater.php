<?php
/**
 * "Is there a newer version?" — once a day from the cron, never on a page
 * load. Reads a small public JSON manifest ({version, released, url, notes[]})
 * and caches it in settings; the admin panel shows a banner when the manifest
 * is newer than WL_VERSION. Nothing is downloaded or installed automatically.
 * UPDATE_URL in config.php overrides the manifest location ('' disables).
 */
declare(strict_types=1);

class Updater
{
    public const DEFAULT_URL = 'https://cryptopayr.com/assets/downloads/cryptopayr-whitelabel.json';
    public const TTL = 86400;

    /** Test hook: fn(string $url): ?string returning the manifest body. */
    public static $fetcher = null;

    public static function url(): string
    {
        return (string) wl_config('UPDATE_URL', self::DEFAULT_URL);
    }

    public static function check(bool $force = false): ?array
    {
        if (!Settings::bool('update_check') || self::url() === '') return null;
        if (!$force && time() - (int) Settings::get('update_checked_at') < self::TTL) return self::latest();
        Settings::set('update_checked_at', (string) time());
        $body = self::fetch(self::url());
        $m = $body !== null ? json_decode($body, true) : null;
        if (!is_array($m) || !preg_match('/^\d+\.\d+\.\d+$/', (string) ($m['version'] ?? ''))) return self::latest();
        $clean = [
            'version'  => (string) $m['version'],
            'released' => substr((string) ($m['released'] ?? ''), 0, 10),
            'url'      => filter_var((string) ($m['url'] ?? ''), FILTER_VALIDATE_URL) && str_starts_with((string) $m['url'], 'https://') ? (string) $m['url'] : '',
            'notes'    => array_slice(array_map(fn($n) => substr(strip_tags((string) $n), 0, 200), (array) ($m['notes'] ?? [])), 0, 12),
        ];
        Settings::set('update_cache', json_encode($clean));
        return $clean;
    }

    public static function latest(): ?array
    {
        $c = json_decode((string) Settings::get('update_cache'), true);
        return is_array($c) && isset($c['version']) ? $c : null;
    }

    /** The newer release, or null when up to date / unknown / switched off. */
    public static function available(): ?array
    {
        if (!Settings::bool('update_check')) return null;
        $l = self::latest();
        return $l && version_compare($l['version'], WL_VERSION, '>') ? $l : null;
    }

    private static function fetch(string $url): ?string
    {
        if (is_callable(self::$fetcher)) return (self::$fetcher)($url);
        if (!str_starts_with($url, 'https://')) return null;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => 'WhiteLabelGateway/' . WL_VERSION,
        ]);
        $out = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return is_string($out) && $code === 200 && strlen($out) < 65536 ? $out : null;
    }
}
