<?php

declare(strict_types=1);

namespace Tests\Unit\Orders;

use App\Modules\Orders\Services\PriceCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PriceCalculatorTest extends TestCase
{
    /** @return iterable<string, array{list<array{unit_price_minor: int, quantity: int}>, int, bool, array{int, int, int}}> */
    public static function cases(): iterable
    {
        // [lines], rate bps, inclusive, [subtotal, tax, total]
        yield 'roadmap example: 3 × 11.50 incl. 15%' => [[['unit_price_minor' => 1150, 'quantity' => 3]], 1500, true, [3000, 450, 3450]];
        yield 'inclusive rounding half-up' => [[['unit_price_minor' => 1000, 'quantity' => 1]], 1500, true, [870, 130, 1000]];
        yield 'inclusive single halala' => [[['unit_price_minor' => 1, 'quantity' => 1]], 1500, true, [1, 0, 1]];
        yield 'exclusive adds VAT on top' => [[['unit_price_minor' => 1000, 'quantity' => 2]], 1500, false, [2000, 300, 2300]];
        yield 'exclusive rounding half-up' => [[['unit_price_minor' => 333, 'quantity' => 1]], 1500, false, [333, 50, 383]];
        yield 'zero rate' => [[['unit_price_minor' => 999, 'quantity' => 2]], 0, true, [1998, 0, 1998]];
        yield 'many lines' => [[
            ['unit_price_minor' => 1500, 'quantity' => 2],
            ['unit_price_minor' => 450, 'quantity' => 3],
            ['unit_price_minor' => 1200, 'quantity' => 1],
        ], 1500, true, [4826, 724, 5550]];
        yield 'empty order' => [[], 1500, true, [0, 0, 0]];
    }

    /**
     * @param list<array{unit_price_minor: int, quantity: int}> $lines
     * @param array{int, int, int} $expected
     */
    #[DataProvider('cases')]
    public function test_totals(array $lines, int $rate, bool $inclusive, array $expected): void
    {
        $totals = (new PriceCalculator())->calculate($lines, $rate, $inclusive);

        $this->assertSame($expected, [$totals->subtotal, $totals->tax, $totals->total]);
        $this->assertSame($totals->total, $totals->subtotal + $totals->tax, 'subtotal + tax must always equal total');
        $this->assertSame($rate, $totals->taxRateBps);
    }

    public function test_totals_always_reconcile_for_random_baskets(): void
    {
        $calculator = new PriceCalculator();
        mt_srand(42);
        for ($i = 0; $i < 500; $i++) {
            $lines = [];
            for ($n = mt_rand(1, 6); $n > 0; $n--) {
                $lines[] = ['unit_price_minor' => mt_rand(0, 50_000), 'quantity' => mt_rand(1, 20)];
            }
            foreach ([true, false] as $inclusive) {
                $t = $calculator->calculate($lines, 1500, $inclusive);
                $this->assertSame($t->total, $t->subtotal + $t->tax);
                $this->assertGreaterThanOrEqual(0, $t->tax);
            }
        }
    }

    public function test_rejects_invalid_lines_and_rates(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new PriceCalculator())->calculate([['unit_price_minor' => 100, 'quantity' => 0]], 1500, true);
    }

    public function test_rejects_rates_above_100_percent(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new PriceCalculator())->calculate([], 10001, true);
    }
}
