<?php

declare(strict_types=1);

namespace App\Core\Support;

final class Str
{
    /** ASCII slug; falls back to a random token for non-Latin names (e.g. Arabic). */
    public static function slug(string $value, int $maxLength = 60): string
    {
        $ascii = strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', $value));
        $ascii = trim($ascii, '-');

        if ($ascii === '') {
            $ascii = 'r-' . bin2hex(random_bytes(4));
        }

        return rtrim(substr($ascii, 0, $maxLength), '-');
    }

    public static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    public static function isUuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value) === 1;
    }
}
