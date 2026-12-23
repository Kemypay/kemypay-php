<?php

declare(strict_types=1);

namespace KemyPay\Resource;

use KemyPay\Internal\Data;

/**
 * An on-chain transfer to a crypto payment (`transfers` of GET /crypto/payments/{id}).
 */
final class CryptoTransfer extends ApiResource
{
    /**
     * @param array<mixed> $raw
     */
    private function __construct(
        public readonly string $txid,
        public readonly string $amount,
        /** Sending address. */
        public readonly string $from,
        public readonly ?int $block,
        /** `seen`, `accepted`, `confirmed` or `orphaned`. */
        public readonly string $status,
        public readonly string $at,
        /** False: another currency than the one of the payment, not credited automatically. */
        public readonly bool $counted,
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
            Data::string($data, 'txid'),
            Data::string($data, 'amount'),
            Data::string($data, 'from'),
            Data::nullableInt($data, 'block'),
            Data::string($data, 'status'),
            Data::string($data, 'at'),
            ($data['counted'] ?? true) !== false,
            $data,
        );
    }
}
