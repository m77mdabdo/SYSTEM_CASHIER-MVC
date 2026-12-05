<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    /** @return iterable<string, array{string, int}> */
    public static function validAmounts(): iterable
    {
        yield 'whole' => ['11', 1100];
        yield 'one decimal' => ['11.5', 1150];
        yield 'two decimals' => ['11.50', 1150];
        yield 'zero' => ['0', 0];
        yield 'halala' => ['0.01', 1];
        yield 'large' => ['999999.99', 99999999];
        yield 'padded' => [' 7.25 ', 725];
    }

    #[DataProvider('validAmounts')]
    public function test_it_parses_decimal_strings_into_minor_units(string $input, int $expected): void
    {
        $this->assertSame($expected, Money::parse($input));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidAmounts(): iterable
    {
        yield 'negative' => ['-1'];
        yield 'three decimals' => ['1.005'];
        yield 'comma' => ['1,50'];
        yield 'text' => ['abc'];
        yield 'empty' => [''];
        yield 'exponent' => ['1e3'];
    }

    #[DataProvider('invalidAmounts')]
    public function test_it_rejects_invalid_amounts(string $input): void
    {
        $this->assertFalse(Money::isValid($input));
        $this->expectException(InvalidArgumentException::class);
        Money::parse($input);
    }

    public function test_it_formats_minor_units(): void
    {
        $this->assertSame('11.50', Money::format(1150));
        $this->assertSame('0.05', Money::format(5));
        $this->assertSame('1,234.00', Money::format(123400));
        $this->assertSame('1234.00', Money::toDecimal(123400));
        $this->assertSame('-3.10', Money::format(-310));
    }

    public function test_apply_rate_rounds_half_up(): void
    {
        $this->assertSame(150, Money::applyRate(1000, 1500));
        $this->assertSame(2, Money::applyRate(10, 1500));   // 1.5 → 2
        $this->assertSame(1, Money::applyRate(7, 1500));    // 1.05 → 1
        $this->assertSame(0, Money::applyRate(0, 1500));
    }
}
