<?php

declare(strict_types=1);

namespace KemyPay\Tests\Unit;

use KemyPay\Exception\InvalidArgumentException;
use KemyPay\Exception\InvalidRequestException;
use KemyPay\Exception\PermissionException;
use KemyPay\Tests\Fixtures\TestCase;

final class CryptoServiceTest extends TestCase
{
    public function testAssetsList(): void
    {
        $this->http->ok([
            ['currency' => 'USDT', 'network' => 'TRON', 'name' => 'Tether USD (TRC-20)', 'decimals' => 6, 'available' => true, 'testnet' => 'TRON_NILE'],
            ['currency' => 'USDC', 'network' => 'BASE', 'name' => 'USD Coin (Base)', 'decimals' => 6, 'available' => false, 'testnet' => 'BASE_SEPOLIA'],
        ]);
        $assets = $this->client()->cryptoAssets->list();

        self::assertSame('https://api.kemypay.com/v1/crypto/assets', (string) $this->http->last()->getUri());
        self::assertCount(2, $assets);
        self::assertSame('USDT:TRON', $assets[0]->pair());
        self::assertSame(6, $assets[0]->decimals);
        self::assertTrue($assets[0]->available);
        self::assertSame('TRON_NILE', $assets[0]->testnet);
        self::assertFalse($assets[1]->available);
    }

    public function testCreatePayment(): void
    {
        $this->http->ok(self::cryptoPayment(), 201);
        $payment = $this->client()->cryptoPayments->create([
            'amount' => '25.00',
            'currency' => 'USDT',
            'network' => 'TRON',
            'order_id' => 'order-2026-12-20-0001',
            'expires_in_minutes' => 30,
            'underpaid_tolerance_percent' => '0.5',
        ]);

        self::assertSame('https://api.kemypay.com/v1/crypto/payments', (string) $this->http->last()->getUri());
        self::assertSame(
            ['amount' => '25.00', 'currency' => 'USDT', 'network' => 'TRON', 'order_id' => 'order-2026-12-20-0001', 'expires_in_minutes' => 30, 'underpaid_tolerance_percent' => '0.5'],
            $this->http->lastBody(),
        );
        self::assertSame('26.000000', $payment->amountToPay);
        self::assertSame('TQx8sV3mKp2nR7wYc4bJ6dF9eH1gL5aZt', $payment->address);
        self::assertNull($payment->memo);
        self::assertNull($payment->transfers);
        self::assertFalse($payment->isPaid());
        self::assertSame(201, $payment->lastResponse()?->httpStatus);
    }

    public function testTonPaymentHasAMemo(): void
    {
        $this->http->ok(self::cryptoPayment(['currency' => 'TON', 'network' => 'TON', 'memo' => '4821930576']), 201);
        $payment = $this->client()->cryptoPayments->create(['amount' => '3.5', 'currency' => 'TON', 'network' => 'TON', 'order_id' => 'o-1']);
        self::assertSame('4821930576', $payment->memo);
    }

    public function testToleranceMustBeAString(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('underpaid_tolerance_percent');
        $this->client()->cryptoPayments->create(['amount' => '25.00', 'currency' => 'USDT', 'network' => 'TRON', 'order_id' => 'o', 'underpaid_tolerance_percent' => 0.5]);
    }

    public function testOrderIdReusedWithAnotherAmount(): void
    {
        $this->http->error(409, 'VALIDATION_ERROR', 'This order_id was already used with another amount.', ['order_id' => 'order-1']);
        $this->expectException(InvalidRequestException::class);
        $this->client()->cryptoPayments->create(['amount' => '26.00', 'currency' => 'USDT', 'network' => 'TRON', 'order_id' => 'order-1']);
    }

    public function testLiveCryptoNotOpen(): void
    {
        $this->http->error(403, 'FORBIDDEN', 'Live crypto payments are not open for your account yet.');
        $this->expectException(PermissionException::class);
        $this->client()->cryptoPayments->create(['amount' => '26.00', 'currency' => 'USDT', 'network' => 'TRON', 'order_id' => 'order-1']);
    }

    public function testRetrieveWithTransfersAndHistory(): void
    {
        $this->http->ok(self::cryptoPayment([
            'status' => 'paid',
            'is_final' => true,
            'amount_received' => '26.000000',
            'transfers' => [
                ['txid' => '7c1e5b0f', 'amount' => '26.000000', 'from' => 'TJr6pYq8', 'block' => 73378782, 'status' => 'confirmed', 'at' => '2026-12-20T10:04:00+00:00', 'counted' => true],
                ['txid' => '9a9a', 'amount' => '1.000000', 'from' => 'TJr6pYq8', 'block' => 73378790, 'status' => 'confirmed', 'at' => '2026-12-20T10:05:00+00:00', 'counted' => false],
            ],
            'history' => [
                ['from' => null, 'to' => 'created', 'at' => '2026-12-20T10:00:00+00:00'],
                ['from' => 'created', 'to' => 'paid', 'at' => '2026-12-20T10:04:12+00:00'],
            ],
        ]));
        $payment = $this->client()->cryptoPayments->retrieve('019b3c2e-7a41-7d10-9c3e-5f2a8b6d1e40');

        self::assertSame('https://api.kemypay.com/v1/crypto/payments/019b3c2e-7a41-7d10-9c3e-5f2a8b6d1e40', (string) $this->http->last()->getUri());
        self::assertTrue($payment->isPaid());
        self::assertTrue($payment->isFinal);
        self::assertNotNull($payment->transfers);
        self::assertCount(2, $payment->transfers);
        self::assertSame(73378782, $payment->transfers[0]->block);
        self::assertTrue($payment->transfers[0]->counted);
        self::assertFalse($payment->transfers[1]->counted);
        self::assertNotNull($payment->history);
        self::assertNull($payment->history[0]->from);
        self::assertSame('paid', $payment->history[1]->to);
    }

    public function testListWithCursor(): void
    {
        $this->http->ok([self::cryptoPayment()], 200, ['next_cursor' => '019b3c2e-0000-7d10-9c3e-5f2a8b6d1e40']);
        $page = $this->client()->cryptoPayments->list(['status' => 'paid', 'limit' => 1]);
        self::assertSame('https://api.kemypay.com/v1/crypto/payments?status=paid&limit=1', (string) $this->http->last()->getUri());
        self::assertCount(1, $page);
        self::assertTrue($page->hasMore());
        self::assertSame('019b3c2e-0000-7d10-9c3e-5f2a8b6d1e40', $page->nextCursor);
    }

    public function testIterateFollowsTheCursorPageAfterPage(): void
    {
        $this->http
            ->ok([self::cryptoPayment(['id' => 'a']), self::cryptoPayment(['id' => 'b'])], 200, ['next_cursor' => 'cur-1'])
            ->ok([self::cryptoPayment(['id' => 'c'])], 200, ['next_cursor' => null]);

        $ids = [];
        foreach ($this->client()->cryptoPayments->iterate(['limit' => 2]) as $payment) {
            $ids[] = $payment->id;
        }
        self::assertSame(['a', 'b', 'c'], $ids);
        self::assertSame('https://api.kemypay.com/v1/crypto/payments?limit=2', (string) $this->http->requests[0]->getUri());
        self::assertSame('https://api.kemypay.com/v1/crypto/payments?limit=2&cursor=cur-1', (string) $this->http->requests[1]->getUri());
    }

    public function testCancel(): void
    {
        $this->http->ok(self::cryptoPayment(['status' => 'cancelled', 'is_final' => true]));
        $payment = $this->client()->cryptoPayments->cancel('019b3c2e-7a41-7d10-9c3e-5f2a8b6d1e40');
        self::assertSame('POST', $this->http->last()->getMethod());
        self::assertStringEndsWith('/crypto/payments/019b3c2e-7a41-7d10-9c3e-5f2a8b6d1e40/cancel', (string) $this->http->last()->getUri());
        self::assertSame('cancelled', $payment->status);
    }

    public function testCancelAfterMoneyArrivedIsRefused(): void
    {
        $this->http->error(409, 'VALIDATION_ERROR', 'Only a payment with nothing received yet can be cancelled.');
        $this->expectException(InvalidRequestException::class);
        $this->client()->cryptoPayments->cancel('019b3c2e-7a41-7d10-9c3e-5f2a8b6d1e40');
    }
}
