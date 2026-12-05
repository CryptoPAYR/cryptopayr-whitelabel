<?php
/**
 * CryptoPayr REST client — the only place the upstream API is spoken to.
 *
 * Everything runs through the ONE CryptoPayr account configured in config.php:
 *   CP_API_KEY        sk_live_…   payments, lookups, balance, estimates
 *   CP_WITHDRAWAL_KEY wk_live_…   payout/create only
 *
 * Every method returns ['ok' => bool, 'data' => array, 'error' => string,
 * 'http' => int]. Nothing here throws — callers decide what a failure means.
 */
declare(strict_types=1);

class CryptoPayr
{
    public const BASE = 'https://cryptopayr.com/api/v1';

    /** Test hook: a callable(method, path, body, key) => ['ok','data','error','http'] replaces HTTP. */
    public static $transport = null;

    public static function apiKey(): string
    {
        return (string) wl_config('CP_API_KEY', '');
    }

    public static function withdrawalKey(): string
    {
        return (string) wl_config('CP_WITHDRAWAL_KEY', '');
    }

    public static function base(): string
    {
        return rtrim((string) wl_config('CP_API_BASE', self::BASE), '/');
    }

    // ── Transport ────────────────────────────────────────────────────────────

    public static function request(string $method, string $path, array $body = [], ?string $key = null, array $headers = []): array
    {
        if (self::$transport !== null) {
            return call_user_func(self::$transport, $method, $path, $body, $key, $headers);
        }
        $key = $key ?? self::apiKey();
        $url = self::base() . '/' . ltrim($path, '/');
        if ($method === 'GET' && $body) $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($body);

        $ch = curl_init($url);
        $hdr = ['Accept: application/json', 'User-Agent: CryptoPayr-WhiteLabel/' . WL_VERSION];
        if ($key !== '') $hdr[] = 'Authorization: Bearer ' . $key;
        foreach ($headers as $h) $hdr[] = $h;
        if ($method !== 'GET') {
            $hdr[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $hdr,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw  = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['ok' => false, 'data' => [], 'error' => 'Connection failed: ' . $err, 'http' => 0, 'transport' => true];
        }
        $json = json_decode((string) $raw, true);
        if (!is_array($json)) {
            return ['ok' => false, 'data' => [], 'error' => 'Unexpected response (' . $http . ')', 'http' => $http, 'transport' => true];
        }
        if (($json['status'] ?? '') !== 'success') {
            return ['ok' => false, 'data' => is_array($json['data'] ?? null) ? $json['data'] : [], 'error' => (string) ($json['error'] ?? $json['message'] ?? 'Request failed'), 'http' => $http];
        }
        return ['ok' => true, 'data' => is_array($json['data'] ?? null) ? $json['data'] : [], 'error' => '', 'http' => $http, 'message' => (string) ($json['message'] ?? '')];
    }

    // ── Account ──────────────────────────────────────────────────────────────

    public static function account(?string $key = null): array
    {
        return self::request('GET', 'account', [], $key);
    }

    public static function balance(?string $key = null): array
    {
        return self::request('GET', 'balance', [], $key);
    }

    // ── Payments ─────────────────────────────────────────────────────────────

    public static function createPayment(float $amount, string $currency, string $metadata, string $webhookUrl, ?string $idemKey = null): array
    {
        $headers = $idemKey ? ['Idempotency-Key: ' . $idemKey] : [];
        return self::request('POST', 'payment/create', [
            'amount'      => round($amount, 2),
            'currency'    => strtoupper($currency),
            'metadata'    => substr($metadata, 0, 255),
            'webhook_url' => $webhookUrl,
        ], null, $headers);
    }

    public static function lookup(string $tid): array
    {
        return self::request('GET', 'payment/lookup', ['tid' => $tid], '');
    }

    public static function address(string $tid, string $coin, string $network = ''): array
    {
        return self::request('POST', 'payment/address', ['tid' => $tid, 'coin' => $coin, 'network' => $network]);
    }

    public static function recheck(string $tid): array
    {
        // Form-encoded on purpose: the endpoint reads $_POST.
        if (self::$transport !== null) return call_user_func(self::$transport, 'POST', 'payment/recheck', ['tid' => $tid], '', []);
        $ch = curl_init(self::base() . '/payment/recheck');
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['tid' => $tid]),
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $raw = curl_exec($ch); $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        $json = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($json)) return ['ok' => false, 'data' => [], 'error' => 'Unexpected response', 'http' => $http];
        return ['ok' => ($json['status'] ?? '') === 'success', 'data' => (array) ($json['data'] ?? []), 'error' => (string) ($json['error'] ?? ''), 'http' => $http, 'message' => (string) ($json['message'] ?? '')];
    }

    public static function cancel(string $tid): array
    {
        return self::request('POST', 'payment/cancel', ['tid' => $tid]);
    }

    /** Coin/network catalogue, cached in settings for 10 minutes. */
    public static function methods(bool $fresh = false): array
    {
        $age = time() - (int) Settings::get('methods_cached_at');
        $cached = (string) Settings::get('methods_cache');
        if (!$fresh && $cached !== '' && $age < 600) {
            $c = json_decode($cached, true);
            if (is_array($c) && $c) return $c;
        }
        $r = self::request('GET', 'payment/methods', [], '');
        if ($r['ok'] && !empty($r['data']['coins'])) {
            $coins = array_values(array_filter($r['data']['coins'], fn($c) => !empty($c['ticker'])));
            usort($coins, fn($a, $b) => self::coinRank($a['ticker']) <=> self::coinRank($b['ticker']) ?: strcmp($a['ticker'], $b['ticker']));
            Settings::set('methods_cache', json_encode($coins));
            Settings::set('methods_cached_at', (string) time());
            return $coins;
        }
        $c = json_decode($cached, true);
        return is_array($c) ? $c : [];
    }

    private static function coinRank(string $t): int
    {
        $top = ['BTC', 'ETH', 'USDT', 'USDC', 'BNB', 'SOL', 'TRX', 'LTC', 'DOGE', 'TON', 'XMR', 'DAI', 'POL', 'MATIC', 'AVAX', 'BCH', 'DASH'];
        $i = array_search($t, $top, true);
        return $i === false ? 1000 : $i;
    }

    /** USD rates for every tracked coin, cached 60s. */
    public static function rates(): array
    {
        $age = time() - (int) Settings::get('rates_cached_at');
        $cached = (string) Settings::get('rates_cache');
        if ($cached !== '' && $age < 60) {
            $c = json_decode($cached, true);
            if (is_array($c)) return $c;
        }
        $r = self::request('GET', 'rates', [], '');
        if ($r['ok'] && isset($r['data']['rates'])) {
            Settings::set('rates_cache', json_encode($r['data']['rates']));
            Settings::set('rates_cached_at', (string) time());
            return (array) $r['data']['rates'];
        }
        $c = json_decode($cached, true);
        return is_array($c) ? $c : [];
    }

    // ── Payouts ──────────────────────────────────────────────────────────────

    public static function payoutEstimate(float $amount, string $currency, string $network): array
    {
        return self::request('GET', 'payout/estimate', ['amount' => round($amount, 2), 'currency' => $currency, 'network' => $network]);
    }

    public static function payoutCreate(float $amount, string $currency, string $network, string $address, string $idemKey): array
    {
        return self::request('POST', 'payout/create', [
            'amount'   => round($amount, 2),
            'currency' => $currency,
            'network'  => $network,
            'address'  => $address,
        ], self::withdrawalKey(), ['Idempotency-Key: ' . $idemKey]);
    }

    public static function payoutLookup(string $poid): array
    {
        return self::request('GET', 'payout/lookup', ['id' => $poid]);
    }

    // ── Webhook verification ─────────────────────────────────────────────────

    /** CryptoPayr signs the raw body with HMAC-SHA256 keyed by the account's API key. */
    public static function verifyWebhook(string $rawBody, string $signature): bool
    {
        $key = self::apiKey();
        if ($key === '' || $signature === '') return false;
        return hash_equals(hash_hmac('sha256', $rawBody, $key), trim($signature));
    }

    /** The URL CryptoPayr must POST payment events to. */
    public static function webhookUrl(): string
    {
        return abs_url('/webhook/cryptopayr');
    }

    /**
     * What CryptoPayr keeps per payment, in percent, for this site's payments:
     * the account's tier rate plus the add-ons its fee schedule charges on a
     * deposit fetched over the API (white label) that settles in USD
     * (conversion — this gateway only runs on converting accounts). An account
     * on the legacy schedule reports add-ons of 0, and an older API that sends
     * no `fee_addons` at all leaves the tier rate as it was.
     */
    public static function upstreamPercent(array $account, string $fallback = '2.0'): string
    {
        if (!isset($account['fee_percent']) || !is_numeric($account['fee_percent'])) return $fallback;
        $pct = (float) $account['fee_percent'];
        $add = is_array($account['fee_addons'] ?? null) ? $account['fee_addons'] : [];
        foreach (['white_label', 'conversion'] as $k) {
            if (isset($add[$k]) && is_numeric($add[$k]) && (float) $add[$k] > 0) $pct += (float) $add[$k];
        }
        return rtrim(rtrim(number_format($pct, 3, '.', ''), '0'), '.');
    }

    /** Refresh the cached upstream fee schedule + identity (install + cron). */
    public static function syncAccount(): array
    {
        $r = self::account();
        if ($r['ok']) {
            Settings::setMany([
                'upstream_fee_percent' => self::upstreamPercent((array) $r['data'], (string) Settings::get('upstream_fee_percent')),
                'upstream_fixed_fee'   => (string) ($r['data']['fixed_fee'] ?? Settings::get('upstream_fixed_fee')),
                'upstream_account_id'  => (string) ($r['data']['account_id'] ?? ''),
                'upstream_email'       => (string) ($r['data']['email'] ?? ''),
            ]);
        }
        return $r;
    }
}
