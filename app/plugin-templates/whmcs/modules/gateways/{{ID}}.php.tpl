<?php
/**
 * {{BRAND}} — WHMCS payment gateway (crypto).
 * Creates a payment for the invoice and links the client to the hosted
 * checkout; callback/{{ID}}.php applies the payment from the signed webhook.
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

function {{ID}}_MetaData()
{
    return ['DisplayName' => '{{BRAND_PHP}}', 'APIVersion' => '1.1'];
}

function {{ID}}_config()
{
    return [
        'FriendlyName' => ['Type' => 'System', 'Value' => '{{BRAND_PHP}} (cryptocurrency)'],
        'apiKey' => [
            'FriendlyName' => 'API key',
            'Type'         => 'password',
            'Size'         => '70',
            'Description'  => 'Your wl_live_ key (or wl_test_ to try it) from {{BASE}}/portal/developers',
        ],
    ];
}

function {{ID}}_link($params)
{
    $apiKey = trim((string) $params['apiKey']);
    if ($apiKey === '') {
        return '<div class="alert alert-warning">Crypto payments are not configured.</div>';
    }
    $systemUrl = rtrim((string) $params['systemurl'], '/');
    $payload = [
        'amount'         => (float) $params['amount'],
        'currency'       => (string) $params['currency'],
        'order_id'       => (string) $params['invoiceid'],
        'description'    => (string) $params['description'],
        'customer_email' => (string) ($params['clientdetails']['email'] ?? ''),
        'metadata'       => (string) $params['invoiceid'],
        'success_url'    => (string) $params['returnurl'],
        'cancel_url'     => (string) $params['returnurl'],
        'webhook_url'    => $systemUrl . '/modules/gateways/callback/{{ID}}.php',
    ];
    $ch = curl_init('{{BASE}}/api/v1/payment/create');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
            'Accept: application/json',
            // One payment per invoice + amount + hour, so reloading the invoice page doesn't mint new ones.
            'Idempotency-Key: whmcs-' . $params['invoiceid'] . '-' . number_format((float) $params['amount'], 2, '.', '') . '-' . gmdate('YmdH'),
        ],
    ]);
    $res = json_decode((string) curl_exec($ch), true);
    curl_close($ch);
    if (empty($res['data']['checkout_url'])) {
        $err = !empty($res['error']) ? $res['error'] : 'The crypto checkout is unavailable right now.';
        return '<div class="alert alert-danger">' . htmlspecialchars($err, ENT_QUOTES) . '</div>';
    }
    return '<a class="btn btn-primary" href="' . htmlspecialchars($res['data']['checkout_url'], ENT_QUOTES) . '">' . htmlspecialchars((string) $params['langpaynow'], ENT_QUOTES) . '</a>';
}
