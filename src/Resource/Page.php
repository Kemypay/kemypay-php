<?php

declare(strict_types=1);

namespace KemyPay\Resource;

use KemyPay\Internal\Data;

/**
 * One page of a list with page numbers (payment sessions, mobile money payments and payment links), newest first.
 * Iterate over it with foreach.
 *
 * @template T of ApiResource
 *
 * @implements \IteratorAggregate<int, T>
 */
final class Page implements \IteratorAggregate, \Countable
{
    /**
     * @param list<T> $data
     */
    public function __construct(
        public readonly array $data,
        public readonly int $page,
        public readonly int $limit,
        /** Total number of objects, all pages together. */
        public readonly int $total,
        /** Number of pages. */
        public readonly int $pages,
        public readonly ResponseInfo $lastResponse,
    ) {
    }

    /**
     * @template U of ApiResource
     *
     * @param list<U>           $data
     * @param array<mixed>|null $pagination
     *
     * @return self<U>
     */
    public static function fromPagination(array $data, ?array $pagination, ResponseInfo $info): self
    {
        $p = $pagination ?? [];

        return new self(
            $data,
            Data::int($p, 'page', 1),
            Data::int($p, 'limit', count($data)),
            Data::int($p, 'total', count($data)),
            Data::int($p, 'pages', 1),
            $info,
        );
    }

    public function hasMore(): bool
    {
        return $this->page < $this->pages;
    }

    /** Page number to ask for next, or null on the last page. */
    public function nextPage(): ?int
    {
        return $this->hasMore() ? $this->page + 1 : null;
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
