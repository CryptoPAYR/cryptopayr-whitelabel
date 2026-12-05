# {{BRAND}} PHP client

Single file, no Composer: copy `{{CLASS}}Client.php` into your project.

```php
require '{{CLASS}}Client.php';
$api = new {{CLASS}}Client('wl_live_…');
$p = $api->createPayment(['amount' => 49, 'currency' => 'USD', 'order_id' => '1042']);
header('Location: ' . $p['checkout_url']);
```

Webhooks are signed: `X-Webhook-Signature` = HMAC-SHA256(raw body, your API key).
Use `{{CLASS}}Client::verifyWebhook()` before trusting one. See `example.php`.

A `COMPLETED` payment that was accepted short carries `"underpaid": true` and an `amount_paid` below `amount`. Check `{{CLASS}}Client::isUnderpaid($event)` and `{{CLASS}}Client::amountPaid($event)` before you ship.

API reference: {{BASE}}/docs
