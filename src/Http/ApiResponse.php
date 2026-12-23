<?php

declare(strict_types=1);

namespace KemyPay\Http;

use KemyPay\Resource\ResponseInfo;

/**
 * A successful API answer: `data`, the optional `pagination` and the response info.
 *
 * @internal
 */
final class ApiResponse
{
    /**
     * @param array<mixed>|null $pagination
     */
    public function __construct(
        public readonly mixed $data,
        public readonly ?array $pagination,
        public readonly ResponseInfo $info,
    ) {
    }

    /**
     * `data` as an object (associative array).
     *
     * @return array<mixed>
     */
    public function object(): array
    {
        return is_array($this->data) ? $this->data : [];
    }

    /**
     * `data` as a list of objects.
     *
     * @return list<array<mixed>>
     */
    public function objects(): array
    {
        if (!is_array($this->data)) {
            return [];
        }
        $out = [];
        foreach ($this->data as $item) {
            if (is_array($item)) {
                $out[] = $item;
            }
        }

        return $out;
    }
}
