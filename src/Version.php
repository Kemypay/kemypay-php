<?php

declare(strict_types=1);

namespace KemyPay;

/**
 * Version of kemypay-php. Sent in the User-Agent and X-KemyPay-Client headers of every call, so that you (and our
 * support) can tell which SDK made it in the API logs of your space.
 */
final class Version
{
    public const VERSION = '0.1.0';

    private function __construct()
    {
    }
}
