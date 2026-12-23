<?php

declare(strict_types=1);

namespace KemyPay\Resource;

use KemyPay\Internal\Data;

/**
 * A mobile money payment (`/mobile-money/collections`), and `data` of the `mobile_money.collection.*` webhooks.
 */
final class MobileMoneyCollection extends ApiResource
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    /**
     * @param array<string, string> $metadata
     * @param array<mixed>          $raw
     */
    private function __construct(
        public readonly string $code,
        /** Your unique reference. */
        public readonly string $reference,
        public readonly string $serviceCode,
        /** `pending`, `processing`, `completed` or `failed`. */
        public readonly string $status,
        /** ISO 3166-1 alpha-3, for example `CMR`. */
        public readonly string $country,
        /** Operator code, for example `MTN_CMR`. */
        public readonly string $operator,
        public readonly string $phoneNumber,
        public readonly string $currency,
        /** The value of the goods you sent (decimal string). */
        public readonly string $value,
        /** What the customer pays. */
        public readonly string $amount,
        public readonly string $fee,
        /** `merchant` or `customer`. */
        public readonly string $feeBearer,
        /** Credited to the balance of the service when the payment succeeds. */
        public readonly string $netAmount,
        public readonly ?string $description,
        public readonly array $metadata,
        /** Why it failed, for example `payment_not_approved`, `insufficient_balance`. Null unless failed. */
        public readonly ?string $failureCode,
        public readonly ?string $failureMessage,
        /** Reference of the transaction at the operator, once paid. */
        public readonly ?string $operatorTransactionId,
        public readonly ?string $callbackUrl,
        /** Code of the payment link this payment comes from, or null. */
        public readonly ?string $paymentLink,
        public readonly string $createdAt,
        public readonly ?string $completedAt,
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
        return new self(
            Data::string($data, 'code'),
            Data::string($data, 'reference'),
            Data::string($data, 'service_code'),
            Data::string($data, 'status'),
            Data::string($data, 'country'),
            Data::string($data, 'operator'),
            Data::string($data, 'phone_number'),
            Data::string($data, 'currency'),
            Data::string($data, 'value'),
            Data::string($data, 'amount'),
            Data::string($data, 'fee'),
            Data::string($data, 'fee_bearer'),
            Data::string($data, 'net_amount'),
            Data::nullableString($data, 'description'),
            Data::stringMap($data, 'metadata'),
            Data::nullableString($data, 'failure_code'),
            Data::nullableString($data, 'failure_message'),
            Data::nullableString($data, 'operator_transaction_id'),
            Data::nullableString($data, 'callback_url'),
            Data::nullableString($data, 'payment_link'),
            Data::string($data, 'created_at'),
            Data::nullableString($data, 'completed_at'),
            $data,
            $lastResponse,
        );
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }
}
