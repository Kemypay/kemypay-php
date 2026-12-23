<?php

declare(strict_types=1);

namespace KemyPay;

use KemyPay\Exception\InvalidArgumentException;
use KemyPay\Exception\SignatureVerificationException;
use KemyPay\Exception\UnexpectedValueException;
use KemyPay\Resource\Event;

/**
 * Verification of KemyPay webhooks.
 *
 * Every delivery carries `X-KemyPay-Signature: t=<unix timestamp>,v1=<hex>`, where
 * `v1 = HMAC-SHA256(key: your endpoint secret, message: "<timestamp>.<raw body>")`.
 *
 * ```php
 * $event = KemyPay\Webhook::constructEvent(
 *     file_get_contents('php://input'),          // the RAW body, never a re-encoded JSON
 *     $_SERVER['HTTP_X_KEMYPAY_SIGNATURE'] ?? '',
 *     getenv('KEMYPAY_WEBHOOK_SECRET'),
 * );
 * ```
 */
final class Webhook
{
    public const SIGNATURE_HEADER = 'X-KemyPay-Signature';
    /** Deliveries older (or newer) than this many seconds are refused, to block replayed requests. */
    public const DEFAULT_TOLERANCE = 300;

    private function __construct()
    {
    }

    /**
     * Verifies the signature and the age of a delivery, then returns the event.
     *
     * @param string      $payload         the raw body received (exact bytes)
     * @param string|null $signatureHeader the value of the X-KemyPay-Signature header
     * @param string      $secret          the signing secret of your endpoint (or the webhook_secret of the service)
     * @param int         $tolerance       maximum age of the delivery in seconds (default 300 = 5 minutes)
     * @param int|null    $now             current Unix time (tests only)
     *
     * @throws SignatureVerificationException missing or malformed header, wrong signature, too old or too new
     * @throws UnexpectedValueException       correctly signed, but not a KemyPay event
     */
    public static function constructEvent(string $payload, ?string $signatureHeader, string $secret, int $tolerance = self::DEFAULT_TOLERANCE, ?int $now = null): Event
    {
        self::verifySignature($payload, $signatureHeader, $secret, $tolerance, $now);

        try {
            $data = json_decode($payload, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException $e) {
            throw new UnexpectedValueException('The webhook body is not valid JSON: ' . $e->getMessage(), 0, $e);
        }
        if (!is_array($data) || !is_string($data['id'] ?? null) || !is_string($data['type'] ?? null)) {
            throw new UnexpectedValueException('The webhook body is not a KemyPay event (no "id" or "type").');
        }

        return Event::fromArray($data);
    }

    /**
     * Verifies the signature and the age of a delivery, without decoding it.
     *
     * @throws SignatureVerificationException
     */
    public static function verifySignature(string $payload, ?string $signatureHeader, string $secret, int $tolerance = self::DEFAULT_TOLERANCE, ?int $now = null): void
    {
        if (trim($secret) === '') {
            throw new InvalidArgumentException('Pass the signing secret of your webhook endpoint (Developers → Webhooks).');
        }
        if ($tolerance < 0) {
            throw new InvalidArgumentException('The tolerance must be 0 or more seconds.');
        }
        [$timestamp, $signatures] = self::parseHeader($signatureHeader ?? '');
        if ($timestamp === null || $signatures === []) {
            throw new SignatureVerificationException('Missing or malformed X-KemyPay-Signature header (expected "t=<timestamp>,v1=<signature>").', $signatureHeader);
        }
        $now ??= time();
        if (abs($now - $timestamp) > $tolerance) {
            throw new SignatureVerificationException(sprintf('Timestamp outside the tolerance of %d seconds: replayed or delayed delivery.', $tolerance), $signatureHeader);
        }
        $expected = self::computeSignature($timestamp, $payload, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return;
            }
        }

        throw new SignatureVerificationException('Signature mismatch: check the secret of the endpoint, and verify the raw body exactly as received.', $signatureHeader);
    }

    /** The v1 signature KemyPay computes for this timestamp and raw body. */
    public static function computeSignature(int $timestamp, string $payload, string $secret): string
    {
        return hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
    }

    /**
     * Builds a signature header, for your own tests (never needed in production).
     */
    public static function generateTestHeader(string $payload, string $secret, ?int $timestamp = null): string
    {
        $timestamp ??= time();

        return 't=' . $timestamp . ',v1=' . self::computeSignature($timestamp, $payload, $secret);
    }

    /**
     * Parses "t=1766401200,v1=abc…" (several v1 are accepted, during a secret rotation for example).
     *
     * @return array{0: int|null, 1: list<string>}
     */
    private static function parseHeader(string $header): array
    {
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $item) {
            $pair = explode('=', trim($item), 2);
            if (count($pair) !== 2) {
                continue;
            }
            [$key, $value] = $pair;
            if ($key === 't' && preg_match('/^\d{1,12}$/', $value) === 1) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && preg_match('/^[0-9a-fA-F]{64}$/', $value) === 1) {
                $signatures[] = strtolower($value);
            }
        }

        return [$timestamp, $signatures];
    }
}
