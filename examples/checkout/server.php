<?php

/**
 * KemyPay checkout example: a tiny shop in plain PHP (no framework), using kemypay-php on the server and kemypay.js
 * in the browser. Run it with the PHP built-in server:
 *
 *     php -S localhost:4242 server.php
 *
 *   POST /api/checkout       creates a payment session with your SECRET key (server side only).
 *                            Optional JSON body: { "currency": "USD" | "XAF", "methods": ["crypto"] | ["mobile_money"] }
 *   GET  /api/config         the PUBLISHABLE key and the product, for the page
 *   GET  /api/orders/{ref}   order status, confirmed by the webhook and by the API (never by the browser)
 *   POST /webhooks/kemypay   receives and verifies KemyPay webhooks
 *   GET  /                   the payment page (public/), which uses kemypay.js with your publishable key
 */

declare(strict_types=1);

use KemyPay\Exception\ApiException;
use KemyPay\Exception\SignatureVerificationException;
use KemyPay\Exception\UnexpectedValueException;
use KemyPay\KemyPayClient;
use KemyPay\PublishableKey;
use KemyPay\Resource\Event;
use KemyPay\Webhook;

require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/src/OrderStore.php';

// ── Configuration ──

loadDotEnv(__DIR__ . '/.env');

$secretKey = (string) getenv('KEMYPAY_SECRET_KEY');
$publishableKey = (string) getenv('KEMYPAY_PUBLISHABLE_KEY');
$webhookSecret = (string) getenv('KEMYPAY_WEBHOOK_SECRET');
$apiBase = (string) (getenv('KEMYPAY_API_BASE') ?: KemyPayClient::DEFAULT_API_BASE);
$baseUrl = rtrim((string) (getenv('BASE_URL') ?: 'http://' . serverValue('HTTP_HOST', 'localhost:4242')), '/');

// What this demo shop sells. The amount is always a string, in the currency's unit.
// The PRICE IS SET HERE, ON THE SERVER: the browser only picks the currency, never the amount.
const PRODUCT = ['name' => 'Premium T-shirt', 'amount' => '9.00', 'currency' => 'USD'];
const PRICES = ['USD' => '9.00', 'XAF' => '5000']; // both currencies offer crypto (worldwide) AND mobile money

// Payment methods: by default a session offers crypto AND mobile money. Your code decides per session:
// leave `methods` out for both, or send ["crypto"] or ["mobile_money"] to offer only one.
const METHODS = ['crypto', 'mobile_money'];

$orders = new OrderStore(__DIR__ . '/var');
$path = (string) parse_url(serverValue('REQUEST_URI', '/'), PHP_URL_PATH);
$method = serverValue('REQUEST_METHOD', 'GET');

// ── Routes ──

try {
    if ($method === 'POST' && $path === '/webhooks/kemypay') {
        handleWebhook($orders, $webhookSecret);

        return;
    }
    if ($method === 'POST' && $path === '/api/checkout') {
        $input = json_decode((string) file_get_contents('php://input'), true);
        sendJson(200, createCheckout(kemypay($secretKey, $apiBase), $orders, is_array($input) ? $input : [], $baseUrl));

        return;
    }
    if ($method === 'GET' && $path === '/api/config') {
        // The publishable key is public by design: it only works from your allowed domains.
        // PublishableKey::check() refuses a secret key here, so it can never reach the browser by mistake.
        sendJson(200, [
            'publishableKey' => PublishableKey::check($publishableKey),
            'apiBase' => $apiBase,
            'product' => PRODUCT,
            'prices' => PRICES,
        ]);

        return;
    }
    if ($method === 'GET' && str_starts_with($path, '/api/orders/')) {
        $status = orderStatus(kemypay($secretKey, $apiBase), $orders, rawurldecode(substr($path, strlen('/api/orders/'))));
        $status === null ? sendJson(404, ['error' => 'Unknown order']) : sendJson(200, $status);

        return;
    }
    if ($method === 'GET') {
        serveFile(__DIR__ . '/public', $path === '/' ? '/index.html' : $path);

        return;
    }
    http_response_code(405);
} catch (ApiException $e) {
    // Every API error has a stable code, a message and a request id (quote it to support). Never a key.
    error_log(sprintf('KemyPay error %s (HTTP %d, request %s): %s', $e->getErrorCode(), $e->getHttpStatus(), $e->getRequestId() ?? '-', $e->getMessage()));
    sendJson($e->getHttpStatus() >= 400 && $e->getHttpStatus() < 500 ? 400 : 502, ['error' => $e->getMessage(), 'code' => $e->getErrorCode()]);
} catch (InvalidArgumentException $e) {
    sendJson(400, ['error' => $e->getMessage()]);
}

// ── Checkout ──

function kemypay(string $secretKey, string $apiBase): KemyPayClient
{
    if (!str_starts_with($secretKey, 'sk_test_')) {
        throw new InvalidArgumentException('Set KEMYPAY_SECRET_KEY to your TEST secret key (sk_test_…) in .env. This example never uses live keys.');
    }

    return new KemyPayClient($secretKey, ['api_base' => $apiBase]);
}

/**
 * Creates the payment session. Only the shopper's choices (currency, methods) come from the browser, never an amount.
 *
 * @param array<mixed> $input
 *
 * @return array<string, mixed>
 */
function createCheckout(KemyPayClient $kemypay, OrderStore $orders, array $input, string $baseUrl): array
{
    $currency = $input['currency'] ?? PRODUCT['currency'];
    if (!is_string($currency) || !array_key_exists($currency, PRICES)) {
        throw new InvalidArgumentException('Unknown currency. Use one of: ' . implode(', ', array_keys(PRICES)) . '.');
    }
    $methods = checkMethods($input['methods'] ?? null);

    $reference = 'order-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
    $params = [
        'amount' => PRICES[$currency], // a string, from the server
        'currency' => $currency,
        'description' => PRODUCT['name'],
        'reference' => $reference, // makes the call idempotent: a retry with the same body returns the same session
        'return_url' => $baseUrl . '/thanks.html?order=' . rawurlencode($reference),
        'cancel_url' => $baseUrl . '/',
        'metadata' => ['product' => PRODUCT['name']],
    ];
    if ($methods !== null) {
        $params['methods'] = $methods; // no `methods` = crypto AND mobile money (the default)
    }
    $session = $kemypay->paymentSessions->create($params);

    $orders->save($reference, ['reference' => $reference, 'session_id' => $session->id, 'status' => 'pending', 'paid_at' => null]);

    // Only the client_secret and the hosted page url go to the browser. Never the secret key.
    return ['order' => $reference, 'client_secret' => $session->clientSecret, 'url' => $session->url, 'expires_at' => $session->expiresAt];
}

/**
 * `methods` sent by the page: null (both, the default) or a list of allowed methods without duplicates.
 *
 * @return list<string>|null
 */
function checkMethods(mixed $methods): ?array
{
    if ($methods === null) {
        return null;
    }
    $valid = is_array($methods) && array_is_list($methods) && $methods !== [];
    $list = [];
    foreach ($valid ? $methods : [] as $value) {
        if (!is_string($value) || !in_array($value, METHODS, true) || in_array($value, $list, true)) {
            $valid = false;
            break;
        }
        $list[] = $value;
    }
    if (!$valid) {
        throw new InvalidArgumentException('`methods` must be ["crypto"], ["mobile_money"] or ["crypto", "mobile_money"], or be left out.');
    }

    return $list;
}

/**
 * @return array{order: string, status: string, paid_at: string|null}|null
 */
function orderStatus(KemyPayClient $kemypay, OrderStore $orders, string $reference): ?array
{
    $order = $orders->find($reference);
    if ($order === null) {
        return null;
    }
    if ($order['status'] === 'pending') {
        // The webhook is the main signal; reading the session with the secret key is the safety net.
        $session = $kemypay->paymentSessions->retrieve($order['session_id']);
        if ($session->isCompleted()) {
            $order = fulfil($orders, $order, 'api');
        } elseif (in_array($session->status, ['expired', 'cancelled'], true)) {
            $order['status'] = $session->status;
            $orders->save($reference, $order);
        }
    }

    return ['order' => $order['reference'], 'status' => $order['status'], 'paid_at' => $order['paid_at']];
}

/**
 * @param array{reference: string, session_id: string, status: string, paid_at: string|null} $order
 *
 * @return array{reference: string, session_id: string, status: string, paid_at: string|null}
 */
function fulfil(OrderStore $orders, array $order, string $source): array
{
    if ($order['status'] === 'paid') {
        return $order; // already done: never ship twice
    }
    $order['status'] = 'paid';
    $order['paid_at'] = date(DATE_ATOM);
    $orders->save($order['reference'], $order);
    error_log(sprintf('Order %s paid (confirmed by %s). Ship it!', $order['reference'], $source));

    return $order;
}

// ── Webhooks ──

function handleWebhook(OrderStore $orders, string $webhookSecret): void
{
    if ($webhookSecret === '') {
        error_log('KEMYPAY_WEBHOOK_SECRET is not set: webhook refused.');
        sendJson(400, ['error' => 'Webhook secret not configured']);

        return;
    }

    try {
        // One line: checks the signature on the RAW body and the age of the delivery (5 minutes), then decodes it.
        $event = Webhook::constructEvent(
            (string) file_get_contents('php://input'),
            serverValue('HTTP_X_KEMYPAY_SIGNATURE', ''),
            $webhookSecret,
        );
    } catch (SignatureVerificationException | UnexpectedValueException $e) {
        error_log('Webhook refused: ' . $e->getMessage());
        sendJson(400, ['error' => 'Invalid signature']);

        return;
    }

    if ($orders->markEventProcessed($event->id)) {
        processEvent($orders, $event);
    } // else: duplicate delivery, already processed

    sendJson(200, ['received' => true]); // answer 2xx fast, or KemyPay retries
}

function processEvent(OrderStore $orders, Event $event): void
{
    $session = $event->paymentSession();
    if ($session === null) {
        return; // this shop only listens to payment_session.* events
    }
    $order = $session->reference !== null ? $orders->find($session->reference) : null;
    error_log(sprintf('Webhook %s (%s) for %s', $event->type, $event->mode, $session->reference ?? 'unknown order'));

    switch ($event->type) {
        case 'payment_session.completed':
            // Crypto: `paid` / `paid_over` = the full amount arrived. `wrong_amount` (less than asked) and `paid_late`
            // also complete the session (the money is on your balance): decide yourself, here we only flag it.
            if ($session->payment !== null && !$session->payment->isFullyPaid()) {
                error_log(sprintf('Order %s: crypto payment %s. Check the amount received before shipping.', (string) $session->reference, (string) $session->payment->cryptoStatus));
            }
            if ($order !== null) {
                fulfil($orders, $order, 'webhook');
            }
            break;
        case 'payment_session.expired':
        case 'payment_session.cancelled':
            if ($order !== null && $order['status'] === 'pending') {
                $order['status'] = substr($event->type, strlen('payment_session.'));
                $orders->save($order['reference'], $order);
            }
            break;
        case 'payment_session.payment_failed':
            // A mobile money attempt failed: the session stays open, the customer can try again.
            break;
    }
}

// ── Tiny HTTP plumbing ──

/**
 * @param array<mixed> $body
 */
function sendJson(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
}

function serveFile(string $root, string $path): void
{
    $types = ['html' => 'text/html; charset=utf-8', 'js' => 'text/javascript; charset=utf-8', 'css' => 'text/css; charset=utf-8'];
    $file = realpath($root . $path);
    $rootReal = realpath($root);
    if ($file === false || $rootReal === false || !str_starts_with($file, $rootReal . DIRECTORY_SEPARATOR) || !is_file($file)) {
        http_response_code(404);
        echo 'Not found';

        return;
    }
    header('Content-Type: ' . ($types[pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    readfile($file);
}

/** A value of $_SERVER as a string. */
function serverValue(string $name, string $default): string
{
    $value = $_SERVER[$name] ?? null;

    return is_string($value) && $value !== '' ? $value : $default;
}

/** Reads KEY=VALUE lines of the example's .env file into the environment (real environment variables win). */
function loadDotEnv(string $file): void
{
    if (!is_readable($file)) {
        return;
    }
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$name, $value] = array_map('trim', explode('=', $line, 2));
        $value = trim((string) preg_replace('/\s+#.*$/', '', $value), "\"'");
        if (getenv($name) === false) {
            putenv($name . '=' . $value);
        }
    }
}
