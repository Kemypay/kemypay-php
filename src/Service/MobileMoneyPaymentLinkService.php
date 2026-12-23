<?php

declare(strict_types=1);

namespace KemyPay\Service;

use KemyPay\Resource\MobileMoneyPaymentLink;
use KemyPay\Resource\Page;

/**
 * Mobile money payment links: a page for a fixed amount to share (WhatsApp, SMS, email), paid once, valid 24 hours.
 *
 * @see https://docs.kemypay.com/guides/payment-links
 */
final class MobileMoneyPaymentLinkService extends AbstractService
{
    /**
     * Creates a payment link (`POST /mobile-money/payment-links`). Share its `url`.
     *
     * @param array{
     *     service: string,
     *     amount: string,
     *     currency: string,
     *     description: string,
     *     country?: string,
     *     reference?: string,
     *     fee_bearer?: 'merchant'|'customer',
     *     customer_email?: string,
     *     customer_name?: string,
     *     notify_customer?: bool,
     *     callback_url?: string,
     *     metadata?: array<string, string>,
     * }|array<string, mixed> $params
     * @param array{request_id?: string} $options
     */
    public function create(array $params, array $options = []): MobileMoneyPaymentLink
    {
        $response = $this->requestor->request('POST', '/mobile-money/payment-links', null, self::params($params), $options);

        return MobileMoneyPaymentLink::fromArray($response->object(), $response->info);
    }

    /**
     * Reads a link, its status and, once paid, the payment (`GET /mobile-money/payment-links/{code}`).
     *
     * @param array{request_id?: string} $options
     */
    public function retrieve(string $code, array $options = []): MobileMoneyPaymentLink
    {
        $response = $this->requestor->request('GET', '/mobile-money/payment-links/' . self::id($code, 'payment link code'), null, null, $options);

        return MobileMoneyPaymentLink::fromArray($response->object(), $response->info);
    }

    /**
     * Closes an `active` link at once: the page refuses any new payment (`POST /mobile-money/payment-links/{code}/disable`).
     *
     * @param array{request_id?: string} $options
     */
    public function disable(string $code, array $options = []): MobileMoneyPaymentLink
    {
        $response = $this->requestor->request('POST', '/mobile-money/payment-links/' . self::id($code, 'payment link code') . '/disable', null, null, $options);

        return MobileMoneyPaymentLink::fromArray($response->object(), $response->info);
    }

    /**
     * Lists your links, newest first, in the mode of your key (`GET /mobile-money/payment-links`).
     *
     * @param array{service?: string, status?: 'active'|'paid'|'expired'|'disabled', page?: int, limit?: int}|array<string, mixed> $params
     * @param array{request_id?: string} $options
     *
     * @return Page<MobileMoneyPaymentLink>
     */
    public function list(array $params = [], array $options = []): Page
    {
        $response = $this->requestor->request('GET', '/mobile-money/payment-links', self::query($params), null, $options);
        $items = array_map(static fn (array $d): MobileMoneyPaymentLink => MobileMoneyPaymentLink::fromArray($d), $response->objects());

        return Page::fromPagination($items, $response->pagination, $response->info);
    }
}
