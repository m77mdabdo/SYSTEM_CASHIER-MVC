<?php

declare(strict_types=1);

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Domain\Totals;
use InvalidArgumentException;

/**
 * Computes order totals in integer minor units.
 *
 * VAT is calculated once on the order total (not per line) with half-up
 * rounding, which is how ZATCA simplified invoices reconcile.
 */
final class PriceCalculator
{
    /**
     * @param list<array{unit_price_minor: int, quantity: int}> $lines
     */
    public function calculate(array $lines, int $taxRateBps, bool $pricesIncludeTax): Totals
    {
        if ($taxRateBps < 0 || $taxRateBps > 10000) {
            throw new InvalidArgumentException('Tax rate must be between 0 and 100%.');
        }

        $sum = 0;
        foreach ($lines as $line) {
            if ($line['quantity'] < 1 || $line['unit_price_minor'] < 0) {
                throw new InvalidArgumentException('Invalid order line.');
            }
            $sum += $line['unit_price_minor'] * $line['quantity'];
        }

        if ($pricesIncludeTax) {
            // tax = total × r / (1 + r), rounded half-up
            $denominator = 10000 + $taxRateBps;
            $tax = intdiv(2 * $sum * $taxRateBps + $denominator, 2 * $denominator);

            return new Totals($sum - $tax, $tax, $sum, $taxRateBps);
        }

        $tax = intdiv($sum * $taxRateBps + 5000, 10000);

        return new Totals($sum, $tax, $sum + $tax, $taxRateBps);
    }
}
