=== {{BRAND}} for WooCommerce ===
Tags: crypto, bitcoin, payments, usdt, ethereum
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: {{VERSION}}
License: GPLv2 or later

Accept Bitcoin, Ethereum, USDT and many more cryptocurrencies with {{BRAND}}.

== Installation ==

1. Plugins → Add New → Upload Plugin, choose this zip, Activate.
2. WooCommerce → Settings → Payments → {{BRAND}}.
3. Paste your API key from {{BASE}}/portal/developers and save.

Use your wl_test_ key first: test payments open a checkout where you choose the
outcome, and the order updates exactly as it would for a real payment.

== How it works ==

The buyer is sent to the secure hosted checkout on {{BASE}}, picks a coin and
pays. When the payment confirms, {{BRAND}} calls your store's webhook
(signed with your API key) and the order is marked paid. No setting to copy:
the webhook URL is sent with every payment automatically.
