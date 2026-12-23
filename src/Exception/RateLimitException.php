<?php

declare(strict_types=1);

namespace KemyPay\Exception;

/**
 * 429 `RATE_LIMIT_EXCEEDED`: too many calls. Wait getRetryAfter() seconds. Safe (GET) calls are retried for you, within `max_retries` and `max_retry_delay`.
 */
class RateLimitException extends ApiException
{
}
