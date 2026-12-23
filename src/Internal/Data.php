<?php

declare(strict_types=1);

namespace KemyPay\Internal;

/**
 * Typed, lenient reading of API answers: a missing field gets a neutral value, a new field is simply ignored (it stays
 * available in toArray()). Amounts are never converted to floats.
 *
 * @internal
 */
final class Data
{
    private function __construct()
    {
    }

    /** @param array<mixed> $a */
    public static function string(array $a, string $key, string $default = ''): string
    {
        return self::nullableString($a, $key) ?? $default;
    }

    /** @param array<mixed> $a */
    public static function nullableString(array $a, string $key): ?string
    {
        $value = $a[$key] ?? null;
        if (is_string($value)) {
            return $value;
        }

        return is_int($value) ? (string) $value : null;
    }

    /** @param array<mixed> $a */
    public static function bool(array $a, string $key): bool
    {
        return ($a[$key] ?? null) === true;
    }

    /** @param array<mixed> $a */
    public static function int(array $a, string $key, int $default = 0): int
    {
        return self::nullableInt($a, $key) ?? $default;
    }

    /** @param array<mixed> $a */
    public static function nullableInt(array $a, string $key): ?int
    {
        $value = $a[$key] ?? null;
        if (is_int($value)) {
            return $value;
        }

        return is_string($value) && preg_match('/^-?\d+$/', $value) === 1 ? (int) $value : null;
    }

    /**
     * @param array<mixed> $a
     *
     * @return list<string>
     */
    public static function stringList(array $a, string $key): array
    {
        $value = $a[$key] ?? null;
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $item) {
            if (is_string($item)) {
                $out[] = $item;
            }
        }

        return $out;
    }

    /**
     * @param array<mixed> $a
     *
     * @return array<string, string>
     */
    public static function stringMap(array $a, string $key): array
    {
        $value = $a[$key] ?? null;
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $k => $v) {
            if (is_string($v) || is_int($v)) {
                $out[(string) $k] = (string) $v;
            }
        }

        return $out;
    }

    /**
     * @param array<mixed> $a
     *
     * @return array<mixed>|null
     */
    public static function object(array $a, string $key): ?array
    {
        $value = $a[$key] ?? null;

        return is_array($value) ? $value : null;
    }

    /**
     * @param array<mixed> $a
     *
     * @return list<array<mixed>>|null null when the field is absent
     */
    public static function objectList(array $a, string $key): ?array
    {
        $value = $a[$key] ?? null;
        if (!is_array($value)) {
            return null;
        }
        $out = [];
        foreach ($value as $item) {
            if (is_array($item)) {
                $out[] = $item;
            }
        }

        return $out;
    }

    /**
     * Details of an API error, with string keys.
     *
     * @return array<string, mixed>
     */
    public static function details(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $k => $v) {
            $out[(string) $k] = $v;
        }

        return $out;
    }
}
