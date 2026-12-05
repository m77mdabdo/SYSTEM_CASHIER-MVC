<?php

declare(strict_types=1);

namespace App\Modules\Shifts\Domain;

/** What went through a register during a shift (an X report while open, a Z report once closed). */
final class ShiftTotals
{
    public function __construct(
        public readonly int $openingFloat,
        public readonly int $orders,
        public readonly int $cashSales,
        public readonly int $cardSales,
        public readonly int $cancelledOrders,
        public readonly int $cancelledTotal,
        public readonly int $cashIn,
        public readonly int $cashOut,
        public readonly int $tax,
    ) {
    }

    public function sales(): int
    {
        return $this->cashSales + $this->cardSales;
    }

    /** Cash that should be in the drawer right now. */
    public function expectedCash(): int
    {
        return $this->openingFloat + $this->cashSales + $this->cashIn - $this->cashOut;
    }

    public function averageTicket(): int
    {
        return $this->orders > 0 ? intdiv($this->sales(), $this->orders) : 0;
    }
}
