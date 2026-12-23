<?php

declare(strict_types=1);

namespace KemyPay\Exception;

/**
 * A wrong argument was passed to the SDK (wrong kind of key, a float amount, an empty id…). Raised before any call is
 * sent: fix the code, retrying will not help.
 */
class InvalidArgumentException extends \InvalidArgumentException implements KemyPayExceptionInterface
{
}
