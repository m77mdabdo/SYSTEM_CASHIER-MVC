<?php

declare(strict_types=1);

namespace Tests\Integration\Reports;

use App\Core\Support\Str;
use App\Modules\Tenancy\Domain\Restaurant;
use Tests\DatabaseTestCase;

final class SalesReportTest extends DatabaseTestCase
{
    private Restaurant $restaurant;

    private int $burger;

    private int $tea;

    protected function setUp(): void
    {
        parent::setUp();
        $this->restaurant = $this->factory->restaurant();
        $category = $this->factory->category($this->restaurant);
        $this->burger = $this->factory->item($this->restaurant, $category, 'Burger', 2000);
        $this->tea = $this->factory->item($this->restaurant, $category, 'Tea', 400);
    }

    /** @param list<array{id: int, qty: int}> $items */
    private function sell(array $items, string $method = 'cash'): int
    {
        $this->actingAs($this->factory->user($this->restaurant, 'cashier'));
        $response = $this->postJson('/pos/orders', ['idempotency_key' => Str::uuid(), 'type' => 'takeaway', 'payment_method' => $method, 'items' => $items]);

        return (int) json_decode($response->content(), true)['id'];
    }

    private function seedSales(): void
    {
        $this->sell([['id' => $this->burger, 'qty' => 2], ['id' => $this->tea, 'qty' => 1]]);          // 44.00 cash
        $this->sell([['id' => $this->tea, 'qty' => 3]], 'card');                                       // 12.00 card
        $cancelled = $this->sell([['id' => $this->burger, 'qty' => 5]]);                              // 100.00 → cancelled
        $this->actingAs($this->factory->user($this->restaurant, 'manager'));
        $this->post("/orders/{$cancelled}/cancel", ['reason' => 'Test cancel']);
        $this->clock->advance('-1 day');
        $this->sell([['id' => $this->burger, 'qty' => 1]]);                                            // yesterday 20.00
        $this->clock->advance('+1 day');
    }

    public function test_report_totals_exclude_cancelled_orders(): void
    {
        $this->seedSales();
        $this->actingAs($this->factory->user($this->restaurant, 'owner'));

        $html = $this->get('/reports', ['from' => '2026-01-15', 'to' => '2026-01-15'])->content();

        $this->assertStringContainsString('56.00', $html);     // 44 + 12 gross
        $this->assertStringContainsString('100.00', $html);    // cancelled amount shown separately
        $this->assertStringContainsString('180%', $html);    // vs yesterday 20.00
        $this->assertStringContainsString('<svg class="chart"', $html);
    }

    public function test_top_items_and_cashier_breakdown(): void
    {
        $this->seedSales();
        $this->actingAs($this->factory->user($this->restaurant, 'owner'));
        $repo = $this->make(\App\Modules\Reports\Repositories\SalesReportRepository::class);

        $this->assertSame([
            ['name' => 'Tea', 'quantity' => 4, 'gross' => 1600],
            ['name' => 'Burger', 'quantity' => 2, 'gross' => 4000],
        ], $repo->topItems('2026-01-15', '2026-01-15'));
        $summary = $repo->summary('2026-01-15', '2026-01-15');
        $this->assertSame([2, 5600, 1, 10000, 4400, 1200], [$summary['orders'], $summary['gross'], $summary['cancelled'], $summary['cancelled_amount'], $summary['cash'], $summary['card']]);
        $this->assertSame($summary['gross'], $summary['net'] + $summary['tax']);
    }

    public function test_hours_are_reported_in_local_time(): void
    {
        $this->sell([['id' => $this->tea, 'qty' => 1]]); // 09:30 UTC = 12:30 Riyadh
        $this->actingAs($this->factory->user($this->restaurant, 'owner'));

        $hours = $this->make(\App\Modules\Reports\Repositories\SalesReportRepository::class)->byHour('2026-01-15', '2026-01-15', '+03:00');

        $this->assertSame([12 => ['orders' => 1, 'gross' => 400]], $hours);
    }

    public function test_csv_export_has_bom_headers_and_rows(): void
    {
        $this->seedSales();
        $this->actingAs($this->factory->user($this->restaurant, 'owner'));

        $response = $this->get('/reports/export', ['from' => '2026-01-14', 'to' => '2026-01-15']);

        $this->assertSame('text/csv; charset=UTF-8', $response->header('Content-Type'));
        $this->assertStringContainsString('sales_2026-01-14_2026-01-15.csv', (string) $response->header('Content-Disposition'));
        $lines = explode("\r\n", trim($response->content()));
        $this->assertStringStartsWith("\u{FEFF}\"Business date\"", $lines[0]);
        $this->assertCount(5, $lines); // header + 4 orders (cancelled included, with reason)
        $this->assertStringContainsString('Test cancel', $response->content());
    }

    public function test_reports_are_tenant_scoped_and_permissioned(): void
    {
        $this->seedSales();
        $this->actingAs($this->factory->user($this->factory->restaurant(), 'owner'));
        $this->assertStringNotContainsString('56.00', $this->get('/reports', ['from' => '2026-01-15', 'to' => '2026-01-15'])->content());

        $this->actingAs($this->factory->user($this->restaurant, 'cashier'));
        $this->assertSame(403, $this->get('/reports')->status());
        $this->assertSame(403, $this->get('/reports/export')->status());
        $this->assertSame(403, $this->get('/dashboard')->status());
    }

    public function test_dashboard_renders_todays_numbers(): void
    {
        $this->seedSales();
        $this->actingAs($this->factory->user($this->restaurant, 'manager'));

        $html = $this->get('/dashboard')->content();

        $this->assertStringContainsString('56.00', $html);
        $this->assertStringContainsString('Tea', $html);
    }
}
