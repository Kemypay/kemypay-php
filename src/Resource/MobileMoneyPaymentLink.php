<?php

declare(strict_types=1);

namespace KemyPay\Resource;

use KemyPay\Internal\Data;

/**
 * A mobile money payment link (`/mobile-money/payment-links`): a page for a fixed amount, paid once, valid 24 hours.
 */
final class MobileMoneyPaymentLink extends ApiResource
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_PAID = 'paid';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_DISABLED = 'disabled';

    /**
     * @param array<string, string> $metadata
     * @param array<mixed>          $raw
     */
    private function __construct(
        public readonly string $code,
        /** The page to share with your customer. */
        public readonly string $url,
        public readonly string $serviceCode,
        /** `active`, `paid`, `expired` (after 24 hours) or `disabled`. */
        public readonly string $status,
        public readonly string $amount,
        public readonly string $currency,
        public readonly ?string $country,
        public readonly string $description,
        public readonly ?string $reference,
        public readonly string $feeBearer,
        public readonly ?string $customerEmail,
        public readonly ?string $customerName,
        public readonly bool $notifyCustomer,
        public readonly ?string $callbackUrl,
        public readonly array $metadata,
        /** Payment attempts made on the page. */
        public readonly int $attempts,
        /** The successful payment, once the link is paid. */
        public readonly ?MobileMoneyCollection $payment,
        public readonly string $createdAt,
        public readonly string $expiresAt,
        public readonly ?string $paidAt,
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
            Data::string($data, 'code'),
            Data::string($data, 'url'),
            Data::string($data, 'service_code'),
            Data::string($data, 'status'),
            Data::string($data, 'amount'),
            Data::string($data, 'currency'),
            Data::nullableString($data, 'country'),
            Data::string($data, 'description'),
            Data::nullableString($data, 'reference'),
            Data::string($data, 'fee_bearer'),
            Data::nullableString($data, 'customer_email'),
            Data::nullableString($data, 'customer_name'),
            Data::bool($data, 'notify_customer'),
            Data::nullableString($data, 'callback_url'),
            Data::stringMap($data, 'metadata'),
            Data::int($data, 'attempts'),
            $payment !== null ? MobileMoneyCollection::fromArray($payment) : null,
            Data::string($data, 'created_at'),
            Data::string($data, 'expires_at'),
            Data::nullableString($data, 'paid_at'),
            $data,
            $lastResponse,
        );
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
