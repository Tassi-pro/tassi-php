<?php

declare(strict_types=1);

namespace Tassi;

use Tassi\Exception\InvalidParametersException;
use Tassi\Exception\SignatureVerificationException;

 
final class Webhook
{
    private const ALGORITHM = 'sha256';
    private const TIMESTAMP_KEY = 't';
    private const SIGNATURE_KEY = 'v1';

    public const DEFAULT_TOLERANCE = 300; // in seconds, 5 minutes

    /**
     *
     * @param string|list<string> $secrets One secret, or two during a rotation.
     * @param int|null $now Current time (for tests).
     *
     * @return array<mixed> {id, type, created_at, data: {object: {...}}}
     */
    public static function constructEvent(
        string $payload,
        ?string $signatureHeader,
        string|array $secrets,
        int $tolerance = self::DEFAULT_TOLERANCE,
        ?int $now = null,
    ): array {
        self::verify($payload, $signatureHeader, $secrets, $tolerance, $now);

        try {
            $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException $e) {
            throw new SignatureVerificationException('Unreadable webhook body: ' . $e->getMessage(), 0, $e);
        }
        if (!is_array($event) || !isset($event['id'], $event['type'])) {
            throw new SignatureVerificationException('The webhook body is not a Tassi event.');
        }

        return $event;
    }

    /** @param string|list<string> $secrets */
    public static function verify(
        string $payload,
        ?string $signatureHeader,
        string|array $secrets,
        int $tolerance = self::DEFAULT_TOLERANCE,
        ?int $now = null,
    ): void {
        $secrets = array_values(array_filter((array) $secrets, static fn ($s) => is_string($s) && $s !== ''));
        if ($secrets === []) {
            throw new InvalidParametersException(['No webhook secret provided.']);
        }

        [$timestamp, $signatures] = self::parseHeader($signatureHeader ?? '');

        if (abs(($now ?? time()) - $timestamp) > $tolerance) {
            throw new SignatureVerificationException(
                'Timestamp outside tolerance: webhook too old, replayed, or server clock out of sync.'
            );
        }

        foreach ($secrets as $secret) {
            $expected = self::sign($payload, $timestamp, $secret);
            foreach ($signatures as $signature) {
                if (hash_equals($expected, $signature)) {
                    return; // valid signature
                }
            }
        }

        throw new SignatureVerificationException(
            'Invalid signature: wrong secret, or body modified before verification (the raw body is required).'
        );
    }

    /** Computes the expected signature. Also useful for writing tests. */
    public static function sign(string $payload, int $timestamp, string $secret): string
    {
        return hash_hmac(self::ALGORITHM, $timestamp . '.' . $payload, $secret);
    }

    /** Builds a complete header. For tests. */
    public static function signatureHeader(string $payload, int $timestamp, string $secret): string
    {
        return sprintf('%s=%d,%s=%s', self::TIMESTAMP_KEY, $timestamp, self::SIGNATURE_KEY, self::sign($payload, $timestamp, $secret));
    }

    /** @return array{0: int, 1: list<string>} */
    private static function parseHeader(string $header): array
    {
        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) !== 2) {
                continue;
            }
            [$key, $value] = [trim($pair[0]), trim($pair[1])];
            if ($key === self::TIMESTAMP_KEY && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($key === self::SIGNATURE_KEY && $value !== '') {
                $signatures[] = strtolower($value);
            }
        }

        if ($timestamp === null || $signatures === []) {
            throw new SignatureVerificationException('Tassi-Signature header missing or malformed.');
        }

        return [$timestamp, $signatures];
    }
}