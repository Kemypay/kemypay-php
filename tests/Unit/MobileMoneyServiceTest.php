<?php

declare(strict_types=1);

namespace KemyPay\Tests\Unit;

use KemyPay\Exception\ApiException;
use KemyPay\Exception\NotFoundException;
use KemyPay\Resource\MobileMoneyPaymentLink;
use KemyPay\Tests\Fixtures\TestCase;

final class MobileMoneyServiceTest extends TestCase
{
    public function testCreateCollection(): void
    {
        $this->http->ok(self::collection(), 201);
        $collection = $this->client()->mobileMoneyCollections->create([
            'service' => '019a8f2e-4c1b-7d3a-9e55-2b6f0c1d8a47',
            'amount' => '1000',
            'currency' => 'XAF',
            'phone_number' => '237670000000',
            'reference' => 'order-2026-10-29-0001',
            'fee_bearer' => 'customer',
        ]);

        self::assertSame('https://api.kemypay.com/v1/mobile-money/collections', (string) $this->http->last()->getUri());
        self::assertSame('1000', $this->http->lastBody()['amount']);
        self::assertSame('processing', $collection->status);
        self::assertSame('1033.00', $collection->amount);
        self::assertSame('1000.00', $collection->netAmount);
        self::assertSame(['user_id' => '42'], $collection->metadata);
        self::assertFalse($collection->isCompleted());
    }

    public function testOperatorClosedIsA503ThatIsNotRetriedForAPost(): void
    {
        $this->http->error(503, 'OPERATION_FAILED', 'ORANGE_CMR is temporarily unavailable for collections.', ['failure_code' => 'operator_unavailable']);
        try {
            $this->client()->mobileMoneyCollections->create(['service' => 's', 'amount' => '1000', 'currency' => 'XAF', 'phone_number' => '237690000000', 'reference' => 'r']);
            self::fail('Expected an exception.');
        } catch (ApiException $e) {
            self::assertSame('OPERATION_FAILED', $e->getErrorCode());
            self::assertSame('operator_unavailable', $e->getDetails()['failure_code']);
        }
        self::assertCount(1, $this->http->requests);
        self::assertSame([], $this->sleeps);
    }

    public function testRetrieveAFailedCollection(): void
    {
        $this->http->ok(self::collection(['status' => 'failed', 'failure_code' => 'payment_not_approved', 'failure_message' => 'The customer did not approve the payment.']));
        $collection = $this->client()->mobileMoneyCollections->retrieve('019a9c41-7e2d-4b8f-a1c3-5d6e7f8a9b0c');
        self::assertSame('https://api.kemypay.com/v1/mobile-money/collections/019a9c41-7e2d-4b8f-a1c3-5d6e7f8a9b0c', (string) $this->http->last()->getUri());
        self::assertTrue($collection->isFailed());
        self::assertSame('payment_not_approved', $collection->failureCode);
    }

    public function testRetrieveUnknownCollection(): void
    {
        $this->http->error(404, 'RESOURCE_NOT_FOUND', 'No payment with this code.');
        $this->expectException(NotFoundException::class);
        $this->client()->mobileMoneyCollections->retrieve('nope');
    }

    public function testListCollections(): void
    {
        $this->http->ok([self::collection()], 200, ['page' => 2, 'limit' => 20, 'total' => 21, 'pages' => 2]);
        $page = $this->client()->mobileMoneyCollections->list(['status' => 'completed', 'page' => 2]);
        self::assertSame('https://api.kemypay.com/v1/mobile-money/collections?status=completed&page=2', (string) $this->http->last()->getUri());
        self::assertFalse($page->hasMore());
        self::assertNull($page->nextPage());
    }

    public function testPaymentLinkCreateRetrieveDisable(): void
    {
        $link = [
            'code' => '8d12edd8-7996-49cf-8de0-45456820a30e',
            'url' => 'https://kemypay.com/pay/8d12edd8-7996-49cf-8de0-45456820a30e',
            'service_code' => '019a8f2e-4c1b-7d3a-9e55-2b6f0c1d8a47',
            'status' => 'active',
            'amount' => '5000.00',
            'currency' => 'XAF',
            'country' => null,
            'description' => 'Order 1042: 2 pairs of shoes',
            'reference' => 'INV-1042',
            'fee_bearer' => 'merchant',
            'customer_email' => null,
            'customer_name' => null,
            'notify_customer' => false,
            'callback_url' => null,
            'metadata' => ['order_id' => '1042'],
            'attempts' => 0,
            'payment' => null,
            'created_at' => '2026-11-02T10:00:00+00:00',
            'expires_at' => '2026-11-03T10:00:00+00:00',
            'paid_at' => null,
        ];
        $this->http
            ->ok($link, 201)
            ->ok(['status' => 'paid', 'attempts' => 1, 'payment' => self::collection(['status' => 'completed', 'payment_link' => $link['code']]), 'paid_at' => '2026-11-02T10:03:00+00:00'] + $link)
            ->ok(['status' => 'disabled'] + $link);
        $client = $this->client();

        $created = $client->mobileMoneyPaymentLinks->create([
            'service' => '019a8f2e-4c1b-7d3a-9e55-2b6f0c1d8a47',
            'amount' => '5000',
            'currency' => 'XAF',
            'description' => 'Order 1042: 2 pairs of shoes',
            'reference' => 'INV-1042',
            'notify_customer' => false,
        ]);
        self::assertSame('https://api.kemypay.com/v1/mobile-money/payment-links', (string) $this->http->last()->getUri());
        self::assertFalse($this->http->lastBody()['notify_customer']);
        self::assertTrue($created->isActive());
        self::assertSame('https://kemypay.com/pay/8d12edd8-7996-49cf-8de0-45456820a30e', $created->url);

        $paid = $client->mobileMoneyPaymentLinks->retrieve($created->code);
        self::assertSame(MobileMoneyPaymentLink::STATUS_PAID, $paid->status);
        self::assertNotNull($paid->payment);
        self::assertTrue($paid->payment->isCompleted());
        self::assertSame($created->code, $paid->payment->paymentLink);

        $disabled = $client->mobileMoneyPaymentLinks->disable($created->code);
        self::assertSame('POST', $this->http->last()->getMethod());
        self::assertStringEndsWith('/mobile-money/payment-links/8d12edd8-7996-49cf-8de0-45456820a30e/disable', (string) $this->http->last()->getUri());
        self::assertSame('disabled', $disabled->status);
    }

    public function testListPaymentLinks(): void
    {
        $this->http->ok([], 200, ['page' => 1, 'limit' => 20, 'total' => 0, 'pages' => 0]);
        $page = $this->client()->mobileMoneyPaymentLinks->list(['status' => 'active']);
        self::assertSame('https://api.kemypay.com/v1/mobile-money/payment-links?status=active', (string) $this->http->last()->getUri());
        self::assertCount(0, $page);
    }
}
