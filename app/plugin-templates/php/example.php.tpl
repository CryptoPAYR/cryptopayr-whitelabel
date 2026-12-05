<?php
/** Minimal {{BRAND}} integration: create a payment, redirect, handle the webhook. */
require __DIR__ . '/{{CLASS}}Client.php';

const API_KEY = 'wl_test_REPLACE_ME';   // your wl_test_ key while building, wl_live_ in production

$api = new {{CLASS}}Client(API_KEY);

if (($_GET['action'] ?? '') === 'webhook') {
    try {
        $event = {{CLASS}}Client::verifyWebhook((string) file_get_contents('php://input'), $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '', API_KEY);
    } catch (RuntimeException $e) {
        http_response_code(400);
        exit('bad signature');
    }
    if ($event['status'] === 'COMPLETED') {
        if ({{CLASS}}Client::isUnderpaid($event)) {
            // Paid short: only {{CLASS}}Client::amountPaid($event) arrived. Hold order
            // $event['order_id'] and collect the rest (or refund) before you ship.
        } else {
            // Mark order $event['order_id'] as paid. Check $event['amount'] / $event['currency'] match it first.
        }
    }
    exit('OK');
}

$payment = $api->createPayment([
    'amount'      => 49.00,
    'currency'    => 'USD',
    'order_id'    => 'ORDER-1042',
    'description' => 'Espresso machine',
    'success_url' => 'https://yourshop.example/thanks',
    'webhook_url' => 'https://yourshop.example/pay.php?action=webhook',
], 'ORDER-1042');

header('Location: ' . $payment['checkout_url']);
