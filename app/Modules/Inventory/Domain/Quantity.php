<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain;

/** Stock quantities are stored as integer thousandths of the unit. */
final class Quantity
{
    public const MAX_MILLI = 1_000_000_000_000;

    /** "2.5" → 2500, "0.125" → 125; null for anything else (more than 3 decimals, words, negatives). */
    public static function parse(mixed $value, bool $allowNegative = false): ?int
    {
        $digits = ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', ',' => '.'];
        $text = strtr(trim((string) $value), $digits);
        $pattern = $allowNegative ? '/^-?\d{1,9}(\.\d{1,3})?$/' : '/^\d{1,9}(\.\d{1,3})?$/';
        if (preg_match($pattern, $text) !== 1) {
            return null;
        }
        $negative = str_starts_with($text, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($text, '-'), 2), 2, '');
        $milli = (int) $whole * 1000 + (int) str_pad($fraction, 3, '0');

        return $negative ? -$milli : $milli;
    }

    /** 2500 → "2.5", -125 → "-0.125", 3000 → "3". */
    public static function format(int $milli): string
    {
        $sign = $milli < 0 ? '-' : '';
        $milli = abs($milli);
        $text = intdiv($milli, 1000) . '.' . str_pad((string) ($milli % 1000), 3, '0', STR_PAD_LEFT);

        return $sign . rtrim(rtrim($text, '0'), '.');
    }
}
