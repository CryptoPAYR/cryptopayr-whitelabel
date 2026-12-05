{{BRAND}} for WHMCS
===================

1. Upload the "modules" folder into your WHMCS root (it merges with the existing one).
2. WHMCS admin → Setup → Payments → Payment Gateways → All Payment Gateways → {{BRAND}}.
3. Paste your API key from {{BASE}}/portal/developers and save.

Clients see a "Pay now" button on unpaid invoices. The invoice is marked paid
automatically when the crypto payment confirms (signed webhook to
modules/gateways/callback/{{ID}}.php — no setting to copy).

Currencies: invoices are charged in the client's own currency (NGN, EUR,
GBP, ...), and the customer pays the crypto equivalent. If you set "Convert To
For Processing" on the gateway, the payment is made in that currency and
converted back when it is recorded, so the invoice is still paid in full.

Tip: set up with your wl_test_ key first; test payments let you choose the
outcome and apply to the invoice exactly like a real payment.
