<?php

declare(strict_types=1);

namespace Tests\Unit\Reports;

use App\Core\View\BarChart;
use App\Modules\Reports\Services\DateRange;
use App\Modules\Reports\Services\SalesReportService;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class DateRangeTest extends TestCase
{
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        // 22:30 UTC = 01:30 next day in Riyadh
        $this->now = new DateTimeImmutable('2026-01-15 22:30:00', new DateTimeZone('UTC'));
    }

    public function test_defaults_to_the_last_seven_local_days(): void
    {
        $range = DateRange::fromInput(null, null, $this->now, 'Asia/Riyadh');

        $this->assertSame(['2026-01-10', '2026-01-16'], [$range->from, $range->to]);
        $this->assertSame(7, $range->length());
    }

    public function test_invalid_dates_fall_back_and_reversed_ranges_are_swapped(): void
    {
        $this->assertSame('2026-01-16', DateRange::fromInput('2026-02-30', 'nope', $this->now, 'Asia/Riyadh')->to);

        $range = DateRange::fromInput('2026-01-20', '2026-01-01', $this->now, 'UTC');
        $this->assertSame(['2026-01-01', '2026-01-20'], [$range->from, $range->to]);
    }

    public function test_ranges_are_capped_at_one_year(): void
    {
        $range = DateRange::fromInput('2015-01-01', '2026-01-15', $this->now, 'UTC');

        $this->assertSame(DateRange::MAX_DAYS, $range->length());
        $this->assertSame('2026-01-15', $range->to);
    }

    public function test_previous_period_has_the_same_length(): void
    {
        $previous = DateRange::fromInput('2026-01-08', '2026-01-14', $this->now, 'UTC')->previous();

        $this->assertSame(['2026-01-01', '2026-01-07'], [$previous->from, $previous->to]);
    }

    public function test_change_percentages(): void
    {
        $this->assertSame(['percent' => 50.0, 'direction' => 'up'], SalesReportService::change(150, 100));
        $this->assertSame(['percent' => -25.0, 'direction' => 'down'], SalesReportService::change(75, 100));
        $this->assertSame(['percent' => null, 'direction' => 'up'], SalesReportService::change(10, 0));
    }

    public function test_csv_cells_are_quoted_and_formula_injection_is_neutralised(): void
    {
        $line = SalesReportService::csvLine(['=HYPERLINK("http://evil")', '+1', '-5.00', '@SUM(A1)', 'He said "hi"', '12.50']);

        $this->assertSame("\"'=HYPERLINK(\"\"http://evil\"\")\",\"+1\",\"-5.00\",\"'@SUM(A1)\",\"He said \"\"hi\"\"\",\"12.50\"\r\n", $line);
    }

    public function test_chart_ticks_are_clean_numbers(): void
    {
        $this->assertSame([[0, 1000, 2000, 3000, 4000], 4000], BarChart::ticks(3484));
        $this->assertSame([[0, 5, 10, 15, 20], 20], BarChart::ticks(17));
        $this->assertSame([[0, 1], 1], BarChart::ticks(1));
    }
}
