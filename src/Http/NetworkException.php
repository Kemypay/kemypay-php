<?php

declare(strict_types=1);

namespace KemyPay\Http;

use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;

/**
 * PSR-18 network error of {@see CurlClient}: no HTTP answer was received (DNS, connection, TLS, timeout).
 */
final class NetworkException extends \RuntimeException implements NetworkExceptionInterface
{
    public function __construct(
        string $message,
        private readonly RequestInterface $request,
        private readonly bool $timedOut = false,
    ) {
        parent::__construct($message);
    }

    public function getRequest(): RequestInterface
    {
        return $this->request;
    }

    public function isTimeout(): bool
    {
        return $this->timedOut;
    }
}
