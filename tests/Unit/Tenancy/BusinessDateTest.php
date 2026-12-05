<?php

declare(strict_types=1);

namespace Tests\Unit\Tenancy;

use App\Modules\Tenancy\Domain\Restaurant;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BusinessDateTest extends TestCase
{
    /** @return iterable<string, array{int, string, string}> */
    public static function instants(): iterable
    {
        yield 'midday' => [4, '2026-03-10T09:00:00Z', '2026-03-10'];
        yield 'after midnight before cutoff' => [4, '2026-03-10T23:30:00Z', '2026-03-10'];
        yield 'exactly at cutoff' => [4, '2026-03-11T01:00:00Z', '2026-03-11'];
        yield 'cutoff disabled' => [0, '2026-03-10T21:00:00Z', '2026-03-11'];
    }

    #[DataProvider('instants')]
    public function test_business_date(int $cutoff, string $utc, string $expected): void
    {
        $restaurant = Restaurant::fromRow([
            'id' => 1, 'name' => 'R', 'slug' => 'r', 'vat_number' => null, 'phone' => null,
            'address' => null, 'currency' => 'SAR', 'tax_rate_bps' => 1500, 'prices_include_tax' => 1,
            'timezone' => 'Asia/Riyadh', 'locale' => 'ar', 'receipt_footer' => null,
            'kitchen_version' => 1, 'is_active' => 1, 'day_cutoff_hour' => $cutoff,
        ]);

        $this->assertSame($expected, $restaurant->businessDate(new DateTimeImmutable($utc)));
    }
}
