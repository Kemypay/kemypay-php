<?php

declare(strict_types=1);

namespace KemyPay\Exception;

/**
 * No answer from KemyPay: network error (`NETWORK_ERROR`) or timeout (`TIMEOUT`); getHttpStatus() is 0. Reads are retried for you. A create call may or may not have reached KemyPay: send it again with the same `reference` / `order_id` and you get the same object, never a second one.
 */
class ApiConnectionException extends ApiException
{
}
