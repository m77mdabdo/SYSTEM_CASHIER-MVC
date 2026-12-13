<?php

declare(strict_types=1);

namespace App\Modules\Shifts\Domain;

/**
 * What went through a register during a shift (an X report while open, a Z report once closed).
 * Sales count in the shift that took them; refunds count in the shift whose drawer paid them out.
 */
final class ShiftTotals
{
    public function __construct(
        public readonly int $openingFloat,
        public readonly int $orders,
        public readonly int $cashSales,
        public readonly int $cardSales,
        public readonly int $refunds,
        public readonly int $cashRefunds,
        public readonly int $cardRefunds,
        public readonly int $cashIn,
        public readonly int $cashOut,
        public readonly int $tax,
    ) {
    }

    public function grossSales(): int
    {
        return $this->cashSales + $this->cardSales;
    }

    public function refundTotal(): int
    {
        return $this->cashRefunds + $this->cardRefunds;
    }

    /** Sales less the refunds paid out in this shift. */
    public function sales(): int
    {
        return $this->grossSales() - $this->refundTotal();
    }

    /** Cash that should be in the drawer right now. */
    public function expectedCash(): int
    {
        return $this->openingFloat + $this->cashSales - $this->cashRefunds + $this->cashIn - $this->cashOut;
    }

    public function averageTicket(): int
    {
        return $this->orders > 0 ? intdiv($this->grossSales(), $this->orders) : 0;
    }
}
