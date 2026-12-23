<?php

declare(strict_types=1);

namespace KemyPay\Http;

use KemyPay\Exception\ApiConnectionException;
use KemyPay\Exception\ApiException;
use KemyPay\Exception\InvalidArgumentException;
use KemyPay\Exception\RateLimitException;
use KemyPay\Internal\Data;
use KemyPay\Internal\Redactor;
use KemyPay\Resource\ResponseInfo;
use KemyPay\Version;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Sends API calls: authentication, headers, JSON, the KemyPay envelope, typed errors and retries.
 *
 * Retries happen only for safe reads (GET), on a network error, a timeout, a 5xx answer or a 429, with a growing wait
 * (0.5 s, 1 s, 2 s… capped by `max_retry_delay`; a 429 waits `details.retry_after`). A POST is never retried: send it
 * again yourself with the same `reference` / `order_id`, KemyPay then returns the same object.
 *
 * @internal
 */
final class ApiRequestor
{
    private const REQUEST_ID_PATTERN = '/^[A-Za-z0-9_-]{8,64}$/';

    /** @var \Closure(float): void */
    private readonly \Closure $sleep;

    /**
     * @param \Closure(float): void|null $sleep waits the given number of seconds (replaceable in tests)
     */
    public function __construct(
        private readonly string $apiKey,
        private readonly string $apiBase,
        private readonly ClientInterface $http,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly int $maxRetries,
        private readonly float $initialRetryDelay,
        private readonly float $maxRetryDelay,
        ?\Closure $sleep = null,
    ) {
        $this->sleep = $sleep ?? static function (float $seconds): void {
            if ($seconds > 0) {
                usleep((int) round($seconds * 1_000_000));
            }
        };
    }

    /**
     * @param array<string, mixed>|null $query
     * @param array<string, mixed>|null $body
     * @param array{request_id?: string} $options
     */
    public function request(string $method, string $path, ?array $query = null, ?array $body = null, array $options = []): ApiResponse
    {
        $requestId = $options['request_id'] ?? self::newRequestId();
        if (preg_match(self::REQUEST_ID_PATTERN, $requestId) !== 1) {
            throw new InvalidArgumentException('"request_id" must be 8 to 64 letters, digits, "-" or "_".');
        }

        $attempt = 0;
        while (true) {
            try {
                return $this->send($method, $path, $query, $body, $requestId);
            } catch (ApiException $error) {
                $delay = $this->retryDelay($method, $error, $attempt);
                if ($delay === null) {
                    throw $error;
                }
                ($this->sleep)($delay);
                ++$attempt;
            }
        }
    }

    /** Seconds to wait before the next attempt, or null when the error must be thrown. */
    private function retryDelay(string $method, ApiException $error, int $attempt): ?float
    {
        if ($method !== 'GET' || $attempt >= $this->maxRetries) {
            return null;
        }
        if ($error instanceof RateLimitException) {
            $wait = (float) ($error->getRetryAfter() ?? $this->initialRetryDelay * (2 ** $attempt));

            return $wait <= $this->maxRetryDelay ? $wait : null;
        }
        if ($error instanceof ApiConnectionException || $error->getHttpStatus() >= 500) {
            return min($this->maxRetryDelay, $this->initialRetryDelay * (2 ** $attempt));
        }

        return null;
    }

    /**
     * @param array<string, mixed>|null $query
     * @param array<string, mixed>|null $body
     */
    private function send(string $method, string $path, ?array $query, ?array $body, string $requestId): ApiResponse
    {
        $url = $this->apiBase . $path;
        if ($query !== null && $query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $request = $this->requestFactory->createRequest($method, $url)
            ->withHeader('Authorization', 'Bearer ' . $this->apiKey)
            ->withHeader('Accept', 'application/json')
            ->withHeader('User-Agent', 'KemyPay-SDK/php/' . Version::VERSION . ' PHP/' . PHP_VERSION)
            ->withHeader('X-KemyPay-Client', 'kemypay-php/' . Version::VERSION)
            ->withHeader('X-Request-ID', $requestId);
        if ($body !== null) {
            $json = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streamFactory->createStream($json));
        }

        try {
            $response = $this->http->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            $timedOut = ($e instanceof NetworkException && $e->isTimeout())
                || stripos($e->getMessage(), 'timed out') !== false
                || stripos($e->getMessage(), 'timeout') !== false;
            $hint = $method === 'GET'
                ? 'Check the connection and try again.'
                : 'The call may or may not have reached KemyPay: send it again with the same reference (or order_id) to get the same object, never a second one.';

            throw new ApiConnectionException(
                ($timedOut ? 'No answer from KemyPay in time. ' : 'Could not reach KemyPay. ') . $hint . ' (' . Redactor::clean($e->getMessage()) . ')',
                $timedOut ? 'TIMEOUT' : 'NETWORK_ERROR',
                0,
                $requestId,
                [],
                $e,
            );
        }

        $status = $response->getStatusCode();
        $raw = (string) $response->getBody();
        try {
            $envelope = $raw === '' ? null : json_decode($raw, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            $envelope = null;
        }
        $envelope = is_array($envelope) ? $envelope : null;
        $meta = $envelope !== null ? Data::object($envelope, 'meta') : null;

        $headerId = $response->getHeaderLine('X-Request-ID');
        $id = ($meta !== null ? Data::nullableString($meta, 'request_id') : null)
            ?? ($headerId !== '' ? $headerId : $requestId);

        if ($status >= 200 && $status < 300 && $envelope !== null && ($envelope['success'] ?? true) !== false && array_key_exists('data', $envelope)) {
            return new ApiResponse(
                $envelope['data'],
                Data::object($envelope, 'pagination'),
                new ResponseInfo($status, $id, $meta !== null ? Data::nullableString($meta, 'mode') : null),
            );
        }

        $error = $envelope !== null ? Data::object($envelope, 'error') : null;
        if ($error !== null && is_string($error['code'] ?? null) && $error['code'] !== '') {
            throw ApiException::fromApiError(
                $error['code'],
                Data::string($error, 'message', 'The request was refused.'),
                $status,
                $id,
                Data::details($error['details'] ?? null),
            );
        }

        throw ApiException::fromApiError('API_ERROR', sprintf('Unexpected answer from KemyPay (HTTP %d).', $status), $status, $id, []);
    }

    /** Random request id `req_<24 hex>`, so that every error carries an id even when the API could not answer. */
    public static function newRequestId(): string
    {
        return 'req_' . bin2hex(random_bytes(12));
    }
}
