<?php
/**
 * {{BRAND}} PHP client — zero dependencies (cURL + JSON).
 *
 *   $api = new {{CLASS}}Client('wl_live_…');           // or wl_test_… while building
 *   $p = $api->createPayment(['amount' => 49, 'currency' => 'USD', 'order_id' => '1042']);
 *   header('Location: ' . $p['checkout_url']);
 *
 *   // webhook endpoint
 *   $event = {{CLASS}}Client::verifyWebhook(file_get_contents('php://input'), $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '', 'wl_live_…');
 */

class {{CLASS}}Client
{
    public const BASE = '{{BASE}}';

    private string $key;
    private ?string $withdrawalKey;

    public function __construct(string $apiKey, ?string $withdrawalKey = null)
    {
        $this->key = $apiKey;
        $this->withdrawalKey = $withdrawalKey;
    }

    public function createPayment(array $params, ?string $idempotencyKey = null): array
    {
        return $this->call('POST', 'payment/create', $params, $idempotencyKey);
    }

    public function getPayment(string $id): array
    {
        return $this->call('GET', 'payment/lookup', ['id' => $id]);
    }

    public function cancelPayment(string $id): array
    {
        return $this->call('POST', 'payment/cancel', ['id' => $id]);
    }

    public function listPayments(array $filters = []): array
    {
        return $this->call('GET', 'payments', $filters);
    }

    /** Test keys only: drive a test payment to COMPLETED / EXPIRED / CANCELLED / PENDING. */
    public function testComplete(string $id, string $status = 'COMPLETED'): array
    {
        return $this->call('POST', 'payment/test-complete', ['id' => $id, 'status' => $status]);
    }

    public function balance(): array
    {
        return $this->call('GET', 'balance');
    }

    public function payoutEstimate(float $amount, string $currency, string $network = ''): array
    {
        return $this->call('GET', 'payout/estimate', ['amount' => $amount, 'currency' => $currency, 'network' => $network]);
    }

    /** Needs the withdrawal key (wl_wk_…). */
    public function createPayout(array $params, ?string $idempotencyKey = null): array
    {
        if (!$this->withdrawalKey) throw new RuntimeException('Pass your wl_wk_ withdrawal key to the constructor to send payouts.');
        return $this->call('POST', 'payout/create', $params, $idempotencyKey, $this->withdrawalKey);
    }

    /**
     * Verify and decode a webhook. Returns the event array, or throws.
     * Always verify before trusting a webhook: the signature is
     * HMAC-SHA256(raw body, your API key) in the X-Webhook-Signature header.
     */
    public static function verifyWebhook(string $rawBody, string $signature, string $apiKey): array
    {
        if ($signature === '' || !hash_equals(hash_hmac('sha256', $rawBody, $apiKey), $signature)) {
            throw new RuntimeException('Invalid webhook signature');
        }
        $event = json_decode($rawBody, true);
        if (!is_array($event)) throw new RuntimeException('Invalid webhook body');
        return $event;
    }

    /** True when a COMPLETED payment was accepted short (under the underpayment tolerance). */
    public static function isUnderpaid(array $event): bool
    {
        return filter_var($event['underpaid'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /** What the customer actually paid, in the order currency. Falls back to `amount`. */
    public static function amountPaid(array $event): float
    {
        return isset($event['amount_paid']) ? (float) $event['amount_paid'] : (float) ($event['amount'] ?? 0);
    }

    private function call(string $method, string $path, array $params = [], ?string $idem = null, ?string $key = null): array
    {
        $url = self::BASE . '/api/v1/' . $path;
        if ($method === 'GET' && $params) $url .= '?' . http_build_query($params);
        $headers = ['Authorization: Bearer ' . ($key ?? $this->key), 'Accept: application/json', 'Content-Type: application/json'];
        if ($idem !== null) $headers[] = 'Idempotency-Key: ' . $idem;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($method !== 'GET') curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($params));
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) throw new RuntimeException('Request failed: ' . $err);
        $res = json_decode((string) $raw, true);
        if (!is_array($res)) throw new RuntimeException('Unexpected response');
        if (($res['status'] ?? '') !== 'success') throw new RuntimeException((string) ($res['error'] ?? 'Request failed'));
        return (array) ($res['data'] ?? []);
    }
}
