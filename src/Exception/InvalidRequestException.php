<?php

declare(strict_types=1);

namespace KemyPay\Exception;

/**
 * 400, 404, 409 or 422: a field is missing or invalid (`VALIDATION_ERROR`, see getFieldErrors()), or the object is in a state that refuses the call (`PAYMENT_SESSION_CLOSED`…). Fix the request; retrying the same one will not help.
 */
class InvalidRequestException extends ApiException
{
}
