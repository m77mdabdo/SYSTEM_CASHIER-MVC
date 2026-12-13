<?php

declare(strict_types=1);

namespace App\Modules\Customers\Domain;

/** Phone numbers are kept as digits only, so "+966 55 123 4567" and "00966551234567" are the same customer. */
final class Phone
{
    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $arabic = ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'];
        $digits = preg_replace('/\D+/', '', strtr($value, $arabic)) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        return strlen($digits) >= 7 && strlen($digits) <= 15 ? $digits : null;
    }
}
