<?php

declare(strict_types=1);

namespace KemyPay;

use KemyPay\Exception\InvalidArgumentException;

/**
 * Checks the key you put in a web page or a mobile app before it leaves your server.
 *
 * The browser and the app may only receive a publishable key (`pk_test_…` / `pk_live_…`). A secret key (`sk_…`)
 * there would give anyone full access to your account: this check refuses it with a clear error.
 *
 * ```php
 * $config = ['publishableKey' => KemyPay\PublishableKey::check(getenv('KEMYPAY_PUBLISHABLE_KEY'))];
 * ```
 */
final class PublishableKey
{
    private function __construct()
    {
    }

    /**
     * Returns the trimmed publishable key, or throws if it is a secret key or not a KemyPay publishable key.
     *
     * @throws InvalidArgumentException
     */
    public static function check(string $key): string
    {
        $key = trim($key);
        if (str_starts_with($key, 'sk_')) {
            throw new InvalidArgumentException(
                'Never send your secret key (sk_…) to a browser or an app: anyone can read it there. Use your publishable key (pk_…), keep the secret key on your server, and revoke this secret key if it was ever published.'
            );
        }
        if (!str_starts_with($key, 'pk_test_') && !str_starts_with($key, 'pk_live_')) {
            throw new InvalidArgumentException('A publishable key starts with pk_test_ or pk_live_. Find it in Developers → API keys of your KemyPay space.');
        }

        return $key;
    }

    /** `test` or `live`, from the prefix of a publishable key. */
    public static function mode(string $key): string
    {
        return str_starts_with(self::check($key), 'pk_live_') ? 'live' : 'test';
    }
}
