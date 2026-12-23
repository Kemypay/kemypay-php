# KemyPay PHP

**Get paid in crypto by customers anywhere in the world, and by mobile money where that is how they pay. From your PHP
server, in a few lines, with typed objects and verified webhooks.**

`kemypay/kemypay-php` is the official PHP library of the [KemyPay](https://kemypay.com) API, for your server. It
creates payments with your **secret key** and verifies the webhooks KemyPay sends you. In the browser, use
[kemypay.js](https://docs.kemypay.com/guides/kemypay-js) with your publishable key.

- **Crypto, worldwide**: stablecoins (USDT, USDC) and major coins on the networks your customers already use. You get
  the deposit address, the exact amount to send and a hosted page.
- **Mobile money**, in the countries where people pay from their phone: the customer approves on their phone.
- **Payment sessions**: one payment, crypto and mobile money, on your own page (kemypay.js) or on the KemyPay hosted
  page, in 38 languages.
- **Typed**: read-only objects with every field documented, PHPStan level max, plus the raw array.
- **Safe by default**: amounts are strings (floats are refused), reads are retried for you, writes are never sent twice,
  your keys never appear in an exception message.
- **Light**: PHP 8.1+, PSR-18 / PSR-17. Bring your own HTTP client (Guzzle, Symfony HttpClient…) or use the built-in
  curl client.

```php
$kemypay = new KemyPay\KemyPayClient(getenv('KEMYPAY_SECRET_KEY'));

// One payment, crypto (worldwide) and mobile money: send the customer to the hosted page
$session = $kemypay->paymentSessions->create([
    'amount'    => '49.00',          // always a string
    'currency'  => 'USD',
    'reference' => 'order-1042',     // idempotent: a retry never creates a second payment
]);
header('Location: ' . $session->url);
```

> **See it running first:** the [checkout example](#the-checkout-example) (payment session on the server, kemypay.js in
> the page, verified webhooks) runs on your machine in 5 minutes.
>
> **Full documentation:** [docs.kemypay.com](https://docs.kemypay.com).

<p align="center"><img src="docs/screenshots/hosted-page-choice.png" alt="KemyPay hosted page: the customer chooses crypto or mobile money" width="720"></p>
<p align="center"><sub>One payment session, two ways to pay: crypto from anywhere, or mobile money. Hosted by KemyPay, in 38 languages.</sub></p>

---

## Contents

- [What you can collect](#what-you-can-collect)
- [Requirements](#requirements)
- [Install](#install)
- [Quick start](#quick-start)
  - [Payment sessions (crypto and mobile money)](#1-payment-sessions-crypto-and-mobile-money)
  - [Crypto payments](#2-crypto-payments)
  - [Mobile money](#3-mobile-money)
- [The checkout example](#the-checkout-example)
- [Webhooks](#webhooks)
- [Errors](#errors)
- [Retries and idempotency](#retries-and-idempotency)
- [Objects and raw data](#objects-and-raw-data)
- [Lists and pagination](#lists-and-pagination)
- [Configuration](#configuration)
- [Your own HTTP client](#your-own-http-client)
- [Test mode](#test-mode)
- [Going live](#going-live)
- [Security](#security)
- [API coverage](#api-coverage)
- [Development](#development)
- [Support](#support)

## What you can collect

You price in **your** currency (USD by default, EUR or another one), and the customer pays the way they already pay.

### Crypto, from customers anywhere in the world

Stablecoins and major coins, on the networks people already use. KemyPay converts your price, gives the exact amount
to send (network fee included), the address and a QR code, watches the network and tells you when the money is in.

| Network | Cryptos |
|---|---|
| Tron | USDT, TRX |
| Ethereum | USDC, ETH, USDT |
| Base | USDC, ETH |
| Arbitrum | USDC, ETH, USDT |
| Optimism | USDC, ETH, USDT |
| BNB Chain | BNB, USDT, USDC |
| Polygon | USDC, POL, USDT |
| Solana | USDC, SOL, USDT |
| TON | TON, USDT |
| Bitcoin, Litecoin, Dogecoin | BTC, LTC, DOGE |

This is the catalog: pairs are opened one by one. The pairs open for your key right now come from
`$kemypay->cryptoAssets->list()` (and, inside a session, from kemypay.js): never hard-code them. Crypto is offered for
amounts worth at least 1 USD, in any currency with a daily exchange rate. Details:
[Crypto payments](https://docs.kemypay.com/guides/crypto/overview).

### Mobile money, where that is how people pay

The customer types their phone number and approves the payment on their phone. **12 countries, 24 operators**:

| Country | Operators | Currency |
|---|---|---|
| Benin | MTN, Moov | XOF |
| Cameroon | MTN, Orange | XAF |
| Congo - Brazzaville | MTN, Airtel | XAF |
| Congo - Kinshasa | Vodacom M-Pesa, Orange, Airtel | CDF, USD |
| Côte d'Ivoire | MTN, Orange | XOF |
| Gabon | Airtel, Moov | XAF |
| Kenya | M-Pesa (Safaricom) | KES |
| Rwanda | MTN, Airtel | RWF |
| Senegal | Orange, Free | XOF |
| Sierra Leone | Orange | SLE |
| Uganda | MTN, Airtel | UGX |
| Zambia | MTN, Airtel, Zamtel | ZMW |

Operators open, close and change their limits: the live list, with limits and decimals per operator, is in
[Supported countries](https://docs.kemypay.com/supported-countries/mobile-money) and
`GET /v1/mobile-money/countries`.

## Requirements

- PHP 8.1 or newer, with `ext-json`.
- `ext-curl` for the built-in HTTP client, or any PSR-18 client.
- A KemyPay business account. Test mode works right away; live payments need a business verified by our team.

## Install

```bash
composer require kemypay/kemypay-php
```

Get your keys in **Developers → API keys** of your KemyPay space. Every key comes as a pair:

| Key | Where | Used by |
|---|---|---|
| `sk_test_…` / `sk_live_…` | **Your server only** | this library |
| `pk_test_…` / `pk_live_…` | Web page, mobile app | kemypay.js and the mobile SDKs |

Test keys (`sk_test_…`) work from any IP address, your laptop included. With the IP allowlist turned on, your live
secret key works only from the public IP addresses of your servers. Keep it in an environment variable or a secrets
vault, never in your code.

## Quick start

```php
use KemyPay\KemyPayClient;

$kemypay = new KemyPayClient(getenv('KEMYPAY_SECRET_KEY')); // sk_test_… → test mode, sk_live_… → live
```

Create the client once and reuse it.

### 1. Payment sessions (crypto and mobile money)

A payment session fixes the amount, the currency and your reference, then lets the customer pay **by crypto or mobile
money**, for 15 minutes. By default it offers both; send `methods` to offer only one.

```php
$session = $kemypay->paymentSessions->create([
    'amount'      => '49.00',                 // a string in the unit of the currency, never a number
    'currency'    => 'USD',
    'reference'   => 'order-1042',            // your order id: makes the call idempotent
    'description' => 'Acme Pro, 1 year',      // shown to the customer
    'return_url'  => 'https://acmeshop.example/orders/1042/thanks',
    'cancel_url'  => 'https://acmeshop.example/cart',
    'metadata'    => ['order_id' => '1042'],  // returned in the API and the webhooks, never shown
    // 'methods'  => ['crypto'],              // leave out for crypto AND mobile money
]);

$session->id;            // "6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10"
$session->methods;       // ["crypto", "mobile_money"]
$session->expiresAt;     // "2026-12-22T10:20:00+00:00"
```

Then either:

- **Hosted page** (nothing to build): `header('Location: ' . $session->url);`. Add `&lang=fr` for another language.
- **Your own page**: send **only** `$session->clientSecret` to the page, and let
  [kemypay.js](https://docs.kemypay.com/guides/kemypay-js) show crypto (address, exact amount, QR code) and mobile
  money with your publishable key.

```php
// Safety net next to the webhook: read the session with your secret key, never trust the browser alone
$session = $kemypay->paymentSessions->retrieve($sessionId);
if ($session->isCompleted() && $session->payment?->isFullyPaid()) {
    // deliver the order (once)
}

$kemypay->paymentSessions->cancel($sessionId); // only an open session
```

`payment->method` is `crypto` or `mobile_money`. For crypto, `payment->cryptoStatus` is `paid` or `paid_over` when
the full amount arrived; `wrong_amount` (less than asked) and `paid_late` also complete the session, and
`isFullyPaid()` returns `false` for them: decide yourself what to deliver.

Crypto is offered for amounts of at least 1 USD, in currencies with a daily exchange rate. Guide:
[Accept a payment](https://docs.kemypay.com/guides/checkout/accept-a-payment).

### 2. Crypto payments

Direct crypto payments, without a session: you choose the crypto and the network, you get the address and the exact
amount.

```php
// The pairs open for your key right now: the only source of truth
foreach ($kemypay->cryptoAssets->list() as $asset) {
    echo $asset->pair(), ' ', $asset->name, ' (', $asset->decimals, ' decimals)', PHP_EOL; // USDT:TRON Tether USD (TRC-20) (6 decimals)
}

$payment = $kemypay->cryptoPayments->create([
    'amount'                      => '25.00',   // in the crypto, as a string: never wei / sun / satoshi
    'currency'                    => 'USDT',
    'network'                     => 'TRON',
    'order_id'                    => 'order-2026-12-20-0001', // idempotent, used forever
    'expires_in_minutes'          => 30,        // an integer, 5 to 1440
    'underpaid_tolerance_percent' => '0.5',     // a string, "0" to "5"
]);

$payment->address;      // where the customer sends the money
$payment->amountToPay;  // "26.000000" = amount + network fee (paid by the customer)
$payment->memo;         // TON only: ALWAYS show it, a transfer without it cannot be matched
$payment->checkoutUrl;  // or send the customer to the hosted page

$payment = $kemypay->cryptoPayments->retrieve($payment->id); // with ->transfers and ->history
$payment->isPaid();     // true for "paid" and "paid_over"

$kemypay->cryptoPayments->cancel($payment->id); // only while nothing was received
```

Guide: [Create a crypto payment](https://docs.kemypay.com/guides/crypto/create-payment) and
[statuses](https://docs.kemypay.com/guides/crypto/statuses).

### 3. Mobile money

```php
// Ask the customer to pay from their phone; the result arrives by webhook
$collection = $kemypay->mobileMoneyCollections->create([
    'service'      => '019a8f2e-4c1b-7d3a-9e55-2b6f0c1d8a47', // your service code
    'amount'       => '1000',                                  // a string; respect the operator decimals
    'currency'     => 'XAF',
    'phone_number' => '237670000789',                          // with the country code
    'reference'    => 'order-2026-10-29-0001',                 // the same request again returns the same payment
]);
$collection->status;     // "processing" (or "pending")

$collection = $kemypay->mobileMoneyCollections->retrieve($collection->code);
$collection->netAmount;  // credited to the balance of the service once completed

// A payment page to share (WhatsApp, SMS, email): fixed amount, paid once, valid 24 hours
$link = $kemypay->mobileMoneyPaymentLinks->create([
    'service'     => '019a8f2e-4c1b-7d3a-9e55-2b6f0c1d8a47',
    'amount'      => '5000',
    'currency'    => 'XAF',
    'description' => 'Order 1042: 2 pairs of shoes',
]);
echo $link->url;

$kemypay->mobileMoneyPaymentLinks->disable($link->code);
```

Guides: [Collections](https://docs.kemypay.com/guides/collections),
[Payment links](https://docs.kemypay.com/guides/payment-links).

## The checkout example

[`examples/checkout`](examples/checkout) is a complete one-product shop, **Acme Shop**, in plain PHP: no framework, no
database. It runs in test mode with PHP's built-in web server.

**What it does**

1. `server.php` sets the price **on the server** (`9.00 USD`, or `5000 XAF` as a second example) and creates a payment
   session with your secret key.
2. The page gets only the session's `client_secret` and your publishable key, and lets the customer pay with
   [kemypay.js](https://docs.kemypay.com/guides/kemypay-js): **crypto first** (network, exact amount, address, QR code,
   live status), or **mobile money** (country, operator, phone number, approval on the phone). Or it sends the customer
   to the KemyPay hosted page.
3. The signed `payment_session.completed` webhook marks the order paid, **once**. The thank-you page asks the server,
   never the browser.

**Run it**

```bash
composer install
cd examples/checkout
cp .env.example .env          # paste sk_test_…, pk_test_… and (step 4 of its README) whsec_…
php -S localhost:4242 server.php
```

Open [http://localhost:4242](http://localhost:4242), click **Pay now**, then **Show the payment address**. Step by
step, with test phone numbers and webhooks through a tunnel: [examples/checkout/README.md](examples/checkout/README.md).

**Your page, built with kemypay.js** (desktop and phone):

<p align="center"><img src="docs/screenshots/example-crypto.png" alt="Acme Shop example: USDT on Tron, exact amount, address and QR code" width="720"></p>
<p align="center"><sub>Crypto: the customer picks a network and a crypto, and gets the exact amount, the address and a QR code. The page follows the payment by itself.</sub></p>

<p align="center"><img src="docs/screenshots/example-crypto-mobile.png" alt="The same crypto step on a phone" width="300"></p>
<p align="center"><sub>The same step on a phone (390 px).</sub></p>

<p align="center"><img src="docs/screenshots/example-mobile-money.png" alt="Acme Shop example: mobile money with country, operator and phone number" width="720"></p>
<p align="center"><sub>Mobile money, here in XAF: country, operator, phone number. The customer approves on their phone.</sub></p>

<p align="center"><img src="docs/screenshots/example-thanks.png" alt="Thank-you page: the order is paid" width="720"></p>
<p align="center"><sub>The thank-you page: the order is confirmed by your server (webhook, and the API as a safety net), never by the browser.</sub></p>

**Or the KemyPay hosted page** (`header('Location: ' . $session->url)`), with nothing to build:

<p align="center"><img src="docs/screenshots/hosted-page-crypto.png" alt="Hosted page, crypto step: USDT on Tron, QR code and countdown" width="720"></p>
<p align="center"><sub>Crypto on the hosted page: exact amount, address, QR code, countdown and live status.</sub></p>

<p align="center"><img src="docs/screenshots/hosted-page-mobile-money.png" alt="Hosted page, mobile money step: choose your country" width="720"></p>
<p align="center"><sub>Mobile money on the hosted page: the customer picks their country and operator, then approves on their phone.</sub></p>

<sub>Screenshots taken in test mode. The example screenshots use a local stand-in for the API; the address shown is not a real one.</sub>

## Webhooks

KemyPay `POST`s a signed event when a payment moves: `payment_session.*`, `crypto.payment.*`,
`mobile_money.collection.*`. One line verifies the signature (HMAC-SHA256, constant-time comparison) and the age of
the delivery (5 minutes), then gives you a typed event:

```php
use KemyPay\Exception\SignatureVerificationException;
use KemyPay\Exception\UnexpectedValueException;
use KemyPay\Webhook;

$payload = file_get_contents('php://input'); // the RAW body: never a re-encoded JSON

try {
    $event = Webhook::constructEvent($payload, $_SERVER['HTTP_X_KEMYPAY_SIGNATURE'] ?? null, getenv('KEMYPAY_WEBHOOK_SECRET'));
} catch (SignatureVerificationException | UnexpectedValueException $e) {
    http_response_code(400); // wrong secret, changed body, or replayed delivery
    exit;
}

http_response_code(200); // answer 2xx fast, then do the slow work
if (alreadyProcessed($event->id)) { // the same event id on every retry: process each event once
    exit;
}

switch ($event->type) {
    case 'payment_session.completed':
        $session = $event->paymentSession();
        // $session->reference, $session->metadata, $session->payment->method …
        break;
    case 'crypto.payment.paid':
    case 'crypto.payment.paid_over':
        $payment = $event->cryptoPayment();
        // $payment->orderId, $payment->amountReceived, $event->data['object_version'] …
        break;
    case 'mobile_money.collection.completed':
        $collection = $event->mobileMoneyCollection();
        break;
}
```

- **Check `$event->isLive()`** before delivering a real order: never deliver on a `test` event.
- The secret is the signing secret of the endpoint (**Developers → Webhooks**), or the `webhook_secret` of your mobile
  money service for its own webhooks.
- In a framework, read the raw body from the request object (`$request->getContent()` in Symfony and Laravel).
- In your tests, `Webhook::generateTestHeader($payload, $secret)` builds a valid header.

Guides: [Webhooks](https://docs.kemypay.com/guides/webhooks), [Crypto webhooks](https://docs.kemypay.com/guides/crypto/webhooks).

## Errors

Every failed call throws a `KemyPay\Exception\ApiException` with a **stable code** (match on it, never on the message):

```php
use KemyPay\Exception\ApiConnectionException;
use KemyPay\Exception\ApiException;
use KemyPay\Exception\IdempotencyException;
use KemyPay\Exception\InvalidRequestException;
use KemyPay\Exception\RateLimitException;

try {
    $session = $kemypay->paymentSessions->create($params);
} catch (IdempotencyException $e) {
    // this reference was already used with a different body: $e->getDetails()['payment_session']
} catch (InvalidRequestException $e) {
    // VALIDATION_ERROR: field => message, ready for your form
    $errors = $e->getFieldErrors();
} catch (RateLimitException $e) {
    sleep($e->getRetryAfter() ?? 5);
} catch (ApiConnectionException $e) {
    // no answer: send the same request again, with the same reference
} catch (ApiException $e) {
    error_log(sprintf('%s (HTTP %d, request %s): %s', $e->getErrorCode(), $e->getHttpStatus(), $e->getRequestId(), $e->getMessage()));
}
```

| Exception | HTTP | Typical codes | What to do |
|---|---|---|---|
| `AuthenticationException` | 401 | `AUTHENTICATION_REQUIRED`, `AUTHENTICATION_FAILED`, `PUBLISHABLE_KEY_NOT_ALLOWED` | Check the key and its mode (test or live) |
| `PermissionException` | 403 | `IP_NOT_ALLOWED`, `BUSINESS_ACCOUNT_REQUIRED`, `BUSINESS_NOT_VERIFIED`, `FORBIDDEN`, `ACCOUNT_RESTRICTED` | Add your server IP, use your business keys, wait for the review |
| `NotFoundException` | 404 | `RESOURCE_NOT_FOUND` | Check the id and the key mode |
| `IdempotencyException` | 409 | `IDEMPOTENCY_CONFLICT` | Same body to get the first result, or a new reference |
| `InvalidRequestException` | 400, 409, 422 | `VALIDATION_ERROR`, `PAYMENT_SESSION_CLOSED`, `COUNTRY_NOT_SUPPORTED` | Read `getFieldErrors()` / `getDetails()` |
| `RateLimitException` | 429 | `RATE_LIMIT_EXCEEDED` | Wait `getRetryAfter()` seconds |
| `ApiConnectionException` | 0 | `NETWORK_ERROR`, `TIMEOUT` | Retry; for a create, with the same reference |
| `ApiException` | 5xx | `OPERATION_FAILED`, `PRICE_UNAVAILABLE`, `INTERNAL_ERROR`, `API_ERROR` | Try again later, or offer another operator |

Every exception gives `getErrorCode()`, `getMessage()`, `getDetails()`, `getHttpStatus()` and `getRequestId()` (the
`X-Request-ID` of the answer): quote it when you write to [hi@kemypay.com](mailto:hi@kemypay.com). Wrong arguments
(a float amount, a publishable key on the server, an empty id) throw `KemyPay\Exception\InvalidArgumentException`
before any call. Catch `KemyPay\Exception\KemyPayExceptionInterface` to handle everything the library throws.

All codes: [Errors](https://docs.kemypay.com/guides/errors).

## Retries and idempotency

- **Reads (GET) are retried for you** after a network error, a timeout, a 5xx answer or a 429, up to `max_retries`
  times (default 2), waiting 0.5 s, 1 s, 2 s… capped by `max_retry_delay` (default 8 s). A 429 waits the
  `retry_after` sent by the API; if that is longer than `max_retry_delay`, the `RateLimitException` is thrown at once.
- **Writes (POST) are never retried automatically**, so nothing is ever sent twice behind your back. They are safe to
  retry yourself: `reference` (payment sessions, mobile money) and `order_id` (crypto) make creation idempotent. The
  same request again returns the **same object** with HTTP 200 instead of 201:

```php
$session = $kemypay->paymentSessions->create($params);
$session->lastResponse()->isReplay(); // true: an existing session, returned again
```

- Each call carries an `X-Request-ID` (the same on every retry). Pass your own to follow a call end to end:
  `$kemypay->paymentSessions->retrieve($id, ['request_id' => 'checkout-1042-a'])` (8 to 64 letters, digits, `-`, `_`).

## Objects and raw data

Every answer becomes a read-only object with typed properties (`camelCase`), and keeps the raw array of the API:

```php
$payment->amountToPay;            // typed property
$payment['amount_to_pay'];        // raw field, also for fields added after this version
$payment->toArray();              // the object exactly as the API sent it
json_encode($payment);            // the same JSON
$payment->lastResponse()->requestId;
```

Amounts and dates stay **strings**, exactly as sent by the API (`"26.000000"`, `"2026-12-20T10:30:00+00:00"`): no
float, no lost decimal. Use `bcmath` or a money library for arithmetic.

## Lists and pagination

```php
// Page numbers: payment sessions, mobile money payments, payment links
$page = $kemypay->paymentSessions->list(['status' => 'completed', 'limit' => 50, 'page' => 1]);
foreach ($page as $session) { /* … */ }
$page->total; $page->hasMore(); $page->nextPage();

// Cursor: crypto payments
$page = $kemypay->cryptoPayments->list(['status' => 'paid', 'limit' => 100]);
$next = $kemypay->cryptoPayments->list(['status' => 'paid', 'limit' => 100, 'cursor' => $page->nextCursor]);

// Or every crypto payment, page after page (one call per page, only when you reach it)
foreach ($kemypay->cryptoPayments->iterate(['status' => 'paid']) as $payment) { /* … */ }
```

## Configuration

```php
$kemypay = new KemyPayClient(getenv('KEMYPAY_SECRET_KEY'), [
    'timeout'         => 30,   // seconds per HTTP call (built-in client)
    'connect_timeout' => 10,   // seconds to connect (built-in client)
    'max_retries'     => 2,    // retries of a read after a network error, 5xx or 429 (0 to 10)
    'max_retry_delay' => 8,    // longest wait between two retries, in seconds
]);
```

| Option | Default | |
|---|---|---|
| `api_base` | `https://api.kemypay.com/v1` | `https://` only (`http://localhost` accepted for local tests) |
| `timeout` / `connect_timeout` | `30` / `10` | Built-in curl client only |
| `max_retries` / `max_retry_delay` | `2` / `8` | See [Retries](#retries-and-idempotency) |
| `http_client` | built-in curl client | Any PSR-18 client |
| `request_factory` / `stream_factory` | `nyholm/psr7` | Any PSR-17 factories |

`$kemypay->mode` is `test` or `live`, from the key.

## Your own HTTP client

Any [PSR-18](https://www.php-fig.org/psr/psr-18/) client works. Set its timeouts on the client itself.

```php
// Guzzle 7
$kemypay = new KemyPayClient($secretKey, ['http_client' => new GuzzleHttp\Client(['timeout' => 30])]);

// Symfony HttpClient
$kemypay = new KemyPayClient($secretKey, [
    'http_client' => new Symfony\Component\HttpClient\Psr18Client(Symfony\Component\HttpClient\HttpClient::create(['timeout' => 30])),
]);
```

The built-in client never follows redirects, verifies TLS certificates and needs nothing but `ext-curl`.

## Test mode

Use your `sk_test_` key (and `pk_test_` in the page): payments, sessions and webhooks behave like live, **without real
money**, and the hosted page shows a "Test mode" banner.

- **Crypto** test payments run on public test networks (Tron Nile, Base Sepolia…) with free test coins: real delays,
  real events. `cryptoAssets->list()` gives the test network of each pair in `testnet`.
- **Mobile money** is simulated: the last 3 digits of the phone number choose the result (`789` paid, `049`
  insufficient balance, `129` pending about 60 seconds then paid…). See [Test mode](https://docs.kemypay.com/test-mode).
- **Webhooks without paying**: `POST /v1/webhooks/{code}/test-event` with `{"event": "payment_session.completed"}`
  sends a signed test event to your endpoint.

## Going live

1. Your business is verified by our team; live crypto is opened for your account on request
   ([hi@kemypay.com](mailto:hi@kemypay.com)).
2. Live keys: `sk_live_…` on your server (turn on the IP allowlist with your servers' IP addresses), `pk_live_…` in
   your page.
3. Your `https://` domains in the allowed domains of the live publishable key (if you use kemypay.js).
4. A live webhook endpoint (`payment_session.*`, and `crypto.payment.*` or `mobile_money.collection.*` if you use them)
   and its `whsec_…` on your server. Check `$event->isLive()` before delivering.
5. Orders fulfilled from the webhook, once per event `id`, never from a redirect alone.

Full checklist: [Go live](https://docs.kemypay.com/guides/checkout/go-live).

## Security

- **The secret key stays on your server.** This library refuses a publishable key (`pk_…`), and
  `KemyPay\PublishableKey::check($key)` refuses a secret key before you send a key to a page or an app:

```php
$config = ['publishableKey' => KemyPay\PublishableKey::check(getenv('KEMYPAY_PUBLISHABLE_KEY'))];
```

- **The amount comes from your database**, never from the browser.
- **Confirm payments on the server** (webhook + `retrieve()`), never from a redirect alone.
- **Verify every webhook** on the raw body; process each event `id` once.
- Exception messages never contain a key or a webhook secret (they are masked if the API ever echoes one).

## API coverage

| Service | Methods | API |
|---|---|---|
| `paymentSessions` | `create`, `retrieve`, `cancel`, `list` | `/payment-sessions` |
| `cryptoAssets` | `list` | `/crypto/assets` |
| `cryptoPayments` | `create`, `retrieve`, `cancel`, `list`, `iterate` | `/crypto/payments` |
| `mobileMoneyCollections` | `create`, `retrieve`, `list` | `/mobile-money/collections` |
| `mobileMoneyPaymentLinks` | `create`, `retrieve`, `disable`, `list` | `/mobile-money/payment-links` |
| `Webhook` | `constructEvent`, `verifySignature`, `computeSignature`, `generateTestHeader` | signed events |

The browser endpoints (`/public/payment-sessions/…`, publishable key) are covered by kemypay.js.

## Development

```bash
composer install
composer test      # PHPUnit: no network call, no real key (a fake PSR-18 client and a local fake server)
composer analyse   # PHPStan, level max
```

## Support

- Documentation: [docs.kemypay.com](https://docs.kemypay.com)
- Email: [hi@kemypay.com](mailto:hi@kemypay.com), with the request id of the call (`$e->getRequestId()`).

## License

MIT, © Kemite Group, LLC. See [LICENSE](LICENSE).
