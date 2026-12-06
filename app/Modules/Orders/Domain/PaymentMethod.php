<?php

declare(strict_types=1);

namespace App\Modules\Orders\Domain;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Card = 'card';
    case Mixed = 'mixed';

    /** Cash may be over-tendered (change is returned); card is always the exact total. */
    public function allowsChange(): bool
    {
        return $this === self::Cash;
    }
}
