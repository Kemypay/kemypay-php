<?php

declare(strict_types=1);

namespace KemyPay\Exception;

/**
 * A webhook payload was correctly signed but is not a KemyPay event (not JSON, or no `id` / `type`).
 */
class UnexpectedValueException extends \UnexpectedValueException implements KemyPayExceptionInterface
{
}
