<?php

declare(strict_types=1);

namespace KemyPay\Tests\Fixtures;

use KemyPay\KemyPayClient;
use PHPUnit\Framework\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected const KEY = 'sk_test_51FakeKeyForTestsOnly0000';

    protected MockHttpClient $http;

    /** @var list<float> waits asked by the retry logic, in seconds */
    protected array $sleeps = [];

    protected function setUp(): void
    {
        $this->http = new MockHttpClient();
        $this->sleeps = [];
    }

    protected function client(int $maxRetries = 2, float $maxRetryDelay = 8.0): KemyPayClient
    {
        return new KemyPayClient(self::KEY, [
            'http_client' => $this->http,
            'max_retries' => $maxRetries,
            'max_retry_delay' => $maxRetryDelay,
            'sleep' => function (float $seconds): void {
                $this->sleeps[] = $seconds;
            },
        ]);
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    protected static function session(array $override = []): array
    {
        return $override + [
            'id' => '6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10',
            'object' => 'payment_session',
            'status' => 'open',
            'amount' => '49.00',
            'currency' => 'USD',
            'description' => 'Acme Pro, 1 year',
            'methods' => ['crypto', 'mobile_money'],
            'service_code' => null,
            'reference' => 'order-1042',
            'customer_email' => null,
            'metadata' => ['order_id' => '1042'],
            'return_url' => 'https://shop.example.com/orders/1042/thanks',
            'cancel_url' => 'https://shop.example.com/cart',
            'client_secret' => '6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10_secret_1766398800_Xk3pQabcdefghijklmnopqrstuvwxyz0123456789AB',
            'url' => 'https://kemypay.com/pay/session/6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10?t=abc',
            'payment' => null,
            'mode' => 'test',
            'created_at' => '2026-12-22T10:05:00+00:00',
            'expires_at' => '2026-12-22T10:20:00+00:00',
            'completed_at' => null,
            'cancelled_at' => null,
            'expired_at' => null,
        ];
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    protected static function cryptoPayment(array $override = []): array
    {
        return $override + [
            'id' => '019b3c2e-7a41-7d10-9c3e-5f2a8b6d1e40',
            'order_id' => 'order-2026-12-20-0001',
            'service_code' => null,
            'link_id' => null,
            'status' => 'created',
            'is_final' => false,
            'currency' => 'USDT',
            'network' => 'TRON',
            'address' => 'TQx8sV3mKp2nR7wYc4bJ6dF9eH1gL5aZt',
            'amount' => '25.000000',
            'network_fee' => '1.000000',
            'amount_to_pay' => '26.000000',
            'amount_received' => '0.000000',
            'fee' => '0.000000',
            'network_fee_charged' => '0.000000',
            'underpaid_tolerance_percent' => '0.50',
            'expires_at' => '2026-12-20T10:30:00+00:00',
            'paid_at' => null,
            'created_at' => '2026-12-20T10:00:00+00:00',
            'checkout_url' => 'https://pay.kemypay.com/pay/crypto/019b3c2e-7a41-7d10-9c3e-5f2a8b6d1e40',
        ];
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    protected static function collection(array $override = []): array
    {
        return $override + [
            'code' => '019a9c41-7e2d-4b8f-a1c3-5d6e7f8a9b0c',
            'reference' => 'order-2026-10-29-0001',
            'service_code' => '019a8f2e-4c1b-7d3a-9e55-2b6f0c1d8a47',
            'status' => 'processing',
            'country' => 'CMR',
            'operator' => 'MTN_CMR',
            'phone_number' => '237670000000',
            'currency' => 'XAF',
            'value' => '1000.00',
            'amount' => '1033.00',
            'fee' => '33.00',
            'fee_bearer' => 'customer',
            'net_amount' => '1000.00',
            'description' => 'Acme Shop Premium',
            'metadata' => ['user_id' => '42'],
            'failure_code' => null,
            'failure_message' => null,
            'operator_transaction_id' => null,
            'callback_url' => 'https://acmeshop.example/payment/done',
            'payment_link' => null,
            'created_at' => '2026-10-29T10:00:00+00:00',
            'completed_at' => null,
        ];
    }
}
