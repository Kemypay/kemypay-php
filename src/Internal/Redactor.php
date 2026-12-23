<?php

declare(strict_types=1);

namespace KemyPay\Internal;

/**
 * Masks anything that looks like a KemyPay key or webhook secret, so that no secret ever ends up in an exception
 * message or a log line.
 *
 * @internal
 */
final class Redactor
{
    private const KEY_PATTERN = '/\b(sk|pk)_(test|live)_[A-Za-z0-9_\-]+/';
    private const SECRET_PATTERN = '/\bwhsec_[A-Za-z0-9_\-]+/';

    private function __construct()
    {
    }

    public static function clean(string $text): string
    {
        $text = (string) preg_replace(self::KEY_PATTERN, '$1_$2_***', $text);

        return (string) preg_replace(self::SECRET_PATTERN, 'whsec_***', $text);
    }
}
