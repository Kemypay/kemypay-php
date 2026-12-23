<?php

declare(strict_types=1);

namespace KemyPay\Resource;

use KemyPay\Internal\Data;

/**
 * One status change of a crypto payment (`history` of GET /crypto/payments/{id}).
 */
final class CryptoStatusChange extends ApiResource
{
    /**
     * @param array<mixed> $raw
     */
    private function __construct(
        public readonly ?string $from,
        public readonly string $to,
        public readonly string $at,
        array $raw,
    ) {
        parent::__construct($raw);
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(Data::nullableString($data, 'from'), Data::string($data, 'to'), Data::string($data, 'at'), $data);
    }
}
