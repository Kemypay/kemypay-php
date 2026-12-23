<?php

declare(strict_types=1);

namespace KemyPay\Service;

use KemyPay\Exception\InvalidArgumentException;
use KemyPay\Http\ApiRequestor;

/**
 * Shared checks of the services: ids, amounts as strings, no floats anywhere.
 *
 * @internal
 */
abstract class AbstractService
{
    /** Keys whose value must be a decimal string. */
    private const DECIMAL_KEYS = ['amount', 'underpaid_tolerance_percent'];

    public function __construct(protected readonly ApiRequestor $requestor)
    {
    }

    /** Checks an id or a code and encodes it for the URL path. */
    protected static function id(string $value, string $name): string
    {
        $value = trim($value);
        if ($value === '') {
            throw new InvalidArgumentException(sprintf('The %s is required.', $name));
        }

        return rawurlencode($value);
    }

    /**
     * Refuses floats (amounts are decimal strings) and checks the decimal fields.
     *
     * @param array<mixed> $params
     *
     * @return array<string, mixed>
     */
    protected static function params(array $params): array
    {
        $out = [];
        foreach ($params as $key => $value) {
            $key = (string) $key;
            if (in_array($key, self::DECIMAL_KEYS, true) && !is_string($value)) {
                throw new InvalidArgumentException(sprintf(
                    '"%s" must be a decimal string, like "25.00", never a number: floats lose cents (got %s).',
                    $key,
                    get_debug_type($value),
                ));
            }
            self::refuseFloats($value, $key);
            $out[$key] = $value;
        }

        return $out;
    }

    /**
     * @param array<mixed> $params
     *
     * @return array<string, mixed>
     */
    protected static function query(array $params): array
    {
        $out = [];
        foreach (self::params($params) as $key => $value) {
            if ($value === null) {
                continue;
            }
            if (!is_scalar($value)) {
                throw new InvalidArgumentException(sprintf('The "%s" filter must be a string or an integer.', $key));
            }
            $out[$key] = is_bool($value) ? ($value ? 'true' : 'false') : $value;
        }

        return $out;
    }

    private static function refuseFloats(mixed $value, string $path): void
    {
        if (is_float($value)) {
            throw new InvalidArgumentException(sprintf(
                '"%s" is a float. KemyPay never takes floats: pass amounts as decimal strings, like "25.00".',
                $path,
            ));
        }
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                self::refuseFloats($v, $path . '.' . $k);
            }
        }
    }
}
