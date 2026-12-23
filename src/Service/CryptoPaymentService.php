<?php

declare(strict_types=1);

namespace KemyPay\Service;

use KemyPay\Resource\CryptoPayment;
use KemyPay\Resource\CursorPage;

/**
 * Crypto payments: a deposit address, the exact amount to send and a hosted page, with signed webhooks at every step.
 *
 * @see https://docs.kemypay.com/guides/crypto/create-payment
 */
final class CryptoPaymentService extends AbstractService
{
    /**
     * Creates a crypto payment (`POST /crypto/payments`).
     *
     * `amount` is a decimal string in the crypto (never a float, never in wei / sun / satoshi), with at most the
     * `decimals` of the pair. `order_id` makes the call idempotent: the same order_id with the same amount, pair and
     * tolerance returns the existing payment (HTTP 200). On TON, always show `memo` to your customer.
     *
     * @param array{
     *     amount: string,
     *     currency: string,
     *     network: string,
     *     order_id: string,
     *     expires_in_minutes?: int,
     *     underpaid_tolerance_percent?: string,
     * }|array<string, mixed> $params
     * @param array{request_id?: string} $options
     */
    public function create(array $params, array $options = []): CryptoPayment
    {
        $response = $this->requestor->request('POST', '/crypto/payments', null, self::params($params), $options);

        return CryptoPayment::fromArray($response->object(), $response->info);
    }

    /**
     * Reads a payment with its on-chain `transfers` and its status `history` (`GET /crypto/payments/{id}`).
     *
     * @param array{request_id?: string} $options
     */
    public function retrieve(string $id, array $options = []): CryptoPayment
    {
        $response = $this->requestor->request('GET', '/crypto/payments/' . self::id($id, 'crypto payment id'), null, null, $options);

        return CryptoPayment::fromArray($response->object(), $response->info);
    }

    /**
     * Lists your payments, newest first, in the mode of your key (`GET /crypto/payments`). Pass the `nextCursor` of a
     * page as `cursor` for the next one, or use {@see iterate()}.
     *
     * @param array{status?: string, cursor?: string, limit?: int}|array<string, mixed> $params
     * @param array{request_id?: string} $options
     *
     * @return CursorPage<CryptoPayment>
     */
    public function list(array $params = [], array $options = []): CursorPage
    {
        $response = $this->requestor->request('GET', '/crypto/payments', self::query($params), null, $options);
        $items = array_map(static fn (array $d): CryptoPayment => CryptoPayment::fromArray($d), $response->objects());
        $next = $response->pagination['next_cursor'] ?? null;

        return new CursorPage($items, is_string($next) && $next !== '' ? $next : null, $response->info);
    }

    /**
     * Every payment matching the filters, page after page (one call per page, only when you reach it).
     *
     * @param array{status?: string, limit?: int}|array<string, mixed> $params
     *
     * @return \Generator<int, CryptoPayment>
     */
    public function iterate(array $params = []): \Generator
    {
        do {
            $page = $this->list($params);
            foreach ($page as $payment) {
                yield $payment;
            }
            $params['cursor'] = $page->nextCursor;
        } while ($page->nextCursor !== null);
    }

    /**
     * Cancels a payment while nothing was received (`POST /crypto/payments/{id}/cancel`). A payment already cancelled
     * is returned again. Once money is on its way: InvalidRequestException `VALIDATION_ERROR`.
     *
     * @param array{request_id?: string} $options
     */
    public function cancel(string $id, array $options = []): CryptoPayment
    {
        $response = $this->requestor->request('POST', '/crypto/payments/' . self::id($id, 'crypto payment id') . '/cancel', null, null, $options);

        return CryptoPayment::fromArray($response->object(), $response->info);
    }
}
