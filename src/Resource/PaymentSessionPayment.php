<?php

declare(strict_types=1);

namespace KemyPay\Resource;

use KemyPay\Internal\Data;

/**
 * How a payment session was paid (`payment` of the session).
 */
final class PaymentSessionPayment extends ApiResource
{
    /**
     * @param array<mixed> $raw
     */
    private function __construct(
        /** `crypto` or `mobile_money`. */
        public readonly string $method,
        /** Mobile money: the code of the payment, as in GET /mobile-money/collections/{code}. */
        public readonly ?string $mobileMoneyPayment,
        /** Crypto: final status of the crypto payment (`paid`, `paid_over`, `wrong_amount`, `paid_late`). */
        public readonly ?string $cryptoStatus,
        array $raw,
    ) {
        parent::__construct($raw);
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Data::string($data, 'method'),
            Data::nullableString($data, 'mobile_money_payment'),
            Data::nullableString($data, 'crypto_status'),
            $data,
        );
    }

    /**
     * True when the full amount was received: any mobile money payment, or a crypto payment `paid` / `paid_over`.
     * `wrong_amount` (less than asked) and `paid_late` also complete the session: decide yourself what to deliver.
     */
    public function isFullyPaid(): bool
    {
        if ($this->method === PaymentSession::METHOD_CRYPTO) {
            return in_array($this->cryptoStatus, ['paid', 'paid_over'], true);
        }

        return $this->method === PaymentSession::METHOD_MOBILE_MONEY;
    }
}
