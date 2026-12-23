<?php

declare(strict_types=1);

namespace KemyPay\Http;

use KemyPay\Exception\InvalidArgumentException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * The default HTTP client: a small PSR-18 client on top of ext-curl, with no other dependency.
 *
 * It never follows redirects, only speaks HTTP(S), verifies TLS certificates and applies a total timeout and a
 * connection timeout. Pass any other PSR-18 client (Guzzle, Symfony HttpClient…) in the `http_client` option instead.
 */
final class CurlClient implements ClientInterface
{
    public const DEFAULT_TIMEOUT = 30.0;
    public const DEFAULT_CONNECT_TIMEOUT = 10.0;

    private readonly ResponseFactoryInterface $responseFactory;

    public function __construct(
        private readonly float $timeout = self::DEFAULT_TIMEOUT,
        private readonly float $connectTimeout = self::DEFAULT_CONNECT_TIMEOUT,
        ?ResponseFactoryInterface $responseFactory = null,
    ) {
        if (!function_exists('curl_init')) {
            throw new InvalidArgumentException(
                'The default KemyPay HTTP client needs the curl extension. Install ext-curl, or pass your own PSR-18 client in the "http_client" option.'
            );
        }
        if ($timeout <= 0 || $connectTimeout <= 0) {
            throw new InvalidArgumentException('"timeout" and "connect_timeout" must be greater than 0 (seconds).');
        }
        $this->responseFactory = $responseFactory ?? new Psr17Factory();
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $headers = [];
        foreach ($request->getHeaders() as $name => $values) {
            $headers[] = $name . ': ' . implode(', ', $values);
        }
        // Without this, curl adds "Expect: 100-continue" to larger bodies and waits for an extra round trip.
        $headers[] = 'Expect:';

        $url = (string) $request->getUri();
        $method = $request->getMethod();
        if ($url === '' || $method === '') {
            throw new NetworkException('The request has no URL or no method.', $request);
        }

        $handle = curl_init();
        $statusLine = '';
        $received = [];
        $body = (string) $request->getBody();
        $options = [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_TIMEOUT_MS => (int) ceil($this->timeout * 1000),
            CURLOPT_CONNECTTIMEOUT_MS => (int) ceil($this->connectTimeout * 1000),
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$received, &$statusLine): int {
                $trimmed = trim($line);
                if (str_starts_with($trimmed, 'HTTP/')) {
                    // A new status line (for example after "100 Continue"): forget the previous headers.
                    $statusLine = $trimmed;
                    $received = [];
                } elseif ($trimmed !== '' && str_contains($trimmed, ':')) {
                    [$name, $value] = explode(':', $trimmed, 2);
                    $received[] = [trim($name), trim($value)];
                }

                return strlen($line);
            },
        ];
        if ($body !== '') {
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($handle, $options);

        $content = curl_exec($handle);
        if (!is_string($content)) {
            $errno = curl_errno($handle);
            $error = curl_error($handle);
            curl_close($handle);

            throw new NetworkException(
                $errno === CURLE_OPERATION_TIMEDOUT
                    ? sprintf('No answer after %s seconds (%s).', rtrim(rtrim(number_format($this->timeout, 3, '.', ''), '0'), '.'), $error)
                    : sprintf('Could not reach the server (curl error %d: %s).', $errno, $error),
                $request,
                $errno === CURLE_OPERATION_TIMEDOUT,
            );
        }
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);

        $reason = '';
        if (preg_match('/^HTTP\/\S+\s+\d{3}\s*(.*)$/', $statusLine, $m) === 1) {
            $reason = $m[1];
        }
        $response = $this->responseFactory->createResponse($status, $reason);
        foreach ($received as [$name, $value]) {
            $response = $response->withAddedHeader($name, $value);
        }
        $response->getBody()->write($content);
        $response->getBody()->rewind();

        return $response;
    }
}
