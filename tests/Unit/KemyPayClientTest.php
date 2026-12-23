<?php

declare(strict_types=1);

namespace KemyPay\Tests\Unit;

use KemyPay\Exception\InvalidArgumentException;
use KemyPay\KemyPayClient;
use KemyPay\Tests\Fixtures\TestCase;
use KemyPay\Version;
use PHPUnit\Framework\Attributes\DataProvider;

final class KemyPayClientTest extends TestCase
{
    public function testTestAndLiveModesComeFromTheKey(): void
    {
        self::assertSame('test', $this->client()->mode);
        self::assertFalse($this->client()->isLive());
        $live = new KemyPayClient(' sk_live_abc ', ['http_client' => $this->http]);
        self::assertSame('live', $live->mode);
        self::assertTrue($live->isLive());
        self::assertSame('https://api.kemypay.com/v1', $live->apiBase);
    }

    public function testPublishableKeyIsRefusedOnTheServerWithAClearMessage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('publishable key (pk_…)');
        new KemyPayClient('pk_test_abc', ['http_client' => $this->http]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'spaces' => ['   '];
        yield 'not a KemyPay key' => ['whsec_abc'];
        yield 'unknown prefix' => ['sk_prod_abc'];
    }

    #[DataProvider('badKeys')]
    public function testInvalidKeysAreRefusedBeforeAnyCall(string $key): void
    {
        try {
            new KemyPayClient($key, ['http_client' => $this->http]);
            self::fail('Expected an exception.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('sk_test_', $e->getMessage());
        }
        self::assertSame([], $this->http->requests);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badBases(): iterable
    {
        yield 'plain http' => ['http://api.kemypay.com/v1'];
        yield 'not a url' => ['api.kemypay.com'];
        yield 'ftp' => ['ftp://localhost/v1'];
    }

    #[DataProvider('badBases')]
    public function testApiBaseMustBeHttps(string $base): void
    {
        $this->expectException(InvalidArgumentException::class);
        new KemyPayClient(self::KEY, ['http_client' => $this->http, 'api_base' => $base]);
    }

    public function testLocalHttpBaseIsAcceptedAndTrailingSlashRemoved(): void
    {
        $client = new KemyPayClient(self::KEY, ['http_client' => $this->http, 'api_base' => 'http://127.0.0.1:8080/v1/']);
        self::assertSame('http://127.0.0.1:8080/v1', $client->apiBase);
        $this->http->ok([]);
        $client->cryptoAssets->list();
        self::assertSame('http://127.0.0.1:8080/v1/crypto/assets', (string) $this->http->last()->getUri());
    }

    public function testUnknownOptionsAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('timeuot');
        // A typo in an option name, as a developer could make it (built by reflection on purpose).
        (new \ReflectionClass(KemyPayClient::class))->newInstance(self::KEY, ['timeuot' => 3]);
    }

    public function testRetryOptionsAreChecked(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new KemyPayClient(self::KEY, ['http_client' => $this->http, 'max_retries' => -1]);
    }

    public function testEveryCallIsAuthenticatedAndIdentified(): void
    {
        $this->http->ok([]);
        $this->client()->cryptoAssets->list();
        $request = $this->http->last();

        self::assertSame('GET', $request->getMethod());
        self::assertSame('https://api.kemypay.com/v1/crypto/assets', (string) $request->getUri());
        self::assertSame('Bearer ' . self::KEY, $request->getHeaderLine('Authorization'));
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
        self::assertStringStartsWith('KemyPay-SDK/php/' . Version::VERSION, $request->getHeaderLine('User-Agent'));
        self::assertSame('kemypay-php/' . Version::VERSION, $request->getHeaderLine('X-KemyPay-Client'));
        self::assertMatchesRegularExpression('/^req_[0-9a-f]{24}$/', $request->getHeaderLine('X-Request-ID'));
        self::assertFalse($request->hasHeader('Content-Type'));
    }

    public function testOwnRequestIdIsSentAndChecked(): void
    {
        $this->http->ok([]);
        $this->client()->cryptoAssets->list(['request_id' => 'checkout-1042-abc']);
        self::assertSame('checkout-1042-abc', $this->http->last()->getHeaderLine('X-Request-ID'));

        $this->expectException(InvalidArgumentException::class);
        $this->client()->cryptoAssets->list(['request_id' => 'bad id!']);
    }

    public function testDefaultCurlClientIsBuiltWithoutNetworkCall(): void
    {
        $client = new KemyPayClient(self::KEY, ['timeout' => 5, 'connect_timeout' => 2]);
        self::assertSame('test', $client->mode);
    }
}
