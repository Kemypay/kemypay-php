<?php

declare(strict_types=1);

namespace KemyPay\Tests\Unit;

use KemyPay\Exception\InvalidArgumentException;
use KemyPay\Exception\InvalidRequestException;
use KemyPay\Resource\PaymentSession;
use KemyPay\Tests\Fixtures\TestCase;

final class PaymentSessionServiceTest extends TestCase
{
    public function testCreateSendsTheBodyAsJsonAndReturnsATypedSession(): void
    {
        $this->http->ok(self::session(), 201);
        $session = $this->client()->paymentSessions->create([
            'amount' => '49.00',
            'currency' => 'USD',
            'reference' => 'order-1042',
            'methods' => ['crypto', 'mobile_money'],
            'description' => 'Acme Pro, 1 year',
            'return_url' => 'https://shop.example.com/orders/1042/thanks',
            'metadata' => ['order_id' => '1042'],
        ]);

        $request = $this->http->last();
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api.kemypay.com/v1/payment-sessions', (string) $request->getUri());
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame('49.00', $this->http->lastBody()['amount']);
        self::assertSame(['crypto', 'mobile_money'], $this->http->lastBody()['methods']);
        self::assertStringContainsString('"return_url":"https://shop.example.com/orders/1042/thanks"', (string) $request->getBody());

        self::assertInstanceOf(PaymentSession::class, $session);
        self::assertSame('6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10', $session->id);
        self::assertSame('49.00', $session->amount);
        self::assertSame(['crypto', 'mobile_money'], $session->methods);
        self::assertSame(['order_id' => '1042'], $session->metadata);
        self::assertNotNull($session->clientSecret);
        self::assertTrue($session->isOpen());
        self::assertFalse($session->isLive());
        self::assertNull($session->payment);
        self::assertSame(201, $session->lastResponse()?->httpStatus);
        self::assertFalse($session->lastResponse()->isReplay());
        self::assertSame('a4f8e2c1b3d97056', $session->lastResponse()->requestId);
    }

    public function testSameReferenceReturnsTheExistingSessionWith200(): void
    {
        $this->http->ok(self::session(), 200);
        $session = $this->client()->paymentSessions->create(['amount' => '49.00', 'currency' => 'USD', 'reference' => 'order-1042']);
        self::assertTrue($session->lastResponse()?->isReplay());
    }

    public function testAFloatAmountIsRefusedBeforeAnyCall(): void
    {
        try {
            $this->client()->paymentSessions->create(['amount' => 49.0, 'currency' => 'USD']);
            self::fail('Expected an exception.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('decimal string', $e->getMessage());
        }
        self::assertSame([], $this->http->requests);
    }

    public function testAnIntegerAmountIsRefusedToo(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->client()->paymentSessions->create(['amount' => 5000, 'currency' => 'XAF']);
    }

    public function testAFloatHiddenInMetadataIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('metadata.total');
        $this->client()->paymentSessions->create(['amount' => '1.00', 'currency' => 'USD', 'metadata' => ['total' => 1.5]]);
    }

    public function testRetrieveReadsThePaidSession(): void
    {
        $this->http->ok(self::session([
            'status' => 'completed',
            'client_secret' => null,
            'url' => null,
            'payment' => ['method' => 'crypto', 'mobile_money_payment' => null, 'crypto_status' => 'paid_over'],
            'completed_at' => '2026-12-22T10:07:40+00:00',
        ]));
        $session = $this->client()->paymentSessions->retrieve('6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10');

        self::assertSame('GET', $this->http->last()->getMethod());
        self::assertSame('https://api.kemypay.com/v1/payment-sessions/6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10', (string) $this->http->last()->getUri());
        self::assertTrue($session->isCompleted());
        self::assertNull($session->clientSecret);
        self::assertNotNull($session->payment);
        self::assertSame('crypto', $session->payment->method);
        self::assertSame('paid_over', $session->payment->cryptoStatus);
        self::assertTrue($session->payment->isFullyPaid());
    }

    public function testWrongAmountCompletesTheSessionButIsNotFullyPaid(): void
    {
        $this->http->ok(self::session(['status' => 'completed', 'payment' => ['method' => 'crypto', 'crypto_status' => 'wrong_amount']]));
        $session = $this->client()->paymentSessions->retrieve('6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10');
        self::assertFalse($session->payment?->isFullyPaid());
    }

    public function testIdsAreEncodedInThePath(): void
    {
        $this->http->ok(self::session());
        $this->client()->paymentSessions->retrieve('../crypto/assets?x=1');
        self::assertSame('https://api.kemypay.com/v1/payment-sessions/..%2Fcrypto%2Fassets%3Fx%3D1', (string) $this->http->last()->getUri());
    }

    public function testAnEmptyIdIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->client()->paymentSessions->retrieve('  ');
    }

    public function testCancel(): void
    {
        $this->http->ok(self::session(['status' => 'cancelled', 'client_secret' => null, 'url' => null]));
        $session = $this->client()->paymentSessions->cancel('6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10');
        self::assertSame('POST', $this->http->last()->getMethod());
        self::assertStringEndsWith('/payment-sessions/6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10/cancel', (string) $this->http->last()->getUri());
        self::assertSame('', (string) $this->http->last()->getBody());
        self::assertSame(PaymentSession::STATUS_CANCELLED, $session->status);
    }

    public function testCancellingAClosedSessionThrowsWithTheStatus(): void
    {
        $this->http->error(409, 'PAYMENT_SESSION_CLOSED', 'This payment session is completed.', ['status' => 'completed']);
        try {
            $this->client()->paymentSessions->cancel('6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10');
            self::fail('Expected an exception.');
        } catch (InvalidRequestException $e) {
            self::assertSame('PAYMENT_SESSION_CLOSED', $e->getErrorCode());
            self::assertSame(['status' => 'completed'], $e->getDetails());
            self::assertSame(409, $e->getHttpStatus());
        }
    }

    public function testListWithFiltersAndPagination(): void
    {
        $this->http->ok([self::session(), self::session(['id' => 'second'])], 200, ['page' => 1, 'limit' => 2, 'total' => 3, 'pages' => 2]);
        $page = $this->client()->paymentSessions->list(['status' => 'open', 'limit' => 2]);

        self::assertSame('https://api.kemypay.com/v1/payment-sessions?status=open&limit=2', (string) $this->http->last()->getUri());
        self::assertCount(2, $page);
        self::assertSame(3, $page->total);
        self::assertTrue($page->hasMore());
        self::assertSame(2, $page->nextPage());
        $ids = [];
        foreach ($page as $session) {
            $ids[] = $session->id;
        }
        self::assertSame(['6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10', 'second'], $ids);
    }

    public function testRawArrayStaysAvailableForNewFields(): void
    {
        $this->http->ok(self::session(['brand_new_field' => 'value']));
        $session = $this->client()->paymentSessions->retrieve('6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10');
        self::assertSame('value', $session->toArray()['brand_new_field']);
        self::assertSame('value', $session['brand_new_field']);
        self::assertTrue(isset($session['amount']));
        self::assertNull($session['missing']);
        self::assertSame($session->toArray(), json_decode((string) json_encode($session), true));

        $this->expectException(\LogicException::class);
        $session['amount'] = '1.00';
    }
}
