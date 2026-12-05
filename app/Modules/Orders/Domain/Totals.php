<?php

declare(strict_types=1);

namespace App\Modules\Orders\Domain;

/** Order amounts in minor units. subtotal + tax = total, always. */
final class Totals
{
    public function __construct(
        public readonly int $subtotal,
        public readonly int $tax,
        public readonly int $total,
        public readonly int $taxRateBps,
    ) {
    }
}
