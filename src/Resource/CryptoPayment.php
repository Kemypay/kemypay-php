<?php

declare(strict_types=1);

namespace KemyPay\Resource;

use KemyPay\Internal\Data;

/**
 * A crypto payment (`/crypto/payments`), and `data` of the `crypto.payment.*` webhooks.
 *
 * Your customer sends exactly `amountToPay` (`amount` + `networkFee`) of `currency` on `network` to `address` (and,
 * on TON, puts `memo` in the comment of the transfer), or pays on the hosted page `checkoutUrl`.
 */
final class CryptoPayment extends ApiResource
{
    /** Statuses after which you can deliver: the full amount arrived in time. */
    public const PAID_STATUSES = ['paid', 'paid_over'];

    /**
     * @param list<CryptoTransfer>|null     $transfers
     * @param list<CryptoStatusChange>|null $history
     * @param array<mixed>                  $raw
     */
    private function __construct(
        public readonly string $id,
        /** Your unique reference. */
        public readonly string $orderId,
        public readonly ?string $serviceCode,
        public readonly ?string $linkId,
        /** `created`, `seen`, `accepted`, `wrong_amount_waiting`, `paid`, `paid_over`, `wrong_amount`, `paid_late`, `expired`, `cancelled`, `under_review`. */
        public readonly string $status,
        /** True once the payment is closed. Late money can still change the status. */
        public readonly bool $isFinal,
        public readonly string $currency,
        public readonly string $network,
        public readonly string $address,
        /** TON only: the comment your customer must put in the transfer. Null on other networks. */
        public readonly ?string $memo,
        /** The price you asked for (decimal string). */
        public readonly string $amount,
        /** Network fee, paid by your customer. */
        public readonly string $networkFee,
        /** What your customer must send: `amount` + `networkFee`. */
        public readonly string $amountToPay,
        public readonly string $amountReceived,
        /** KemyPay fee taken so far. */
        public readonly string $fee,
        /** Part of `networkFee` taken so far. */
        public readonly string $networkFeeCharged,
        public readonly string $underpaidTolerancePercent,
        public readonly string $expiresAt,
        public readonly ?string $paidAt,
        public readonly string $createdAt,
        /** Hosted payment page of this payment. */
        public readonly string $checkoutUrl,
        /** On-chain transfers: only when the payment was read with retrieve(), else null. */
        public readonly ?array $transfers,
        /** Status changes: only when the payment was read with retrieve(), else null. */
        public readonly ?array $history,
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
        $transfers = Data::objectList($data, 'transfers');
        $history = Data::objectList($data, 'history');

        return new self(
            Data::string($data, 'id'),
            Data::string($data, 'order_id'),
            Data::nullableString($data, 'service_code'),
            Data::nullableString($data, 'link_id'),
            Data::string($data, 'status'),
            Data::bool($data, 'is_final'),
            Data::string($data, 'currency'),
            Data::string($data, 'network'),
            Data::string($data, 'address'),
            Data::nullableString($data, 'memo'),
            Data::string($data, 'amount'),
            Data::string($data, 'network_fee'),
            Data::string($data, 'amount_to_pay'),
            Data::string($data, 'amount_received'),
            Data::string($data, 'fee'),
            Data::string($data, 'network_fee_charged'),
            Data::string($data, 'underpaid_tolerance_percent'),
            Data::string($data, 'expires_at'),
            Data::nullableString($data, 'paid_at'),
            Data::string($data, 'created_at'),
            Data::string($data, 'checkout_url'),
            $transfers === null ? null : array_map(static fn (array $t): CryptoTransfer => CryptoTransfer::fromArray($t), $transfers),
            $history === null ? null : array_map(static fn (array $h): CryptoStatusChange => CryptoStatusChange::fromArray($h), $history),
            $data,
            $lastResponse,
        );
    }

    /** True when the full amount arrived in time (`paid` or `paid_over`): you can deliver. */
    public function isPaid(): bool
    {
        return in_array($this->status, self::PAID_STATUSES, true);
    }
}
