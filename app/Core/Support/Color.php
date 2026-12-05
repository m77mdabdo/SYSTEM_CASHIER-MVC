<?php

declare(strict_types=1);

namespace App\Core\Support;

use InvalidArgumentException;

/** sRGB colour helpers for contrast-safe theming (WCAG 2.x relative luminance). */
final class Color
{
    /** @return array{0: int, 1: int, 2: int} */
    public static function rgb(string $hex): array
    {
        if (preg_match('/^#([0-9a-f]{6})$/i', $hex, $m) !== 1) {
            throw new InvalidArgumentException("Invalid colour [{$hex}].");
        }

        return [hexdec(substr($m[1], 0, 2)), hexdec(substr($m[1], 2, 2)), hexdec(substr($m[1], 4, 2))];
    }

    public static function isHex(string $value): bool
    {
        return preg_match('/^#[0-9a-f]{6}$/i', $value) === 1;
    }

    /** @param array{0: int|float, 1: int|float, 2: int|float} $rgb */
    public static function hex(array $rgb): string
    {
        return sprintf('#%02x%02x%02x', ...array_map(static fn ($c) => max(0, min(255, (int) round($c))), $rgb));
    }

    public static function luminance(string $hex): float
    {
        $channels = array_map(static function (int $c): float {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    public static function contrast(string $a, string $b): float
    {
        [$hi, $lo] = [max(self::luminance($a), self::luminance($b)), min(self::luminance($a), self::luminance($b))];

        return ($hi + 0.05) / ($lo + 0.05);
    }

    /** Mix $hex toward $target by $amount (0–1). */
    public static function mix(string $hex, string $target, float $amount): string
    {
        $a = self::rgb($hex);
        $b = self::rgb($target);

        return self::hex([
            $a[0] + ($b[0] - $a[0]) * $amount,
            $a[1] + ($b[1] - $a[1]) * $amount,
            $a[2] + ($b[2] - $a[2]) * $amount,
        ]);
    }

    /** Darken (toward black) or lighten (toward white) until $hex reaches $ratio against $background. */
    public static function readableOn(string $hex, string $background, float $ratio = 4.5): string
    {
        $toward = self::luminance($background) > 0.4 ? '#000000' : '#ffffff';
        for ($step = 0; $step <= 20; $step++) {
            $candidate = self::mix($hex, $toward, $step * 0.05);
            if (self::contrast($candidate, $background) >= $ratio) {
                return $candidate;
            }
        }

        return $toward;
    }
}
