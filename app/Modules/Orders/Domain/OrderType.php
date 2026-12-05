<?php

declare(strict_types=1);

namespace App\Modules\Orders\Domain;

enum OrderType: string
{
    case DineIn = 'dine_in';
    case Takeaway = 'takeaway';

    public function needsTable(): bool
    {
        return $this === self::DineIn;
    }
}
