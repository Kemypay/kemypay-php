<?php

declare(strict_types=1);

namespace KemyPay\Tests\Unit;

use KemyPay\Exception\ApiConnectionException;
use KemyPay\Exception\ApiException;
use KemyPay\Exception\AuthenticationException;
use KemyPay\Exception\IdempotencyException;
use KemyPay\Exception\InvalidRequestException;
use KemyPay\Exception\KemyPayExceptionInterface;
use KemyPay\Exception\NotFoundException;
use KemyPay\Exception\PermissionException;
use KemyPay\Exception\RateLimitException;
use KemyPay\Http\NetworkException;
use KemyPay\Tests\Fixtures\FakeNetworkException;
use KemyPay\Tests\Fixtures\TestCase;
use Nyholm\Psr7\Request;
use PHPUnit\Framework\Attributes\DataProvider;

final class ErrorsTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string, class-string<ApiException>}>
     */
    public static function errors(): iterable
    {
        yield 'missing key' => [401, 'AUTHENTICATION_REQUIRED', AuthenticationException::class];
        yield 'wrong key' => [401, 'AUTHENTICATION_FAILED', AuthenticationException::class];
        yield 'publishable key on server' => [401, 'PUBLISHABLE_KEY_NOT_ALLOWED', AuthenticationException::class];
        yield 'ip' => [403, 'IP_NOT_ALLOWED', PermissionException::class];
        yield 'business' => [403, 'BUSINESS_NOT_VERIFIED', PermissionException::class];
        yield 'not found' => [404, 'RESOURCE_NOT_FOUND', NotFoundException::class];
        yield 'idempotency' => [409, 'IDEMPOTENCY_CONFLICT', IdempotencyException::class];
        yield 'closed' => [409, 'PAYMENT_SESSION_CLOSED', InvalidRequestException::class];
        yield 'validation' => [422, 'VALIDATION_ERROR', InvalidRequestException::class];
        yield 'rate limit' => [429, 'RATE_LIMIT_EXCEEDED', RateLimitException::class];
        yield 'server' => [500, 'INTERNAL_ERROR', ApiException::class];
    }

    /**
     * @param class-string<ApiException> $class
     */
    #[DataProvider('errors')]
    public function testEveryApiErrorBecomesATypedException(int $status, string $code, string $class): void
    {
        $this->http->error($status, $code, 'Some message.');
        try {
            $this->client(maxRetries: 0)->paymentSessions->create(['amount' => '1.00', 'currency' => 'USD']);
            self::fail('Expected an exception.');
        } catch (ApiException $e) {
            self::assertSame($class, $e::class);
            self::assertInstanceOf(KemyPayExceptionInterface::class, $e);
            self::assertSame($code, $e->getErrorCode());
            self::assertSame($status, $e->getHttpStatus());
            self::assertSame('Some message.', $e->getMessage());
            self::assertSame('b5e9f3d2c4a08167', $e->getRequestId());
        }
    }

    public function testIdempotencyConflictIsAlsoAnInvalidRequest(): void
    {
        $this->http->error(409, 'IDEMPOTENCY_CONFLICT', 'This reference was already used.', ['reference' => 'order-1042', 'payment_session' => '6f1c0c3e']);
        try {
            $this->client()->paymentSessions->create(['amount' => '2.00', 'currency' => 'USD', 'reference' => 'order-1042']);
            self::fail('Expected an exception.');
        } catch (InvalidRequestException $e) {
            self::assertInstanceOf(IdempotencyException::class, $e);
            self::assertSame('6f1c0c3e', $e->getDetails()['payment_session']);
        }
    }

    public function testValidationErrorGivesTheFieldErrors(): void
    {
        $this->http->error(422, 'VALIDATION_ERROR', 'Some fields are missing or invalid.', [
            'amount' => 'Use a string with at most 2 decimals.',
            'methods' => ['mobile_money' => 'Not available for EUR.'],
        ]);
        try {
            $this->client()->paymentSessions->create(['amount' => '1.001', 'currency' => 'EUR']);
            self::fail('Expected an exception.');
        } catch (InvalidRequestException $e) {
            self::assertSame(['amount' => 'Use a string with at most 2 decimals.'], $e->getFieldErrors());
            self::assertSame(['mobile_money' => 'Not available for EUR.'], $e->getDetails()['methods']);
        }
    }

    public function testFieldErrorsAreEmptyForOtherCodes(): void
    {
        $e = ApiException::fromApiError('PAYMENT_SESSION_CLOSED', 'Closed.', 409, null, ['status' => 'completed']);
        self::assertSame([], $e->getFieldErrors());
        self::assertNull($e->getRetryAfter());
    }

    public function testRateLimitGivesRetryAfter(): void
    {
        $this->http->error(429, 'RATE_LIMIT_EXCEEDED', 'Too many requests.', ['retry_after' => 12]);
        try {
            $this->client()->paymentSessions->create(['amount' => '1.00', 'currency' => 'USD']);
            self::fail('Expected an exception.');
        } catch (RateLimitException $e) {
            self::assertSame(12, $e->getRetryAfter());
        }
    }

    public function testRequestIdFallsBackToTheHeaderThenToOurs(): void
    {
        $this->http->json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'x']], 422, ['X-Request-ID' => 'from-header-123']);
        try {
            $this->client()->paymentSessions->create(['amount' => '1.00', 'currency' => 'USD']);
        } catch (ApiException $e) {
            self::assertSame('from-header-123', $e->getRequestId());
        }

        $this->http->raw('<html>Bad gateway</html>', 502);
        try {
            $this->client()->paymentSessions->create(['amount' => '1.00', 'currency' => 'USD']);
            self::fail('Expected an exception.');
        } catch (ApiException $e) {
            self::assertSame('API_ERROR', $e->getErrorCode());
            self::assertSame(502, $e->getHttpStatus());
            self::assertSame($this->http->last()->getHeaderLine('X-Request-ID'), $e->getRequestId());
            self::assertStringContainsString('HTTP 502', $e->getMessage());
        }
    }

    public function testA2xxWithoutEnvelopeIsAnError(): void
    {
        $this->http->raw('not json', 200);
        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('Unexpected answer');
        $this->client()->paymentSessions->create(['amount' => '1.00', 'currency' => 'USD']);
    }

    public function testKeysAndSecretsAreNeverInAMessage(): void
    {
        $this->http->error(401, 'AUTHENTICATION_FAILED', 'Unknown key sk_live_51AbCdEf123 (pk_test_zz9) whsec_SECRET');
        try {
            $this->client()->cryptoAssets->list();
            self::fail('Expected an exception.');
        } catch (ApiException $e) {
            self::assertStringNotContainsString('51AbCdEf123', $e->getMessage());
            self::assertStringNotContainsString('zz9', $e->getMessage());
            self::assertStringNotContainsString('SECRET', $e->getMessage());
            self::assertStringContainsString('sk_live_***', $e->getMessage());
            self::assertStringContainsString('whsec_***', $e->getMessage());
        }
    }

    public function testOurKeyNeverLeaksInANetworkErrorMessage(): void
    {
        $request = new Request('GET', 'https://api.kemypay.com/v1/crypto/assets');
        $this->http->fail(new FakeNetworkException('Connection reset while sending Authorization: Bearer ' . self::KEY, $request));
        try {
            $this->client(maxRetries: 0)->cryptoAssets->list();
            self::fail('Expected an exception.');
        } catch (ApiConnectionException $e) {
            self::assertStringNotContainsString(self::KEY, $e->getMessage());
            self::assertSame('NETWORK_ERROR', $e->getErrorCode());
            self::assertSame(0, $e->getHttpStatus());
            self::assertNotNull($e->getRequestId());
            self::assertInstanceOf(FakeNetworkException::class, $e->getPrevious());
        }
    }

    public function testTimeoutOfACreateExplainsHowToRetrySafely(): void
    {
        $request = new Request('POST', 'https://api.kemypay.com/v1/payment-sessions');
        $this->http->fail(new NetworkException('No answer after 30 seconds.', $request, true));
        try {
            $this->client()->paymentSessions->create(['amount' => '1.00', 'currency' => 'USD', 'reference' => 'order-1']);
            self::fail('Expected an exception.');
        } catch (ApiConnectionException $e) {
            self::assertSame('TIMEOUT', $e->getErrorCode());
            self::assertStringContainsString('same reference', $e->getMessage());
        }
        self::assertCount(1, $this->http->requests);
    }
}
