<?php
/**
 * Global helper functions. Kept tiny and dependency-free.
 */
declare(strict_types=1);

/** Thrown instead of exit() under the test harness so a request can be unwound. */
class HttpStop extends Exception {}

/** End the request. Under WL_TESTING it throws HttpStop instead of exiting. */
function wl_stop(): never
{
    if (defined('WL_TESTING')) throw new HttpStop();
    exit;
}

/** Read a value from config.php's WL_CONFIG array (process env overrides it). */
function wl_config(string $key, $default = null)
{
    $env = getenv('WL_' . $key);
    if ($env !== false && $env !== '') return $env;
    $cfg = defined('WL_CONFIG') ? WL_CONFIG : [];
    return array_key_exists($key, $cfg) && $cfg[$key] !== '' ? $cfg[$key] : $default;
}

/** HTML-escape. */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function wl_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') return true;
    if (($_SERVER['HTTP_CF_VISITOR'] ?? '') !== '' && str_contains((string) $_SERVER['HTTP_CF_VISITOR'], 'https')) return true;
    return false;
}

/** Path prefix the app is mounted under ("" at the docroot, "/pay" in a folder). */
function wl_base_path(): string
{
    static $base = null;
    if ($base !== null) return $base;
    $cfg = wl_config('BASE_PATH');
    if ($cfg !== null && $cfg !== '') {
        $base = '/' . trim((string) $cfg, '/');
        if ($base === '/') $base = '';
        return $base;
    }
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $dir = rtrim(dirname($script), '/');
    $base = ($dir === '/' || $dir === '.') ? '' : $dir;
    return $base;
}

/** Absolute public URL of the installation, no trailing slash. */
function wl_site_url(): string
{
    $configured = (string) (Settings::get('site_url') ?: wl_config('SITE_URL', ''));
    if ($configured !== '') return rtrim($configured, '/');
    $scheme = wl_is_https() ? 'https' : 'http';
    $host   = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    return $scheme . '://' . $host . wl_base_path();
}

/** Relative URL (respects a sub-folder install). */
function url(string $path = ''): string
{
    $path = '/' . ltrim($path, '/');
    return (wl_base_path() ?: '') . ($path === '/' ? '/' : $path);
}

/** Absolute URL. */
function abs_url(string $path = ''): string
{
    return wl_site_url() . '/' . ltrim($path, '/');
}

/**
 * Public URL of an uploaded brand asset (logo / favicon). Served by the /brand/{file} route:
 * the files live in uploads/, which the web server refuses outright, so /uploads/… could never
 * load on Apache or nginx. Paths saved by 1.2.0 and earlier (/uploads/x.png) are mapped too.
 */
function brand_url(string $stored, bool $absolute = false): string
{
    if ($stored === '') return '';
    $path = '/brand/' . basename($stored);
    return $absolute ? abs_url($path) : url($path);
}

function redirect(string $path, int $code = 302): void
{
    $to = preg_match('#^https?://#i', $path) ? $path : url($path);
    header('Location: ' . $to, true, $code);
    wl_stop();
}

function wl_wants_json(): bool
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
    return str_contains($uri, '/api/') || str_contains($accept, 'application/json');
}

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    wl_stop();
}

function api_ok(array $data = [], string $message = 'OK'): void
{
    json_out(['status' => 'success', 'message' => $message, 'data' => $data, 'timestamp' => time()]);
}

function api_error(string $message, int $code = 400): void
{
    json_out(['status' => 'failed', 'error' => $message, 'timestamp' => time()], $code);
}

/** Flash messages (one-shot, session-backed). */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/** CSRF: one token per session, sent in every POST form. */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = (string) ($_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        if (wl_wants_json()) json_out(['status' => 'failed', 'error' => 'Session expired, reload the page'], 419);
        echo '<!doctype html><meta charset="utf-8"><title>Expired</title><body style="font-family:system-ui;padding:3rem;text-align:center"><h1>Form expired</h1><p>Go back, reload the page and try again.</p></body>';
        wl_stop();
    }
}

function money(float|string|null $n, string $cur = 'USD'): string
{
    $n = (float) ($n ?? 0);
    $sym = ['USD' => '$', 'EUR' => '€', 'GBP' => '£'][$cur] ?? '';
    return $sym . number_format($n, 2) . ($sym === '' ? ' ' . $cur : '');
}

function crypto_fmt($n, int $dp = 8): string
{
    $s = number_format((float) $n, $dp, '.', '');
    $s = rtrim(rtrim($s, '0'), '.');
    return $s === '' ? '0' : $s;
}

/**
 * The visitor's IP. With TRUST_PROXY on, forwarding headers are believed only from the hop
 * that sets them: CF-Connecting-IP when the request really comes from Cloudflare, X-Real-IP /
 * X-Forwarded-For when it comes from a proxy on this machine or private network. Anyone
 * reaching the server directly can't pick their own IP (and dodge per-IP limits).
 */
function client_ip(): string
{
    $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    if (!(bool) wl_config('TRUST_PROXY', false)) return $remote;
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP']) && ip_in_ranges($remote, CLOUDFLARE_RANGES)) {
        $ip = trim((string) $_SERVER['HTTP_CF_CONNECTING_IP']);
        if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
    }
    $local = !filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    if ($local) {
        if (!empty($_SERVER['HTTP_X_REAL_IP']) && filter_var(trim((string) $_SERVER['HTTP_X_REAL_IP']), FILTER_VALIDATE_IP)) return trim((string) $_SERVER['HTTP_X_REAL_IP']);
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            // Right to left: the first address our own proxy didn't add is the client.
            foreach (array_reverse(array_map('trim', explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']))) as $ip) {
                if (!filter_var($ip, FILTER_VALIDATE_IP)) break;
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return $ip;
            }
        }
    }
    return $remote;
}

/** Cloudflare's published edge ranges (cloudflare.com/ips). */
const CLOUDFLARE_RANGES = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
    '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
    '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
];

function ip_in_ranges(string $ip, array $ranges): bool
{
    $bin = @inet_pton($ip);
    if ($bin === false) return false;
    foreach ($ranges as $cidr) {
        [$net, $bits] = explode('/', $cidr);
        $nb = @inet_pton($net);
        if ($nb === false || strlen($nb) !== strlen($bin)) continue;
        $bits = (int) $bits; $bytes = intdiv($bits, 8); $rem = $bits % 8;
        if (substr($bin, 0, $bytes) !== substr($nb, 0, $bytes)) continue;
        if ($rem === 0 || ((ord($bin[$bytes]) ^ ord($nb[$bytes])) & (0xff << (8 - $rem)) & 0xff) === 0) return true;
    }
    return false;
}

function random_key(string $prefix, int $bytes = 24): string
{
    return $prefix . bin2hex(random_bytes($bytes));
}

/** Stripe-style public id: prefix + 20 base62 chars. */
function public_id(string $prefix): string
{
    $alphabet = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $out = '';
    for ($i = 0; $i < 20; $i++) $out .= $alphabet[random_int(0, 61)];
    return $prefix . '_' . $out;
}

function now(): string
{
    return gmdate('Y-m-d H:i:s');
}

/** Stored UTC datetime → ISO 8601 for API output (null stays null). */
function iso_time(?string $ts): ?string
{
    return $ts ? gmdate('c', (int) strtotime($ts . ' UTC')) : null;
}

function setting(string $key, $default = '')
{
    $v = Settings::get($key);
    return ($v === null || $v === '') ? $default : $v;
}

/** A well-formed http(s) URL. FILTER_VALIDATE_URL alone accepts javascript://… */
function http_url(string $url): bool
{
    return (bool) filter_var($url, FILTER_VALIDATE_URL) && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
}

/** True for an address a webhook may be sent to: not private, loopback, link-local or reserved. */
function public_ip(string $ip): bool
{
    if (!filter_var($ip, FILTER_VALIDATE_IP)) return false;
    $lc = strtolower($ip);
    // IPv4-mapped / -compatible IPv6 (::ffff:127.0.0.1, ::127.0.0.1) is judged by its IPv4 part.
    if (preg_match('/^::(ffff:)?(\d+\.\d+\.\d+\.\d+)$/', $lc, $m)) return public_ip($m[2]);
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $bin = inet_pton($ip);
        if ($bin === false) return false;
        $b0 = ord($bin[0]); $b1 = ord($bin[1]);
        if (($b0 & 0xfe) === 0xfc) return false;                       // fc00::/7 unique-local
        if ($b0 === 0xfe && ($b1 & 0xc0) === 0x80) return false;       // fe80::/10 link-local
        if ($b0 === 0xfe && ($b1 & 0xc0) === 0xc0) return false;       // fec0::/10 site-local
        if (substr($bin, 0, 12) === str_repeat("\0", 10) . "\xff\xff") return public_ip(inet_ntop(substr($bin, 12)));
        if (trim($bin, "\0") === '' || $bin === str_repeat("\0", 15) . "\1") return false;  // :: and ::1
        if (str_starts_with($lc, '64:ff9b:') || str_starts_with($lc, '2002:')) return false; // NAT64 / 6to4 can wrap internal v4
    }
    return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
}

/**
 * One of this server's own addresses: the address the request came in on,
 * what the machine's hostname resolves to, and WL_OWN_IPS (comma-separated,
 * for addresses PHP can't see, e.g. a public IP behind NAT).
 */
function own_ip(string $ip): bool
{
    static $own = null;
    if ($own === null) {
        $own = [];
        foreach (['SERVER_ADDR', 'LOCAL_ADDR'] as $k) if (!empty($_SERVER[$k])) $own[] = (string) $_SERVER[$k];
        $name = (string) @gethostname();
        if ($name !== '' && !(defined('WL_TESTING') && WL_TESTING)) foreach ((array) (@gethostbynamel($name) ?: []) as $a) $own[] = $a;
        $cfg = defined('WL_OWN_IPS') ? (string) WL_OWN_IPS : (string) (getenv('WL_OWN_IPS') ?: '');
        foreach (explode(',', $cfg) as $a) if (trim($a) !== '') $own[] = trim($a);
        $own = array_values(array_filter(array_map(static fn ($a) => @inet_pton(trim($a, '[]')), $own)));
    }
    $list = $own;
    if (defined('WL_TESTING') && WL_TESTING && isset($GLOBALS['wl_own'])) {
        foreach ((array) $GLOBALS['wl_own'] as $a) $list[] = @inet_pton($a);
    }
    $bin = @inet_pton(trim($ip, '[]'));
    return $bin !== false && in_array($bin, $list, true);
}

/** Every A and AAAA address of a host (an IP literal returns itself). */
function resolve_ips(string $host): array
{
    $host = trim($host, '[]');
    if (filter_var($host, FILTER_VALIDATE_IP)) return [$host];
    if (defined('WL_TESTING') && WL_TESTING && isset($GLOBALS['wl_dns'][$host])) return (array) $GLOBALS['wl_dns'][$host];
    $ips = [];
    foreach ((array) @dns_get_record($host, DNS_A | DNS_AAAA) as $r) {
        if (!is_array($r)) continue;
        if (!empty($r['ip'])) $ips[] = (string) $r['ip'];
        if (!empty($r['ipv6'])) $ips[] = (string) $r['ipv6'];
    }
    if (!$ips) $ips = (array) (@gethostbynamel($host) ?: []);
    return array_values(array_unique($ips));
}

/**
 * Resolve a webhook URL to one checked public address to connect to, or null. The caller pins
 * the connection to it (CURLOPT_RESOLVE), so a DNS answer that changes between this check and
 * the request (rebinding), or an AAAA record pointing inside, can't redirect it.
 */
function pinned_target(string $url): ?array
{
    $p = parse_url(trim($url));
    if (!$p || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || empty($p['host'])) return null;
    $host = strtolower(trim($p['host'], '[]'));
    if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) return null;
    $ips = resolve_ips($host);
    if (!$ips) return null;
    foreach ($ips as $ip) if (!public_ip($ip) || own_ip($ip)) return null;   // any internal record or this server → refuse outright
    $port = (int) ($p['port'] ?? (strtolower($p['scheme']) === 'https' ? 443 : 80));
    // Only the web ports: the control panel (Plesk 8443/8880, cPanel 2083,
    // Webmin 10000) and other services live on the rest, and a request from
    // this server to its own public IP counts as local to them.
    if (!in_array($port, [80, 443], true)) return null;
    $ip = $ips[0];
    return ['host' => $host, 'port' => $port, 'ip' => $ip, 'resolve' => $host . ':' . $port . ':' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip)];
}

/** Validate an http(s) URL that resolves to a public host (SSRF guard for webhooks / redirects). */
function safe_public_url(string $url): bool
{
    $url = trim($url);
    if ($url === '' || strlen($url) > 2000) return false;
    $p = parse_url($url);
    if (!$p || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || empty($p['host'])) return false;
    $host = strtolower(trim($p['host'], '[]'));
    if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) return false;
    $ips = resolve_ips($host);
    if (!$ips) return false;
    foreach ($ips as $ip) if (!public_ip($ip)) return false;
    return true;
}

function status_badge(string $status): string
{
    $map = [
        'COMPLETED' => 'success', 'PAID' => 'success', 'PENDING' => 'warning', 'PROCESSING' => 'info',
        'CREATED' => 'muted', 'EXPIRED' => 'muted', 'CANCELLED' => 'muted', 'REJECTED' => 'danger',
        'FAILED' => 'danger', 'UNDERPAID' => 'warning', 'ACTIVE' => 'success', 'BANNED' => 'danger',
    ];
    $c = $map[strtoupper($status)] ?? 'muted';
    return '<span class="wl-badge wl-badge-' . $c . '">' . e(strtoupper($status)) . '</span>';
}

function time_ago(?string $ts): string
{
    if (!$ts) return '—';
    $d = time() - strtotime($ts . ' UTC');
    if ($d < 60) return 'just now';
    if ($d < 3600) return floor($d / 60) . 'm ago';
    if ($d < 86400) return floor($d / 3600) . 'h ago';
    return floor($d / 86400) . 'd ago';
}

function fmt_dt(?string $ts): string
{
    if (!$ts) return '—';
    return date('d M Y H:i', strtotime($ts . ' UTC'));
}

/**
 * Coin logo: the bundled SVG under assets/coins/ when there is one, otherwise a
 * coloured monogram. $class adds size modifiers (e.g. 'sm').
 */
function coin_icon(string $ticker, string $class = ''): string
{
    $t = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $ticker));
    $cls = trim('wl-coin ' . $class);
    if ($t !== '' && is_file(WL_ROOT . '/assets/coins/' . $t . '.svg')) {
        return '<span class="' . e($cls) . ' has-icon"><img src="' . e(url('/assets/coins/' . $t . '.svg')) . '" alt="" loading="lazy" width="36" height="36"></span>';
    }
    return '<span class="' . e($cls . ' wl-coin-' . strtolower($t)) . '">' . e(substr($t, 0, 1)) . '</span>';
}

/** Is an optional module switched on (Admin → Settings → Features)? */
function feature(string $name): bool
{
    return Settings::bool('feature_' . $name);
}

/** Translated buyer-facing string (see Lang). :placeholders are replaced from $vars. */
function t(string $key, array $vars = []): string
{
    return Lang::get($key, $vars);
}

/** Escaped translated string. */
function te(string $key, array $vars = []): string
{
    return e(Lang::get($key, $vars));
}

/** Translated string with inline markup: the template is escaped, then :vars are inserted as-is (pass pre-escaped HTML). */
function tr(string $key, array $htmlVars = []): string
{
    $s = e(Lang::get($key));
    foreach ($htmlVars as $k => $v) $s = str_replace(':' . $k, (string) $v, $s);
    return $s;
}

function invoice_badge(string $status): string
{
    $map = ['draft' => ['muted', 'Draft'], 'open' => ['warning', 'Open'], 'paid' => ['success', 'Paid'], 'partial' => ['warning', 'Part-paid'], 'void' => ['muted', 'Void']];
    [$c, $l] = $map[$status] ?? ['muted', ucfirst($status)];
    return '<span class="wl-badge wl-badge-' . $c . '">' . e($l) . '</span>';
}
