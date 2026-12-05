<?php
/**
 * {{BRAND}} — WHMCS webhook. Verifies X-Webhook-Signature (HMAC-SHA256 of the
 * body with your API key) and applies a COMPLETED payment to the invoice.
 *
 * The payment is in the invoice's currency, or in the gateway's "Convert To
 * For Processing" currency. The second case is converted back to the
 * invoice's currency before it is recorded, so the invoice is paid in full.
 */

require_once __DIR__ . '/../../../init.php';
require_once __DIR__ . '/../../../includes/gatewayfunctions.php';
require_once __DIR__ . '/../../../includes/invoicefunctions.php';

use WHMCS\Database\Capsule;

$gatewayModuleName = basename(__FILE__, '.php');
$gatewayParams = getGatewayVariables($gatewayModuleName);
if (!$gatewayParams['type']) {
    die('Module Not Activated');
}

$raw = (string) file_get_contents('php://input');
$sig = (string) ($_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '');
$key = trim((string) $gatewayParams['apiKey']);
if ($sig === '' || $key === '' || !hash_equals(hash_hmac('sha256', $raw, $key), $sig)) {
    http_response_code(400);
    die('bad signature');
}

$event = json_decode($raw, true);
if (!is_array($event) || strtoupper((string) ($event['status'] ?? '')) !== 'COMPLETED') {
    logTransaction($gatewayParams['name'], is_array($event) ? $event : ['raw' => substr($raw, 0, 500)], 'Info: ' . (string) ($event['status'] ?? 'unknown'));
    http_response_code(200);
    echo 'OK';
    exit;
}

$invoiceId = checkCbInvoiceID((int) ($event['metadata'] ?? 0), $gatewayParams['name']);
$transId = (string) ($event['id'] ?? '');
checkCbTransID($transId);

$currency = strtoupper((string) ($event['currency'] ?? ''));
$amount   = round((float) ($event['amount'] ?? 0), 2);
// What the customer actually paid. On a payment accepted short that is below
// the order total, so the invoice stays open with the balance due.
$paid = isset($event['amount_paid']) && is_numeric($event['amount_paid']) ? (float) $event['amount_paid'] : $amount;
$paid = round(min($paid, $amount), 2);

// The invoice's currency is the client's currency.
$invoice = localAPI('GetInvoice', ['invoiceid' => $invoiceId]);
$client  = (is_array($invoice) && !empty($invoice['userid']))
    ? localAPI('GetClientsDetails', ['clientid' => (int) $invoice['userid'], 'stats' => false])
    : [];
$clientCode  = strtoupper((string) ($client['currency_code'] ?? ($client['client']['currency_code'] ?? '')));
$clientCurId = (int) ($client['currency'] ?? ($client['client']['currency'] ?? 0));
if ($clientCode === '') {
    // Try again later: the webhook is re-sent.
    http_response_code(503);
    logTransaction($gatewayParams['name'], $event, 'Could not read the invoice currency, not recorded yet');
    die('retry');
}

$convertTo = !empty($gatewayParams['convertto']) ? (int) $gatewayParams['convertto'] : 0;
$convertCode = '';
if ($convertTo > 0) {
    try {
        $convertCode = strtoupper((string) Capsule::table('tblcurrencies')->where('id', $convertTo)->value('code'));
    } catch (\Exception $e) {
        $convertCode = '';
    }
}

if ($currency === $clientCode) {
    // Same currency: record as is.
} elseif ($convertCode !== '' && $currency === $convertCode && $clientCurId > 0) {
    // Paid in the "Convert To For Processing" currency: back to the invoice's.
    $amount = round((float) convertCurrency($amount, $convertTo, $clientCurId), 2);
    $paid   = round((float) convertCurrency($paid, $convertTo, $clientCurId), 2);
} else {
    logTransaction($gatewayParams['name'], $event + [
        'note' => 'Paid in ' . $currency . ' but the invoice is in ' . $clientCode . '. Not recorded: check the payment in your dashboard and add it to the invoice by hand.',
    ], 'Currency mismatch');
    http_response_code(200);
    echo 'OK';
    exit;
}

if ($paid <= 0) {
    logTransaction($gatewayParams['name'], $event, 'Amount unknown, not recorded');
    http_response_code(200);
    echo 'OK';
    exit;
}

addInvoicePayment($invoiceId, $transId, $paid, 0, $gatewayModuleName);
if ($paid < $amount) {
    logTransaction($gatewayParams['name'], $event + [
        'note' => 'Paid short. Received ' . number_format($paid, 2, '.', '') . ' of ' . number_format($amount, 2, '.', '') . ' ' . $clientCode
            . ' (' . $transId . '). Recorded as a part payment, the rest is still due on the invoice.',
    ], 'Paid short');
} else {
    logTransaction($gatewayParams['name'], $event, 'Success');
}
http_response_code(200);
echo 'OK';
