<?php

declare(strict_types=1);

namespace App\Core\Support;

use InvalidArgumentException;

/**
 * Money helpers. Amounts live as integers in minor units (halalas);
 * conversion happens only at the edges (input parsing, display).
 */
final class Money
{
    private const PATTERN = '/^\d{1,9}(\.\d{1,2})?$/';

    /** "11.5" | "11.50" | "11" → 1150 / 1100. Rejects negatives and >2 decimals. */
    public static function parse(string|int $value): int
    {
        $value = trim((string) $value);
        if (preg_match(self::PATTERN, $value) !== 1) {
            throw new InvalidArgumentException("Invalid money amount [{$value}].");
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    public static function isValid(string|int|float|null $value): bool
    {
        return $value !== null && preg_match(self::PATTERN, trim((string) $value)) === 1;
    }

    /** 1150 → "11.50" (always two decimals, dot separator, thousands grouping). */
    public static function format(int $minor, bool $grouping = true): string
    {
        $sign = $minor < 0 ? '-' : '';
        $minor = abs($minor);
        $whole = intdiv($minor, 100);
        $fraction = str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);

        return $sign . ($grouping ? number_format($whole) : (string) $whole) . '.' . $fraction;
    }

    /** 1150 → "11.50" without grouping, for <input value="">. */
    public static function toDecimal(int $minor): string
    {
        return self::format($minor, false);
    }

    /**
     * Multiply by a basis-point rate with half-up rounding: (1000, 1500) → 150.
     */
    public static function applyRate(int $minor, int $basisPoints): int
    {
        return intdiv($minor * $basisPoints + 5000, 10000);
    }
}
