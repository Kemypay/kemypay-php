<?php

declare(strict_types=1);

namespace KemyPay\Resource;

use KemyPay\Internal\Data;

/**
 * A webhook event, returned by {@see \KemyPay\Webhook::constructEvent()} once its signature is verified.
 *
 * - `payment_session.*`         data is a payment session   → {@see paymentSession()}
 * - `crypto.payment.*`          data is a crypto payment    → {@see cryptoPayment()}
 * - `mobile_money.collection.*` data is a mobile money payment → {@see mobileMoneyCollection()}
 *
 * The event `id` is the same on every retry: store it and process each event once. Always check {@see isLive()}
 * before delivering a real order.
 */
final class Event extends ApiResource
{
    /**
     * @param array<mixed> $data
     * @param array<mixed> $raw
     */
    private function __construct(
        /** Stable id (`evt_…`): the same on every retry. */
        public readonly string $id,
        /** For example `payment_session.completed`, `crypto.payment.paid`, `mobile_money.collection.completed`. */
        public readonly string $type,
        public readonly string $createdAt,
        /** `test` or `live`. Never deliver a real order on a `test` event. */
        public readonly string $mode,
        /** The object of the event, as an array. */
        public readonly array $data,
        array $raw,
    ) {
        parent::__construct($raw);
    }

    /**
     * @param array<mixed> $event
     */
    public static function fromArray(array $event): self
    {
        return new self(
            Data::string($event, 'id'),
            Data::string($event, 'type'),
            Data::string($event, 'created_at'),
            Data::string($event, 'mode'),
            Data::object($event, 'data') ?? [],
            $event,
        );
    }

    public function isLive(): bool
    {
        return $this->mode === 'live';
    }

    /** The payment session of a `payment_session.*` event, else null. */
    public function paymentSession(): ?PaymentSession
    {
        return str_starts_with($this->type, 'payment_session.') ? PaymentSession::fromArray($this->data) : null;
    }

    /** The crypto payment of a `crypto.payment.*` event, else null. */
    public function cryptoPayment(): ?CryptoPayment
    {
        return str_starts_with($this->type, 'crypto.payment.') ? CryptoPayment::fromArray($this->data) : null;
    }

    /** The mobile money payment of a `mobile_money.collection.*` event, else null. */
    public function mobileMoneyCollection(): ?MobileMoneyCollection
    {
        return str_starts_with($this->type, 'mobile_money.collection.') ? MobileMoneyCollection::fromArray($this->data) : null;
    }
}
