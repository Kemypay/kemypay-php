<?php

declare(strict_types=1);

namespace KemyPay\Tests\Unit;

use KemyPay\Exception\InvalidArgumentException;
use KemyPay\Exception\SignatureVerificationException;
use KemyPay\Exception\UnexpectedValueException;
use KemyPay\Resource\CryptoPayment;
use KemyPay\Resource\MobileMoneyCollection;
use KemyPay\Resource\PaymentSession;
use KemyPay\Webhook;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WebhookTest extends TestCase
{
    private const SECRET = 'whsec_test_only_0123456789abcdef';
    private const NOW = 1766401200;

    /**
     * @param array<string, mixed> $data
     */
    private static function payload(string $type = 'payment_session.completed', array $data = []): string
    {
        return (string) json_encode([
            'id' => 'evt_ps_6f1c0c3e8f0a4a579a0e1f4c3b2a9d10_completed',
            'type' => $type,
            'created_at' => '2026-12-22T10:07:41+00:00',
            'data' => $data + [
                'id' => '6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10',
                'object' => 'payment_session',
                'status' => 'completed',
                'amount' => '5000.00',
                'currency' => 'XAF',
                'reference' => 'order-1042',
                'metadata' => ['order_id' => '1042'],
                'payment' => ['method' => 'mobile_money', 'mobile_money_payment' => '019a9c41-7e2d-4b8f-a1c3-5d6e7f8a9b0c', 'crypto_status' => null],
                'mode' => 'test',
                'completed_at' => '2026-12-22T10:07:40+00:00',
            ],
            'mode' => 'test',
        ], JSON_UNESCAPED_SLASHES);
    }

    private static function header(string $payload, int $timestamp = self::NOW, string $secret = self::SECRET): string
    {
        return 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
    }

    public function testAValidDeliveryGivesTheEvent(): void
    {
        $payload = self::payload();
        $event = Webhook::constructEvent($payload, self::header($payload), self::SECRET, 300, self::NOW);

        self::assertSame('evt_ps_6f1c0c3e8f0a4a579a0e1f4c3b2a9d10_completed', $event->id);
        self::assertSame('payment_session.completed', $event->type);
        self::assertFalse($event->isLive());
        self::assertSame('order-1042', $event->data['reference']);
        $session = $event->paymentSession();
        self::assertInstanceOf(PaymentSession::class, $session);
        self::assertSame('order-1042', $session->reference);
        self::assertTrue($session->payment?->isFullyPaid());
        self::assertNull($event->cryptoPayment());
        self::assertNull($event->mobileMoneyCollection());
    }

    public function testTheSignatureMatchesTheFormatOfTheDocumentation(): void
    {
        // Same computation as the Node.js and PHP samples of guides/webhooks.mdx: HMAC-SHA256 of "<t>.<raw body>".
        self::assertSame(hash_hmac('sha256', '1766401200.{"a":1}', 'k'), Webhook::computeSignature(1766401200, '{"a":1}', 'k'));
        $header = Webhook::generateTestHeader('{"a":1}', 'k', 1766401200);
        self::assertSame('t=1766401200,v1=' . hash_hmac('sha256', '1766401200.{"a":1}', 'k'), $header);
    }

    public function testCryptoAndMobileMoneyEventsAreTyped(): void
    {
        $crypto = (string) json_encode(['id' => 'evt_0d9b', 'type' => 'crypto.payment.paid', 'created_at' => '2026-12-20T10:04:12+00:00', 'mode' => 'live', 'data' => [
            'object' => 'crypto_payment', 'object_version' => 18342, 'id' => '019b3c2e', 'order_id' => 'order-1', 'status' => 'paid', 'is_final' => true,
            'currency' => 'USDT', 'network' => 'TRON', 'amount_received' => '26.000000',
        ]]);
        $event = Webhook::constructEvent($crypto, self::header($crypto), self::SECRET, 300, self::NOW);
        self::assertTrue($event->isLive());
        self::assertInstanceOf(CryptoPayment::class, $event->cryptoPayment());
        self::assertTrue($event->cryptoPayment()->isPaid());
        self::assertSame(18342, $event->data['object_version']);

        $mm = (string) json_encode(['id' => 'evt_5b1f', 'type' => 'mobile_money.collection.completed', 'created_at' => '2026-10-29T10:01:12+00:00', 'mode' => 'live', 'data' => [
            'code' => '019a9c41', 'reference' => 'order-1', 'status' => 'completed', 'net_amount' => '967.00',
        ]]);
        $event = Webhook::constructEvent($mm, self::header($mm), self::SECRET, 300, self::NOW);
        self::assertInstanceOf(MobileMoneyCollection::class, $event->mobileMoneyCollection());
        self::assertSame('967.00', $event->mobileMoneyCollection()->netAmount);
        self::assertNull($event->paymentSession());
    }

    public function testSeveralSignaturesAreAcceptedAndHexCaseIgnored(): void
    {
        $payload = self::payload();
        $good = hash_hmac('sha256', self::NOW . '.' . $payload, self::SECRET);
        $header = 't=' . self::NOW . ',v1=' . str_repeat('0', 64) . ', v1=' . strtoupper($good);
        self::assertSame('payment_session.completed', Webhook::constructEvent($payload, $header, self::SECRET, 300, self::NOW)->type);
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function malformedHeaders(): iterable
    {
        yield 'missing' => [null];
        yield 'empty' => [''];
        yield 'no timestamp' => ['v1=' . str_repeat('a', 64)];
        yield 'no signature' => ['t=1766401200'];
        yield 'short signature' => ['t=1766401200,v1=abc'];
        yield 'garbage' => ['hello'];
    }

    #[DataProvider('malformedHeaders')]
    public function testMalformedHeadersAreRefused(?string $header): void
    {
        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage('malformed');
        Webhook::constructEvent(self::payload(), $header, self::SECRET, 300, self::NOW);
    }

    public function testAWrongSecretIsRefused(): void
    {
        $payload = self::payload();
        try {
            Webhook::constructEvent($payload, self::header($payload, self::NOW, 'whsec_other'), self::SECRET, 300, self::NOW);
            self::fail('Expected an exception.');
        } catch (SignatureVerificationException $e) {
            self::assertStringContainsString('mismatch', $e->getMessage());
            self::assertStringNotContainsString(self::SECRET, $e->getMessage());
            self::assertNotNull($e->getSignatureHeader());
        }
    }

    public function testAChangedBodyIsRefused(): void
    {
        $payload = self::payload();
        $this->expectException(SignatureVerificationException::class);
        Webhook::constructEvent(str_replace('5000.00', '1.00', $payload), self::header($payload), self::SECRET, 300, self::NOW);
    }

    public function testAReEncodedBodyIsRefused(): void
    {
        $payload = self::payload();
        $reEncoded = (string) json_encode(json_decode($payload, true), JSON_PRETTY_PRINT); // same data, other bytes
        self::assertNotSame($payload, $reEncoded);
        $this->expectException(SignatureVerificationException::class);
        Webhook::constructEvent($reEncoded, self::header($payload), self::SECRET, 300, self::NOW);
    }

    public function testAnExpiredDeliveryIsRefused(): void
    {
        $payload = self::payload();
        $header = self::header($payload, self::NOW - 301);
        try {
            Webhook::constructEvent($payload, $header, self::SECRET, 300, self::NOW);
            self::fail('Expected an exception.');
        } catch (SignatureVerificationException $e) {
            self::assertStringContainsString('tolerance', $e->getMessage());
        }
        // Exactly 5 minutes old is still accepted.
        self::assertSame('payment_session.completed', Webhook::constructEvent($payload, self::header($payload, self::NOW - 300), self::SECRET, 300, self::NOW)->type);
    }

    public function testADeliveryFromTheFutureIsRefused(): void
    {
        $payload = self::payload();
        $this->expectException(SignatureVerificationException::class);
        Webhook::constructEvent($payload, self::header($payload, self::NOW + 301), self::SECRET, 300, self::NOW);
    }

    public function testTheDefaultToleranceUsesTheClock(): void
    {
        $payload = self::payload();
        self::assertSame('payment_session.completed', Webhook::constructEvent($payload, Webhook::generateTestHeader($payload, self::SECRET), self::SECRET)->type);

        $this->expectException(SignatureVerificationException::class);
        Webhook::constructEvent($payload, self::header($payload, time() - 3600), self::SECRET);
    }

    public function testASignedBodyThatIsNotJsonIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);
        Webhook::constructEvent('not json', self::header('not json'), self::SECRET, 300, self::NOW);
    }

    public function testASignedJsonThatIsNotAnEventIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);
        Webhook::constructEvent('{"hello":"world"}', self::header('{"hello":"world"}'), self::SECRET, 300, self::NOW);
    }

    public function testAnEmptySecretIsAProgrammingError(): void
    {
        $payload = self::payload();
        $this->expectException(InvalidArgumentException::class);
        Webhook::constructEvent($payload, self::header($payload), '', 300, self::NOW);
    }
}
