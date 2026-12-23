<?php

declare(strict_types=1);

namespace KemyPay\Resource;

/**
 * Base of every object returned by the SDK: typed read-only properties, plus the raw array of the API answer
 * (toArray(), or `$object['field']`) for fields added after this version of the SDK.
 *
 * @implements \ArrayAccess<string, mixed>
 */
abstract class ApiResource implements \ArrayAccess, \JsonSerializable
{
    /**
     * @param array<mixed> $raw
     */
    protected function __construct(
        private readonly array $raw,
        private readonly ?ResponseInfo $lastResponse = null,
    ) {
    }

    /**
     * The object exactly as the API returned it (amounts stay strings).
     *
     * @return array<mixed>
     */
    public function toArray(): array
    {
        return $this->raw;
    }

    /** The answer this object came from (HTTP status, request id); null for nested objects and webhook events. */
    public function lastResponse(): ?ResponseInfo
    {
        return $this->lastResponse;
    }

    /** @return array<mixed> */
    public function jsonSerialize(): array
    {
        return $this->raw;
    }

    public function offsetExists(mixed $offset): bool
    {
        return (is_string($offset) || is_int($offset)) && array_key_exists($offset, $this->raw);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return (is_string($offset) || is_int($offset)) ? ($this->raw[$offset] ?? null) : null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new \LogicException('KemyPay objects are read-only.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new \LogicException('KemyPay objects are read-only.');
    }
}
