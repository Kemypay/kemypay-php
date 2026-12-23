<?php

declare(strict_types=1);

namespace KemyPay\Resource;

use KemyPay\Internal\Data;

/**
 * A payment session, as your server sees it with the secret key (`GET /payment-sessions/{id}`), and as `data` of the
 * `payment_session.*` webhooks.
 *
 * Send only `clientSecret` to the browser (kemypay.js), or redirect the customer to `url` (hosted page).
 */
final class PaymentSession extends ApiResource
{
    public const STATUS_OPEN = 'open';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_CANCELLED = 'cancelled';

    public const METHOD_CRYPTO = 'crypto';
    public const METHOD_MOBILE_MONEY = 'mobile_money';

    /**
     * @param list<string>          $methods
     * @param array<string, string> $metadata
     * @param array<mixed>          $raw
     */
    private function __construct(
        public readonly string $id,
        public readonly string $object,
        /** `open`, `completed`, `expired` or `cancelled`. */
        public readonly string $status,
        /** Decimal string in the unit of the currency, for example `"5000.00"`. Never a float. */
        public readonly string $amount,
        public readonly string $currency,
        public readonly ?string $description,
        /** Methods the customer may use: `crypto`, `mobile_money`. */
        public readonly array $methods,
        public readonly ?string $serviceCode,
        public readonly ?string $reference,
        public readonly ?string $customerEmail,
        public readonly array $metadata,
        public readonly ?string $returnUrl,
        public readonly ?string $cancelUrl,
        /** Send it to the browser or the app. Null once the session is no longer open. */
        public readonly ?string $clientSecret,
        /** Hosted payment page. Null once the session is no longer open. */
        public readonly ?string $url,
        /** How the session was paid; null until it is paid. */
        public readonly ?PaymentSessionPayment $payment,
        /** `test` or `live`. */
        public readonly string $mode,
        /** ISO 8601 date-times, as sent by the API. */
        public readonly ?string $createdAt,
        public readonly string $expiresAt,
        public readonly ?string $completedAt,
        public readonly ?string $cancelledAt,
        public readonly ?string $expiredAt,
        array $raw,
        ?ResponseInfo $lastResponse,
    ) {
        parent::__construct($raw, $lastResponse);
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, ?ResponseInfo $lastResponse = null): self
    {
        $payment = Data::object($data, 'payment');

        return new self(
            Data::string($data, 'id'),
            Data::string($data, 'object', 'payment_session'),
            Data::string($data, 'status'),
            Data::string($data, 'amount'),
            Data::string($data, 'currency'),
            Data::nullableString($data, 'description'),
            Data::stringList($data, 'methods'),
            Data::nullableString($data, 'service_code'),
            Data::nullableString($data, 'reference'),
            Data::nullableString($data, 'customer_email'),
            Data::stringMap($data, 'metadata'),
            Data::nullableString($data, 'return_url'),
            Data::nullableString($data, 'cancel_url'),
            Data::nullableString($data, 'client_secret'),
            Data::nullableString($data, 'url'),
            $payment !== null ? PaymentSessionPayment::fromArray($payment) : null,
            Data::string($data, 'mode'),
            Data::nullableString($data, 'created_at'),
            Data::string($data, 'expires_at'),
            Data::nullableString($data, 'completed_at'),
            Data::nullableString($data, 'cancelled_at'),
            Data::nullableString($data, 'expired_at'),
            $data,
            $lastResponse,
        );
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isLive(): bool
    {
        return $this->mode === 'live';
    }
}
