<?php

declare(strict_types=1);

namespace KemyPay\Resource;

use KemyPay\Internal\Data;

/**
 * A pair (`currency` + `network`) your key can use (`GET /crypto/assets`). This list is the only source of truth:
 * networks are opened one by one, and some pairs exist in live mode only.
 */
final class CryptoAsset extends ApiResource
{
    /**
     * @param array<mixed> $raw
     */
    private function __construct(
        /** For example `USDT`. */
        public readonly string $currency,
        /** For example `TRON`. */
        public readonly string $network,
        /** For example `Tether USD (TRC-20)`. */
        public readonly string $name,
        /** Maximum decimals of an amount in this pair. */
        public readonly int $decimals,
        /** True if you can create a payment on this pair right now. */
        public readonly bool $available,
        /** Test key: the test network used (for example `TRON_NILE`). Live key: null. */
        public readonly ?string $testnet,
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
            Data::string($data, 'currency'),
            Data::string($data, 'network'),
            Data::string($data, 'name'),
            Data::int($data, 'decimals'),
            Data::bool($data, 'available'),
            Data::nullableString($data, 'testnet'),
            $data,
            $lastResponse,
        );
    }

    /** `CURRENCY:NETWORK`, for example `USDT:TRON`. */
    public function pair(): string
    {
        return $this->currency . ':' . $this->network;
    }
}
