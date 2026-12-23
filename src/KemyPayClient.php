<?php

declare(strict_types=1);

namespace KemyPay;

use KemyPay\Exception\InvalidArgumentException;
use KemyPay\Http\ApiRequestor;
use KemyPay\Http\CurlClient;
use KemyPay\Service\CryptoAssetService;
use KemyPay\Service\CryptoPaymentService;
use KemyPay\Service\MobileMoneyCollectionService;
use KemyPay\Service\MobileMoneyPaymentLinkService;
use KemyPay\Service\PaymentSessionService;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * The KemyPay API client, for your server. Create it once with your secret key and reuse it.
 *
 * ```php
 * $kemypay = new KemyPay\KemyPayClient(getenv('KEMYPAY_SECRET_KEY'));
 * $session = $kemypay->paymentSessions->create(['amount' => '49.00', 'currency' => 'USD', 'reference' => 'order-1042']);
 * ```
 *
 * Options (all optional):
 *
 * | Option            | Default                      | Meaning                                                        |
 * |-------------------|------------------------------|----------------------------------------------------------------|
 * | `api_base`        | `https://api.kemypay.com/v1` | API base URL (https only, `http://localhost` for local tests)  |
 * | `timeout`         | `30`                         | Seconds for one HTTP call (default client only)                |
 * | `connect_timeout` | `10`                         | Seconds to connect (default client only)                       |
 * | `max_retries`     | `2`                          | Retries of a safe read (GET) after a network error, 5xx or 429 |
 * | `max_retry_delay` | `8`                          | Longest wait between two retries, in seconds                   |
 * | `http_client`     | built-in curl client         | Any PSR-18 client (Guzzle, Symfony HttpClient…)                |
 * | `request_factory` | nyholm/psr7                  | PSR-17 request factory                                         |
 * | `stream_factory`  | nyholm/psr7                  | PSR-17 stream factory                                          |
 */
final class KemyPayClient
{
    public const DEFAULT_API_BASE = 'https://api.kemypay.com/v1';
    public const DEFAULT_MAX_RETRIES = 2;
    public const DEFAULT_MAX_RETRY_DELAY = 8.0;
    public const INITIAL_RETRY_DELAY = 0.5;

    private const SECRET_TEST = 'sk_test_';
    private const SECRET_LIVE = 'sk_live_';
    private const OPTIONS = ['api_base', 'timeout', 'connect_timeout', 'max_retries', 'max_retry_delay', 'http_client', 'request_factory', 'stream_factory', 'sleep'];

    /** `test` for a `sk_test_` key, `live` for a `sk_live_` key. */
    public readonly string $mode;
    public readonly string $apiBase;

    public readonly PaymentSessionService $paymentSessions;
    public readonly CryptoAssetService $cryptoAssets;
    public readonly CryptoPaymentService $cryptoPayments;
    public readonly MobileMoneyCollectionService $mobileMoneyCollections;
    public readonly MobileMoneyPaymentLinkService $mobileMoneyPaymentLinks;

    /**
     * @param array{
     *     api_base?: string,
     *     timeout?: int|float,
     *     connect_timeout?: int|float,
     *     max_retries?: int,
     *     max_retry_delay?: int|float,
     *     http_client?: ClientInterface,
     *     request_factory?: RequestFactoryInterface,
     *     stream_factory?: StreamFactoryInterface,
     *     sleep?: \Closure(float): void,
     * } $options
     */
    public function __construct(string $secretKey, array $options = [])
    {
        $key = trim($secretKey);
        $this->mode = self::checkKey($key);

        $unknown = array_diff(array_keys($options), self::OPTIONS);
        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf('Unknown option(s): %s. Valid options: %s.', implode(', ', $unknown), implode(', ', array_slice(self::OPTIONS, 0, -1))));
        }

        $this->apiBase = self::checkApiBase($options['api_base'] ?? self::DEFAULT_API_BASE);
        $maxRetries = $options['max_retries'] ?? self::DEFAULT_MAX_RETRIES;
        if ($maxRetries < 0 || $maxRetries > 10) {
            throw new InvalidArgumentException('"max_retries" must be between 0 and 10.');
        }
        $maxRetryDelay = (float) ($options['max_retry_delay'] ?? self::DEFAULT_MAX_RETRY_DELAY);
        if ($maxRetryDelay < 0) {
            throw new InvalidArgumentException('"max_retry_delay" must be 0 or more (seconds).');
        }

        $factory = new Psr17Factory();
        $http = $options['http_client'] ?? new CurlClient(
            (float) ($options['timeout'] ?? CurlClient::DEFAULT_TIMEOUT),
            (float) ($options['connect_timeout'] ?? CurlClient::DEFAULT_CONNECT_TIMEOUT),
        );
        $requestor = new ApiRequestor(
            $key,
            $this->apiBase,
            $http,
            $options['request_factory'] ?? $factory,
            $options['stream_factory'] ?? $factory,
            $maxRetries,
            min(self::INITIAL_RETRY_DELAY, $maxRetryDelay),
            $maxRetryDelay,
            $options['sleep'] ?? null,
        );

        $this->paymentSessions = new PaymentSessionService($requestor);
        $this->cryptoAssets = new CryptoAssetService($requestor);
        $this->cryptoPayments = new CryptoPaymentService($requestor);
        $this->mobileMoneyCollections = new MobileMoneyCollectionService($requestor);
        $this->mobileMoneyPaymentLinks = new MobileMoneyPaymentLinkService($requestor);
    }

    public function isLive(): bool
    {
        return $this->mode === 'live';
    }

    private static function checkKey(string $key): string
    {
        if ($key === '') {
            throw new InvalidArgumentException('Pass your secret key: new KemyPayClient("sk_test_…"). Find it in Developers → API keys of your KemyPay space.');
        }
        if (str_starts_with($key, 'pk_')) {
            throw new InvalidArgumentException(
                'This is a publishable key (pk_…): it only works in the browser or the app, with kemypay.js. Use your secret key (sk_test_… or sk_live_…) on your server.'
            );
        }
        if (str_starts_with($key, self::SECRET_TEST)) {
            return 'test';
        }
        if (str_starts_with($key, self::SECRET_LIVE)) {
            return 'live';
        }

        throw new InvalidArgumentException('A secret key starts with sk_test_ or sk_live_. Find it in Developers → API keys of your KemyPay space.');
    }

    private static function checkApiBase(string $value): string
    {
        $base = rtrim(trim($value), '/');
        $parts = parse_url($base);
        $scheme = is_array($parts) ? strtolower($parts['scheme'] ?? '') : '';
        $host = is_array($parts) ? strtolower($parts['host'] ?? '') : '';
        if ($host === '') {
            throw new InvalidArgumentException(sprintf('"api_base" is not a valid URL: %s', $base));
        }
        $local = in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true);
        if ($scheme !== 'https' && !($scheme === 'http' && $local)) {
            throw new InvalidArgumentException('"api_base" must use https:// (http:// is accepted for localhost only).');
        }

        return $base;
    }
}
