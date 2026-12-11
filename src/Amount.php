<?php

declare(strict_types=1);

namespace Tassi;

/**
 * Amounts as decimal strings ("11.35"), never as floats.
 *
 * The API returns most amounts as strings. The ones it returns as numbers
 * (wallet balance) are converted by the library with normalize().
 */
final class Amount
{
    /** Converts an amount received from the API to a string. Numbers are rounded to the cent. */
    public static function normalize(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            is_string($value) => $value,
            is_int($value) => number_format($value, 2, '.', ''),
            is_float($value) => number_format(round($value, 2), 2, '.', ''),
            default => throw new \InvalidArgumentException('Unexpected amount: ' . get_debug_type($value)),
        };
    }

    /** "11.35" → 1135. Allows comparing or adding without floats. */
    public static function toCents(string $amount): int
    {
        if (!preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', trim($amount), $m)) {
            throw new \InvalidArgumentException(sprintf('Invalid amount: "%s"', $amount));
        }
        $decimals = rtrim($m[3] ?? '', '0');
        if (strlen($decimals) > 2) {
            throw new \InvalidArgumentException(sprintf('Amount with more than 2 decimals: "%s"', $amount));
        }
        $cents = (int) $m[2] * 100 + (int) str_pad($decimals, 2, '0');

        return $m[1] === '-' ? -$cents : $cents;
    }

    /** 1135 → "11.35" */
    public static function fromCents(int $cents): string
    {
        $absolute = abs($cents);

        return sprintf('%s%d.%02d', $cents < 0 ? '-' : '', intdiv($absolute, 100), $absolute % 100);
    }

    public static function equals(string $a, string $b): bool
    {
        return self::toCents($a) === self::toCents($b);
    }
}
