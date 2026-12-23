# Changelog

All notable changes to `kemypay/kemypay-php` are listed here. The project follows [Semantic Versioning](https://semver.org).

## 0.1.1 — 2026-12-23

Documentation only, no code change in the library.

- README: what you can collect (crypto networks and cryptos first, then mobile money countries and operators), a
  section on the checkout example, a "Going live" checklist, webhooks sent without paying (`test-event`).
- Real screenshots in `docs/screenshots/` (excluded from the Composer package): the example shop (crypto, mobile money,
  phone, thank-you page) and the KemyPay hosted page (choice, crypto, mobile money).
- Checkout example: a cleaner page (product on the left, checkout on the right, stacked on phones); crypto amounts
  shown without useless zeros (`10 USDT` instead of `10.000000 USDT`).
- Test secret keys (`sk_test_…`) work from any IP address; the IP allowlist applies to live keys.

## 0.1.0 — 2026-12-23
First version.

- `KemyPayClient` for your server: secret key (`sk_test_` / `sk_live_`), publishable keys refused, https only.
- Payment sessions: `create`, `retrieve`, `cancel`, `list`.
- Crypto: `cryptoAssets->list`; `cryptoPayments->create`, `retrieve` (with transfers and history), `cancel`, `list`
  (cursor) and `iterate`.
- Mobile money: `mobileMoneyCollections->create`, `retrieve`, `list`; `mobileMoneyPaymentLinks->create`, `retrieve`,
  `disable`, `list`.
- Typed read-only objects, raw array always available (`toArray()`, `$object['field']`), `lastResponse()`.
- Typed exceptions with stable code, details, HTTP status and request id; keys masked in messages.
- Automatic retries of reads (network errors, timeouts, 5xx, 429) with a growing, capped wait; writes never retried.
- `Webhook::constructEvent()`: HMAC-SHA256 signature checked in constant time, 5-minute tolerance, typed events.
- `PublishableKey::check()`: refuses a secret key before it reaches a page or an app.
- PSR-18 / PSR-17: any HTTP client, or the built-in curl client.
- Checkout example in plain PHP with kemypay.js.
