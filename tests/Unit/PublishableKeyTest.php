<?php

declare(strict_types=1);

namespace KemyPay\Tests\Unit;

use KemyPay\Exception\InvalidArgumentException;
use KemyPay\PublishableKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PublishableKeyTest extends TestCase
{
    public function testPublishableKeysPass(): void
    {
        self::assertSame('pk_test_abc', PublishableKey::check(' pk_test_abc '));
        self::assertSame('test', PublishableKey::mode('pk_test_abc'));
        self::assertSame('live', PublishableKey::mode('pk_live_abc'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function secretKeys(): iterable
    {
        yield 'test secret key' => ['sk_test_abc'];
        yield 'live secret key' => ['sk_live_abc'];
    }

    #[DataProvider('secretKeys')]
    public function testASecretKeyIsNeverSentToABrowserOrAnApp(string $key): void
    {
        try {
            PublishableKey::check($key);
            self::fail('Expected an exception.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('Never send your secret key', $e->getMessage());
            self::assertStringNotContainsString($key, $e->getMessage());
        }
    }

    public function testOtherValuesAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('pk_test_ or pk_live_');
        PublishableKey::check('');
    }
}
