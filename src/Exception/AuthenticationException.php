<?php

declare(strict_types=1);

namespace KemyPay\Exception;

/**
 * 401: the key is missing, unknown, revoked, or of the wrong kind (for example a publishable key `pk_…` on a server endpoint, `PUBLISHABLE_KEY_NOT_ALLOWED`). Check the key and its mode (test or live).
 */
class AuthenticationException extends ApiException
{
}
