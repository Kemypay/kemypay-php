<?php

declare(strict_types=1);

namespace KemyPay\Service;

use KemyPay\Resource\MobileMoneyCollection;
use KemyPay\Resource\Page;

/**
 * Mobile money payments: your customer gets a prompt on their phone and confirms with their PIN. The result arrives by
 * webhook (`mobile_money.collection.completed` or `.failed`).
 *
 * @see https://docs.kemypay.com/guides/collections
 */
final class MobileMoneyCollectionService extends AbstractService
{
    /**
     * Requests a payment (`POST /mobile-money/collections`).
     *
     * `reference` makes the call safe to retry: the same request again returns the same payment (HTTP 200), your
     * customer is never charged twice. Returns the payment in status `processing` (or `pending`).
     *
     * @param array{
     *     service: string,
     *     amount: string,
     *     currency: string,
     *     phone_number: string,
     *     reference: string,
     *     country?: string,
     *     operator?: string,
     *     fee_bearer?: 'merchant'|'customer',
     *     description?: string,
     *     metadata?: array<string, string>,
     *     webhook_url?: string,
     *     callback_url?: string,
     * }|array<string, mixed> $params
     * @param array{request_id?: string} $options
     */
    public function create(array $params, array $options = []): MobileMoneyCollection
    {
        $response = $this->requestor->request('POST', '/mobile-money/collections', null, self::params($params), $options);

        return MobileMoneyCollection::fromArray($response->object(), $response->info);
    }

    /**
     * Reads a payment and its current status (`GET /mobile-money/collections/{code}`). Prefer webhooks to polling.
     *
     * @param array{request_id?: string} $options
     */
    public function retrieve(string $code, array $options = []): MobileMoneyCollection
    {
        $response = $this->requestor->request('GET', '/mobile-money/collections/' . self::id($code, 'mobile money payment code'), null, null, $options);

        return MobileMoneyCollection::fromArray($response->object(), $response->info);
    }

    /**
     * Lists your payments, newest first, in the mode of your key (`GET /mobile-money/collections`).
     *
     * @param array{service?: string, status?: 'pending'|'processing'|'completed'|'failed', page?: int, limit?: int}|array<string, mixed> $params
     * @param array{request_id?: string} $options
     *
     * @return Page<MobileMoneyCollection>
     */
    public function list(array $params = [], array $options = []): Page
    {
        $response = $this->requestor->request('GET', '/mobile-money/collections', self::query($params), null, $options);
        $items = array_map(static fn (array $d): MobileMoneyCollection => MobileMoneyCollection::fromArray($d), $response->objects());

        return Page::fromPagination($items, $response->pagination, $response->info);
    }
}
