<?php

declare(strict_types=1);

namespace KemyPay\Resource;

/**
 * About the API answer an object came from.
 *
 * On a create call, `httpStatus` tells whether the object is new (`201`) or an existing one returned again for the
 * same `reference` / `order_id` (`200`): a retry never creates a second payment.
 */
final class ResponseInfo
{
    public function __construct(
        public readonly int $httpStatus,
        /** `meta.request_id` (also the `X-Request-ID` header). Quote it to support. */
        public readonly string $requestId,
        /** `meta.mode`: `test` or `live`, when the API sends it. */
        public readonly ?string $mode = null,
    ) {
    }

    /** True when a create call returned an object that already existed (same reference, same body). */
    public function isReplay(): bool
    {
        return $this->httpStatus === 200;
    }
}
