# CryptoPayr White-Label Gateway

A self-hosted, fully branded crypto payment gateway that runs on **one CryptoPayr
account**. You install it on your own domain, your merchants sign up with you,
and everything they see — checkout, dashboard, API, emails — carries your brand.
CryptoPayr is never mentioned to your merchants or their customers.

```
your merchants ──► pay.yourbrand.com ──► one CryptoPayr account (sk_live_ + wk_live_)
```

- **Hosted checkout** on your domain: coin picker, QR, address, countdown, auto-confirm.
- **Merchant portal**: dashboard, payments, payouts, balance ledger with CSV export, API keys, webhooks.
- **Merchant API**: payments, payment links & donation pages, invoices, subscriptions, balance, account, payouts, coins and rates — with signed webhooks and `Idempotency-Key` support. Docs at `/docs`, plus a **Postman collection** (`/postman.json`) and an **OpenAPI 3.1** file (`/openapi.json`, `/openapi.yaml`) generated for your site: your name, your URL, only the modules you have switched on.
- **Admin panel**: merchants (fees per account, ban, balance adjustments), payments, payouts (with manual resolve), inbound/outbound webhook logs, system logs, branding, fees, SMTP, cron health.
- **Your margin**: a markup on top of CryptoPayr's fee per payment and per payout, kept in your CryptoPayr balance. The admin overview shows *upstream balance − what you owe merchants*.
- **Merchant tools** (each can be switched off in *Admin → Settings → Features*): **payment links** (`/l/…`, fixed or open amount), **donation pages** (`/donate/…`, suggested amounts + message), **invoices** with line items and a printable hosted page (`/i/…`), **subscriptions** (an invoice is raised and emailed every period), and a **point-of-sale** till (type an amount, the customer scans a QR).
- **Test mode**: every merchant gets a `wl_test_` key. Test payments get a checkout where you pick the outcome and fire the same webhooks as live — flagged `"test": true` and signed with the test key — without touching balances.
- **Shop plugins**: merchants download WooCommerce (classic + block checkout), WHMCS and PHP integrations **already branded with your name and pointed at your domain** from their dashboard. They only paste their API key.
- **Two-factor login** (authenticator app + one-time backup codes) for merchants and admins, optionally required for admins.
- **10 languages for buyers**: checkout, payment links, donation and invoice pages in English, Spanish, German, French, Portuguese, Italian, Dutch, Turkish, Russian and Chinese — picked from the browser automatically, switchable at the bottom of the page.
- **Update notifications** in the admin panel when a new version is out, and **custom CSS / HTML** slots for anything the themes don't cover.
- Plain **PHP 8 + MySQL**, Bootstrap 5 UI, no Composer, no build step.
- A polished fintech look out of the box: a marketing homepage, a sidebar dashboard, a two-step hosted checkout and branded emails, all in light and dark mode.
- **Switchable themes** in *Admin → Settings → Appearance*: 9 colour themes (Emerald, Ruby Red, Sapphire, Amethyst, Ocean, Amber, Sunset, Graphite, or your own colour) plus independent style options — typography, corners, cards, background, buttons, dashboard sidebar, website header, homepage hero, checkout layout and density. Changes preview live as you click; **Shuffle** rolls a random combination. The installer gives every new site its own random look, so no two installs look the same.

## Requirements

- PHP 8.0+ with `pdo_mysql`, `curl`, `openssl`, `json`, `mbstring` (and `fileinfo` for logo uploads)
- MySQL 5.7+ / MariaDB 10.3+
- Apache with `mod_rewrite` (an nginx snippet is below)
- HTTPS, reachable from the internet (CryptoPayr posts webhooks to it)
- A CryptoPayr account on the default **USD (convert)** settlement, with its
  `sk_live_…` API key and `wk_live_…` withdrawal key from *Dashboard → Developers*

## Install (5 minutes)

1. Upload the folder to your web root (e.g. `pay.yourbrand.com/`) or a sub-folder (`yourbrand.com/pay/`).
2. Create an empty MySQL database.
3. Open `https://pay.yourbrand.com/install.php` and follow the steps:
   requirements → database → website (title, URL, colour theme, random look on/off) → CryptoPayr keys
   (verified live) → your fees → SMTP (optional, with a test send) → admin account.
4. Add the cron line shown on the last page (every 1–5 minutes):
   ```
   */2 * * * * curl -fsS "https://pay.yourbrand.com/cron?key=YOUR_CRON_KEY" >/dev/null 2>&1
   ```
   or `*/2 * * * * php /path/to/cron.php`.
5. Delete `install.php`. Sign in, upload your logo under *Admin → Settings → Branding* and fine-tune the look under *Appearance*.

The installer writes `config.php` (database, keys, secrets) and `install.lock`.
Everything else — branding, fees, SMTP — is edited in the admin panel.

### nginx

```nginx
location / { try_files $uri /index.php?$args; }
location ~ /(app|views|uploads|tests)/ { deny all; }
location ~ /(config\.php|install\.lock|cron\.php)$ { deny all; }
location ~ \.php$ { fastcgi_pass unix:/run/php/php8.2-fpm.sock; include fastcgi_params; fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name; fastcgi_param HTTP_AUTHORIZATION $http_authorization; }
```

## Themes & looks

*Admin → Settings → Appearance* controls the whole look. Nothing is baked into
templates: the colour theme sets the brand/accent colours and a matching neutral
palette, and every style option is one attribute on `<html>` that
`assets/css/themes.css` reacts to.

| Option | Choices |
|---|---|
| Colour theme | Emerald · Ruby Red · Sapphire · Amethyst · Ocean · Amber · Sunset · Graphite · Custom colour |
| Typography | Grotesk · Geometric · Editorial (serif headings) · Technical (IBM Plex) · Friendly |
| Corners | Soft · Sharp · Round (pill buttons) |
| Cards | Outlined · Elevated · Flat · Glass |
| Background | Glow + grid · Aurora · Dots · Lines · Plain |
| Buttons | Solid · Gradient · Soft |
| Dashboard sidebar | Standard · Brand colour · Dark · Floating |
| Website header | Glass · Solid · Brand colour |
| Homepage hero | Split · Centered |
| Checkout | Card · Brand banner · Minimal |
| Density | Comfortable · Compact |

That is over a million combinations. The installer picks a random one (you can
untick it), and **Shuffle** on the Appearance tab rolls a new one with a live
preview before you save. Existing installs upgrading keep exactly the look they
had — a custom brand colour stays on *Custom colour*. Emails use the active
theme colour.

## How the money flows

| Step | What happens |
|---|---|
| Merchant creates a payment (portal or API) | A local `pay_…` row + one upstream CryptoPayr payment, with **your** `/webhook/cryptopayr` as its webhook URL. |
| Customer opens `/checkout/pay_…` | Picks a coin → the deposit address is minted via CryptoPayr and shown on **your** page. The page polls `/status`; “I have paid” triggers an on-chain re-scan. |
| Funds confirm | CryptoPayr posts a signed webhook. The signature is verified, the status is re-confirmed with a lookup, and the merchant is credited **once** (`credited` flag claimed atomically). Merchant webhook + email fire. The cron also reconciles open payments, so a lost webhook still settles. |
| Fees | `net = amount − CryptoPayr fee (cached from /account) − your markup`. The merchant sees one combined fee. |
| Payout | The merchant’s balance is reserved atomically (`balance >= amount`), your payout markup is withheld, and the remainder is sent through `payout/create` with the withdrawal key. The cron polls `payout/lookup`: COMPLETED settles the reserve, REJECTED returns it. A refused request (4xx) returns the money immediately; a timeout keeps it reserved until the cron or an admin resolves it — money is never released on a guess. |

Balances never go negative: every movement is a conditional `UPDATE … WHERE balance >= :n` plus a ledger row.

## Merchant API (summary)

Base URL `https://pay.yourbrand.com/api/v1`, header `Authorization: Bearer wl_live_…`.
The `wl_test_…` key works on `payment/create`, `lookup`, `cancel`, `payments` and `test-complete` only.
Full reference with examples at `/docs` on your installation.

| Endpoint | Key | Purpose |
|---|---|---|
| `POST /payment/create` | API | amount, currency, order_id, description, customer_email, success_url, cancel_url, webhook_url, metadata → `id`, `checkout_url` |
| `GET /payment/lookup?id=` | API | status, coin, amounts, fee, net |
| `POST /payment/cancel` | API | cancel an unpaid payment |
| `POST /payment/test-complete` | **test** | `{id, status}` — drive a `tpay_` test payment to COMPLETED / EXPIRED / CANCELLED / PENDING |
| `GET /payments` | API | list, filter by status / order_id |
| `GET /balance`, `GET /account` | API | USD balance; account + fee schedule |
| `GET /payout/estimate` | API | fee + receive estimate |
| `POST /payout/create` | **withdrawal** | amount, currency, network, address |
| `GET /payout/lookup?id=`, `GET /payouts` | API | payout status / list |
| `GET /links`, `GET /link/lookup?id=` | API | payment links + donation pages with url, uses, paid, volume |
| `POST /link/create` | API | title, amount (leave out = customer enters it), currency, kind `link`/`donation`, suggested, success_url |
| `POST /link/update` | API | `{id, …fields}`; `active: false` pauses it |
| `GET /invoices`, `GET /invoice/lookup?id=` | API | status draft/open/paid/void, hosted `url`, `payment_id`, items |
| `POST /invoice/create` | API | customer_email, customer_name, currency, due_date, notes, `items: [{description, quantity, unit_price}]`, `send` |
| `POST /invoice/send`, `POST /invoice/void` | API | open + email (`email: false` to skip the email); void |
| `GET /subscription/plans`, `POST /subscription/plan/create`, `POST /subscription/plan/update` | API | plans (name, amount, interval_unit, interval_count); archive with `active: false` |
| `GET /subscriptions`, `GET /subscription/lookup?id=` | API | status, plan, next_billing_at, last_invoice_id |
| `POST /subscription/create`, `POST /subscription/cancel` | API | plan_id, customer_email, start_date; cancel |
| `GET /methods`, `GET /rates` | none | coins & networks, USD rates |

Links, invoices and subscriptions endpoints answer 404 when that module is switched off. Creates accept
`Idempotency-Key`. `/openapi.json`, `/openapi.yaml` and `/postman.json` are built from one table in
`app/OpenApi.php` — add an endpoint there when you add a route (the smoke test fails otherwise).

Webhooks to merchants: JSON body, `X-Webhook-Signature` = HMAC-SHA256(raw body, merchant API key),
events `payment.completed|expired|cancelled`, `payout.completed|rejected`; retried with backoff for 24h.
Test webhooks carry `"test": true` and `X-Webhook-Test: 1` and are signed with the **test** key.

## Files

```
index.php            front controller (all routes)
install.php          web installer (locks itself)
cron.php             shell cron entry point
config.php           written by the installer — DB, CryptoPayr keys, secrets
app/                 classes: Db, Settings, CryptoPayr (API client), Payment, Payout, Wallet, User, Auth,
                     Mailer (SMTP), WebhookOut, Cron, RateLimit, View, Router, Theme, TwoFactor,
                     TestPayment, PaymentLink, Invoice, Subscription, Lang, Updater, PluginBuilder, OpenApi,
                     Migrate + controllers/
app/lang/            buyer-facing strings, one file per language (en.php is the source)
app/plugin-templates/ WooCommerce / WHMCS / PHP templates, branded per site on download
views/               Bootstrap 5 templates (layouts: public, auth, portal, admin, checkout)
assets/              app.css, app.js, checkout.js
uploads/             logo / favicon (served through /brand/{file}, never directly)
tests/smoke.php      end-to-end test against SQLite with a mocked CryptoPayr (php tests/smoke.php)
```

## Updating

Upload the new files over the old ones (keep `config.php`, `install.lock` and `uploads/`). The first
request after that upgrades the database by itself — new tables and columns are added, nothing is
removed — and your settings, look and data stay as they were. The admin panel tells you when a new
version is out (once a day, from the cron; switch it off under *Settings → Features*).

**Upgrading to 1.2.1 on nginx:** replace the deny line from the old snippet with the new one below
(it now also covers `tests/` and works in a sub-folder). Logos are now served from `/brand/…`; old
saved logo paths are picked up automatically.

## Changes

**1.2.2** — merchant webhooks can no longer be pointed at your own server or at
ports other than 80/443 (closes a way to reach the hosting control panel from the app).

**1.2.1** — logos/favicons load again on Apache and nginx; 2FA works on MySQL; late deposits and
accepted underpayments are credited correctly; payout retries can't send twice; subscriptions keep
their billing day; payment limits compare USD for every currency; webhook, login and link hardening.

**1.2.0** — two-factor login, test mode, payment links & donations, invoices, subscriptions, POS,
10 checkout languages, branded shop plugins, update notices, custom CSS/HTML, links/invoices/
subscriptions API with OpenAPI + Postman files.

## Notes

- Turn on two-factor for your own admin account first, then tick *Require two-factor for admins* under *Settings → Features*. If you lose your phone, use a backup code; another admin can reset it from the merchant page.
- Custom CSS/HTML is added to every page, including the checkout. Only paste code you trust.
- Keys live only in `config.php`. To rotate, edit the file; a process env var `WL_CP_API_KEY` etc. overrides it.
- **Every coin is available.** The checkout offers every coin and network in CryptoPayr's live catalogue (with its logo — icons ship in `assets/coins/`), and the homepage lists them all. Payout coins come from the same catalogue's `payout` flag, so the payout form offers every coin CryptoPayr can send and picks up new ones automatically. Today that is everything except USDT, which the converting account can't send yet; customers can still **pay** in USDT, and merchants see a note in the payout form.
- Behind Cloudflare / a proxy, set `TRUST_PROXY` in `config.php` (or tick it in the installer) so rate limits and logs see real client IPs. The forwarded IP is only believed when the request really comes from Cloudflare, or from a proxy on the same machine / private network — so nobody can fake their IP by sending the header themselves.
- Payment windows are 60 minutes (CryptoPayr’s invoice lifetime). A deposit that confirms later is still credited: the cron keeps checking expired payments that were shown an address for 7 days.
- Setting up `config.php` by hand instead of running the installer? Register on the site, then make yourself admin with `UPDATE users SET role = 'admin' WHERE email = 'you@example.com';`.
- Run the tests with `php tests/smoke.php` (SQLite, nothing to set up). To run them against MySQL/MariaDB, point `WL_SMOKE_DSN` / `WL_SMOKE_USER` / `WL_SMOKE_PASS` at an **empty** test database — it is wiped first.
