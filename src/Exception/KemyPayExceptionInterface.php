<?php

declare(strict_types=1);

namespace KemyPay\Exception;

/**
 * Implemented by every exception thrown by kemypay-php: catch it to handle anything that comes from the SDK.
 */
interface KemyPayExceptionInterface extends \Throwable
{
}
