<?php

declare(strict_types=1);

namespace Tests\Unit\Inventory;

use App\Modules\Inventory\Domain\Quantity;
use PHPUnit\Framework\TestCase;

final class QuantityTest extends TestCase
{
    public function test_parses_decimals_and_arabic_digits_into_thousandths(): void
    {
        $this->assertSame(2500, Quantity::parse('2.5'));
        $this->assertSame(125, Quantity::parse('0.125'));
        $this->assertSame(250000, Quantity::parse('250'));
        $this->assertSame(1500, Quantity::parse('١٫٥'));
        $this->assertSame(-750, Quantity::parse('-0.75', true));
    }

    public function test_rejects_anything_else(): void
    {
        foreach (['', 'abc', '1.2345', '-1', '1e3', '1..2', ' . '] as $bad) {
            $this->assertNull(Quantity::parse($bad), $bad);
        }
    }

    public function test_formats_without_trailing_zeros(): void
    {
        $this->assertSame('2.5', Quantity::format(2500));
        $this->assertSame('3', Quantity::format(3000));
        $this->assertSame('-0.125', Quantity::format(-125));
        $this->assertSame('0', Quantity::format(0));
    }
}
