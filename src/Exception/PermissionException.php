<?php

declare(strict_types=1);

namespace KemyPay\Exception;

/**
 * 403: the key is valid but may not do this (`IP_NOT_ALLOWED`, `BUSINESS_ACCOUNT_REQUIRED`, `BUSINESS_NOT_VERIFIED`, `FORBIDDEN`, `ACCOUNT_RESTRICTED`…). Retrying will not help: read the code.
 */
class PermissionException extends ApiException
{
}
