<?php

declare(strict_types=1);

namespace KemyPay\Exception;

use KemyPay\Internal\Redactor;

/**
 * An API call failed. Every API error carries a stable `code` (match on it, never on the message), a readable
 * message, `details` (field errors, `retry_after`, `reason`…), the HTTP status and the request id.
 *
 * Subclasses let you catch a family of errors:
 *
 * - {@see AuthenticationException}  401: missing, wrong or revoked key, or the wrong kind of key
 * - {@see PermissionException}      403: allowed IP, business account, verification, service not active…
 * - {@see InvalidRequestException}  400, 404, 409, 422: a field, an id or a state is wrong ({@see NotFoundException})
 * - {@see IdempotencyException}     409 IDEMPOTENCY_CONFLICT: a reference reused with a different body
 * - {@see RateLimitException}       429: too many calls, wait {@see retryAfter()} seconds
 * - {@see ApiConnectionException}   no answer: network error or timeout (HTTP status 0)
 *
 * The message never contains your API key: any key-like text is masked.
 */
class ApiException extends \RuntimeException implements KemyPayExceptionInterface
{
    /** @var array<string, mixed> */
    private readonly array $details;

    /**
     * @param array<string, mixed> $details
     */
    public function __construct(
        string $message,
        private readonly string $errorCode,
        private readonly int $httpStatus = 0,
        private readonly ?string $requestId = null,
        array $details = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct(Redactor::clean($message), $httpStatus, $previous);
        $this->details = $details;
    }

    /**
     * Builds the right subclass for an API error answer.
     *
     * @param array<string, mixed> $details
     */
    public static function fromApiError(string $errorCode, string $message, int $httpStatus, ?string $requestId, array $details): self
    {
        return match (true) {
            $errorCode === 'RATE_LIMIT_EXCEEDED' || $httpStatus === 429 => new RateLimitException($message, $errorCode, $httpStatus, $requestId, $details),
            $errorCode === 'IDEMPOTENCY_CONFLICT' => new IdempotencyException($message, $errorCode, $httpStatus, $requestId, $details),
            $httpStatus === 401 => new AuthenticationException($message, $errorCode, $httpStatus, $requestId, $details),
            $httpStatus === 403 => new PermissionException($message, $errorCode, $httpStatus, $requestId, $details),
            $httpStatus === 404 => new NotFoundException($message, $errorCode, $httpStatus, $requestId, $details),
            in_array($httpStatus, [400, 409, 422], true) => new InvalidRequestException($message, $errorCode, $httpStatus, $requestId, $details),
            default => new self($message, $errorCode, $httpStatus, $requestId, $details),
        };
    }

    /** Stable error code, for example `VALIDATION_ERROR`, `PAYMENT_SESSION_CLOSED`, `NETWORK_ERROR`. */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /** HTTP status of the answer; 0 when no answer was received. */
    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    /** Request id (`meta.request_id`, also in the `X-Request-ID` header). Quote it when you write to hi@kemypay.com. */
    public function getRequestId(): ?string
    {
        return $this->requestId;
    }

    /**
     * Extra details sent by the API: the invalid fields of a `VALIDATION_ERROR`, `retry_after`, `status`, `reason`…
     *
     * @return array<string, mixed>
     */
    public function getDetails(): array
    {
        return $this->details;
    }

    /**
     * Field errors of a `VALIDATION_ERROR` (field name => message), ready to show next to your own form fields.
     *
     * @return array<string, string>
     */
    public function getFieldErrors(): array
    {
        if ($this->errorCode !== 'VALIDATION_ERROR') {
            return [];
        }
        $out = [];
        foreach ($this->details as $key => $value) {
            if (is_string($value)) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /** Seconds to wait before retrying (`details.retry_after`), when the API sends it. */
    public function getRetryAfter(): ?int
    {
        $value = $this->details['retry_after'] ?? null;
        if (is_int($value)) {
            return max(0, $value);
        }
        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        return null;
    }
}
