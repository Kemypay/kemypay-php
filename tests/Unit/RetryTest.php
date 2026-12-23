<?php

declare(strict_types=1);

namespace KemyPay\Tests\Unit;

use KemyPay\Exception\ApiConnectionException;
use KemyPay\Exception\ApiException;
use KemyPay\Exception\InvalidRequestException;
use KemyPay\Exception\RateLimitException;
use KemyPay\Tests\Fixtures\FakeNetworkException;
use KemyPay\Tests\Fixtures\TestCase;
use Nyholm\Psr7\Request;

final class RetryTest extends TestCase
{
    private function networkError(): FakeNetworkException
    {
        return new FakeNetworkException('Connection refused', new Request('GET', 'https://api.kemypay.com/v1/x'));
    }

    public function testAReadIsRetriedAfterA503WithAGrowingWait(): void
    {
        $this->http->error(503, 'INTERNAL_ERROR')->error(502, 'INTERNAL_ERROR')->ok(self::session());
        $session = $this->client()->paymentSessions->retrieve('6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10');

        self::assertSame('open', $session->status);
        self::assertCount(3, $this->http->requests);
        self::assertSame([0.5, 1.0], $this->sleeps);
        // The same request id on every attempt: one logical call in the logs.
        $ids = array_map(static fn ($r) => $r->getHeaderLine('X-Request-ID'), $this->http->requests);
        self::assertCount(1, array_unique($ids));
    }

    public function testAReadIsRetriedAfterANetworkError(): void
    {
        $this->http->fail($this->networkError())->ok([]);
        self::assertSame([], $this->client()->cryptoAssets->list());
        self::assertCount(2, $this->http->requests);
    }

    public function testRetriesStopAtMaxRetries(): void
    {
        $this->http->fail($this->networkError())->fail($this->networkError())->fail($this->networkError());
        try {
            $this->client(maxRetries: 2)->cryptoAssets->list();
            self::fail('Expected an exception.');
        } catch (ApiConnectionException $e) {
            self::assertSame('NETWORK_ERROR', $e->getErrorCode());
        }
        self::assertCount(3, $this->http->requests);
        self::assertSame([0.5, 1.0], $this->sleeps);
    }

    public function testNoRetryWhenMaxRetriesIsZero(): void
    {
        $this->http->error(503, 'INTERNAL_ERROR');
        $this->expectException(ApiException::class);
        try {
            $this->client(maxRetries: 0)->cryptoAssets->list();
        } finally {
            self::assertCount(1, $this->http->requests);
        }
    }

    public function testTheWaitIsCappedByMaxRetryDelay(): void
    {
        $this->http->error(500, 'INTERNAL_ERROR')->error(500, 'INTERNAL_ERROR')->error(500, 'INTERNAL_ERROR')->ok([]);
        $this->client(maxRetries: 3, maxRetryDelay: 0.75)->cryptoAssets->list();
        self::assertSame([0.5, 0.75, 0.75], $this->sleeps);
    }

    public function testA429WaitsRetryAfter(): void
    {
        $this->http->error(429, 'RATE_LIMIT_EXCEEDED', 'Too many.', ['retry_after' => 3])->ok([]);
        $this->client()->cryptoAssets->list();
        self::assertSame([3.0], $this->sleeps);
    }

    public function testA429LongerThanMaxRetryDelayIsThrownAtOnce(): void
    {
        $this->http->error(429, 'RATE_LIMIT_EXCEEDED', 'Too many.', ['retry_after' => 60]);
        try {
            $this->client()->cryptoAssets->list();
            self::fail('Expected an exception.');
        } catch (RateLimitException $e) {
            self::assertSame(60, $e->getRetryAfter());
        }
        self::assertSame([], $this->sleeps);
    }

    public function testAPostIsNeverRetried(): void
    {
        $this->http->error(503, 'INTERNAL_ERROR');
        try {
            $this->client()->cryptoPayments->create(['amount' => '25.00', 'currency' => 'USDT', 'network' => 'TRON', 'order_id' => 'o-1']);
            self::fail('Expected an exception.');
        } catch (ApiException $e) {
            self::assertSame(503, $e->getHttpStatus());
        }
        $this->http->fail($this->networkError());
        try {
            $this->client()->paymentSessions->cancel('6f1c0c3e');
            self::fail('Expected an exception.');
        } catch (ApiConnectionException) {
        }
        self::assertCount(2, $this->http->requests);
        self::assertSame([], $this->sleeps);
    }

    public function testClientErrorsAreNeverRetried(): void
    {
        $this->http->error(404, 'RESOURCE_NOT_FOUND');
        $this->expectException(InvalidRequestException::class);
        try {
            $this->client()->paymentSessions->retrieve('unknown');
        } finally {
            self::assertCount(1, $this->http->requests);
            self::assertSame(0, $this->http->remaining());
        }
    }
}
