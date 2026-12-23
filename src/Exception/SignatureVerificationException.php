<?php

declare(strict_types=1);

namespace KemyPay\Exception;

/**
 * The webhook could not be verified: missing or malformed `X-KemyPay-Signature` header, wrong signature (wrong
 * secret, or a body changed on the way), or a timestamp outside the tolerance (replayed or delayed delivery).
 *
 * Answer 400 and do not process the event.
 */
class SignatureVerificationException extends \RuntimeException implements KemyPayExceptionInterface
{
    public function __construct(string $message, private readonly ?string $signatureHeader = null)
    {
        parent::__construct($message);
    }

    /** The `X-KemyPay-Signature` header received (it contains no secret), or null if there was none. */
    public function getSignatureHeader(): ?string
    {
        return $this->signatureHeader;
    }
}
