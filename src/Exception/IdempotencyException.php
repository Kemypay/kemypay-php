<?php

declare(strict_types=1);

namespace KemyPay\Exception;

/**
 * 409 `IDEMPOTENCY_CONFLICT`: this `reference` was already used with a different body. Send the exact same body to get the first result again, or use a new reference. `details` gives the reference and the first object.
 */
class IdempotencyException extends InvalidRequestException
{
}
