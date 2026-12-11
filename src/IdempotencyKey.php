<?php

declare(strict_types=1);

namespace Tassi;

use Tassi\Exception\InvalidParametersException;

/**
 * Idempotency-Key for POST, PUT and PATCH requests.
 * The response is stored for 24 h, including a 4xx error. A 5xx is not stored.
 */
final class IdempotencyKey
{
    public const MAX_LENGTH = 255;
    private const RANDOM_BYTES = 16;

    public static function random(): string
    {
        return bin2hex(random_bytes(self::RANDOM_BYTES));
    }

    /**
     * Stable key for one step of an order.
     * After fixing a 4xx error, pass $attempt = 2 to get a new key.
     */
    public static function forOrder(string $orderReference, string $step, int $attempt = 1): string
    {
        $safe = trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', $orderReference) ?? '', '-');
        $key = sprintf('order-%s-%s', $safe, $step) . ($attempt > 1 ? '-' . $attempt : '');

        return self::check($key);
    }

    public static function check(string $key): string
    {
        if ($key === '' || strlen($key) > self::MAX_LENGTH) {
            throw new InvalidParametersException(['An Idempotency-Key must be between 1 and 255 characters long.']);
        }

        return $key;
    }
}