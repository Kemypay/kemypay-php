<?php

// Router of a fake KemyPay API, run with the PHP built-in server by CurlClientTest. Local only, no real key.

declare(strict_types=1);

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = (string) parse_url(is_string($uri) ? $uri : '/', PHP_URL_PATH);
$input = json_decode((string) file_get_contents('php://input'), true);
header('Content-Type: application/json');
header('X-Request-ID: srv-req-0001');

$headers = [];
foreach ($_SERVER as $name => $value) {
    if (is_string($name) && str_starts_with($name, 'HTTP_')) {
        $headers[strtolower(str_replace('_', '-', substr($name, 5)))] = $value;
    }
}

switch ($path) {
    case '/v1/payment-sessions':
        http_response_code(201);
        echo json_encode([
            'success' => true,
            'data' => [
                'id' => '6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10',
                'object' => 'payment_session',
                'status' => 'open',
                'amount' => is_array($input) ? ($input['amount'] ?? null) : null,
                'currency' => 'USD',
                'methods' => ['crypto', 'mobile_money'],
                'mode' => 'test',
                'expires_at' => '2026-12-22T10:20:00+00:00',
                'echo' => ['method' => $_SERVER['REQUEST_METHOD'] ?? '', 'headers' => $headers, 'content_type' => $_SERVER['CONTENT_TYPE'] ?? ''],
            ],
            'meta' => ['request_id' => $headers['x-request-id'] ?? 'none'],
        ]);
        break;
    case '/v1/crypto/assets':
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => ['code' => 'AUTHENTICATION_FAILED', 'message' => 'Unknown key.']]);
        break;
    case '/v1/slow':
        sleep(3);
        echo json_encode(['success' => true, 'data' => []]);
        break;
    case '/v1/redirect':
        header('Location: https://example.com/elsewhere', true, 302);
        break;
    default:
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => ['code' => 'RESOURCE_NOT_FOUND', 'message' => 'Not found.']]);
}
