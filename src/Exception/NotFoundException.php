<?php

declare(strict_types=1);

namespace KemyPay\Exception;

/**
 * 404 `RESOURCE_NOT_FOUND`: no object with this id in your account and in the mode of your key (a test id with a live key, for example).
 */
class NotFoundException extends InvalidRequestException
{
}
