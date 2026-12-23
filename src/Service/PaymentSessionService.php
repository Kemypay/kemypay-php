<?php

declare(strict_types=1);

namespace KemyPay\Service;

use KemyPay\Resource\Page;
use KemyPay\Resource\PaymentSession;

/**
 * Payment sessions: one payment, paid by crypto (worldwide) or mobile money, on your own page with kemypay.js or on
 * the KemyPay hosted page. Server side, secret key.
 *
 * @see https://docs.kemypay.com/guides/payment-sessions
 */
final class PaymentSessionService extends AbstractService
{
    /**
     * Creates a payment session (`POST /payment-sessions`), payable for 15 minutes.
     *
     * `amount` (decimal string) and `currency` are required. `reference` makes the call idempotent: the same
     * reference with the same body returns the same session (HTTP 200); with a different body, IdempotencyException.
     * Leave `methods` out to offer crypto and mobile money, or send `['crypto']` / `['mobile_money']`.
     *
     * @param array{
     *     amount: string,
     *     currency: string,
     *     reference?: string,
     *     methods?: list<'crypto'|'mobile_money'>,
     *     service?: string,
     *     description?: string,
     *     return_url?: string,
     *     cancel_url?: string,
     *     customer_email?: string,
     *     metadata?: array<string, string>,
     * }|array<string, mixed> $params
     * @param array{request_id?: string} $options
     */
    public function create(array $params, array $options = []): PaymentSession
    {
        $response = $this->requestor->request('POST', '/payment-sessions', null, self::params($params), $options);

        return PaymentSession::fromArray($response->object(), $response->info);
    }

    /**
     * Reads a session with its status up to date (`GET /payment-sessions/{id}`). Use it as a safety net next to the
     * `payment_session.completed` webhook, never the browser's word alone.
     *
     * @param array{request_id?: string} $options
     */
    public function retrieve(string $id, array $options = []): PaymentSession
    {
        $response = $this->requestor->request('GET', '/payment-sessions/' . self::id($id, 'payment session id'), null, null, $options);

        return PaymentSession::fromArray($response->object(), $response->info);
    }

    /**
     * Cancels an open session (`POST /payment-sessions/{id}/cancel`). A session that is no longer open:
     * InvalidRequestException `PAYMENT_SESSION_CLOSED`. A mobile money request already on the customer's phone can
     * still be approved: money received always counts.
     *
     * @param array{request_id?: string} $options
     */
    public function cancel(string $id, array $options = []): PaymentSession
    {
        $response = $this->requestor->request('POST', '/payment-sessions/' . self::id($id, 'payment session id') . '/cancel', null, null, $options);

        return PaymentSession::fromArray($response->object(), $response->info);
    }

    /**
     * Lists your sessions, newest first, in the mode of your key (`GET /payment-sessions`).
     *
     * @param array{status?: 'open'|'completed'|'expired'|'cancelled', page?: int, limit?: int}|array<string, mixed> $params
     * @param array{request_id?: string} $options
     *
     * @return Page<PaymentSession>
     */
    public function list(array $params = [], array $options = []): Page
    {
        $response = $this->requestor->request('GET', '/payment-sessions', self::query($params), null, $options);
        $items = array_map(static fn (array $d): PaymentSession => PaymentSession::fromArray($d), $response->objects());

        return Page::fromPagination($items, $response->pagination, $response->info);
    }
}
