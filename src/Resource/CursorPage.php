<?php

declare(strict_types=1);

namespace KemyPay\Resource;

/**
 * One page of a list with a cursor (crypto payments), newest first. Send `nextCursor` back as `cursor` for the next
 * page; null means this is the last page. Iterate over it with foreach.
 *
 * @template T of ApiResource
 *
 * @implements \IteratorAggregate<int, T>
 */
final class CursorPage implements \IteratorAggregate, \Countable
{
    /**
     * @param list<T> $data
     */
    public function __construct(
        public readonly array $data,
        public readonly ?string $nextCursor,
        public readonly ResponseInfo $lastResponse,
    ) {
    }

    public function hasMore(): bool
    {
        return $this->nextCursor !== null;
    }

    /** @return \ArrayIterator<int, T> */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->data);
    }

    public function count(): int
    {
        return count($this->data);
    }
}
