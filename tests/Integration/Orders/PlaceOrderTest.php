<?php

declare(strict_types=1);

namespace Tests\Integration\Orders;

use App\Core\Support\Str;
use App\Modules\Tenancy\Domain\Restaurant;
use Tests\DatabaseTestCase;

final class PlaceOrderTest extends DatabaseTestCase
{
    private Restaurant $restaurant;

    private int $shawarma;

    private int $juice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->restaurant = $this->factory->restaurant(['vat_number' => '300000000000003']);
        $category = $this->factory->category($this->restaurant);
        $this->shawarma = $this->factory->item($this->restaurant, $category, 'Chicken shawarma', 1150);
        $this->juice = $this->factory->item($this->restaurant, $category, 'Orange juice', 900);
        $this->actingAs($this->factory->user($this->restaurant, 'cashier'));
    }

    /** @param array<string, mixed> $overrides */
    private function order(array $overrides = []): array
    {
        return $overrides + [
            'idempotency_key' => Str::uuid(),
            'type' => 'takeaway',
            'payment_method' => 'cash',
            'paid' => '50',
            'items' => [['id' => $this->shawarma, 'qty' => 3]],
        ];
    }

    public function test_cash_order_is_priced_from_the_database_with_vat_and_change(): void
    {
        $response = $this->postJson('/pos/orders', $this->order(['items' => [
            ['id' => $this->shawarma, 'qty' => 3, 'price' => '0.01', 'unit_price_minor' => 1],
        ]]));

        $this->assertSame(201, $response->status());
        $body = json_decode($response->content(), true);
        $this->assertSame(['number' => '001', 'total_minor' => 3450, 'paid_minor' => 5000, 'change_minor' => 1550],
            array_intersect_key($body, array_flip(['number', 'total_minor', 'paid_minor', 'change_minor'])));

        $order = $this->db->selectOne('SELECT * FROM orders');
        $this->assertSame([3000, 450, 3450, 1500, 'pending', '2026-01-15'],
            [$order['subtotal_minor'], $order['tax_minor'], $order['total_minor'], $order['tax_rate_bps'], $order['status'], $order['business_date']]);
        $item = $this->db->selectOne('SELECT name, unit_price_minor, quantity, line_total_minor FROM order_items');
        $this->assertSame(['name' => 'Chicken shawarma', 'unit_price_minor' => 1150, 'quantity' => 3, 'line_total_minor' => 3450], $item);
    }

    public function test_numbers_are_sequential_per_day_and_restart_next_day(): void
    {
        $this->postJson('/pos/orders', $this->order());
        $this->postJson('/pos/orders', $this->order());
        $this->clock->advance('+1 day');
        $this->postJson('/pos/orders', $this->order());

        $rows = $this->db->select('SELECT business_date, number FROM orders ORDER BY id');
        $this->assertSame([
            ['business_date' => '2026-01-15', 'number' => 1],
            ['business_date' => '2026-01-15', 'number' => 2],
            ['business_date' => '2026-01-16', 'number' => 1],
        ], $rows);
    }

    public function test_business_date_follows_the_restaurant_time_zone_and_cutoff(): void
    {
        // 01:30 UTC on Jan 16 is 04:30 in Riyadh, after the 04:00 cut-off.
        $this->clock->advance('+16 hours');
        $this->postJson('/pos/orders', $this->order());

        $this->assertSame('2026-01-16', $this->db->scalar('SELECT business_date FROM orders'));
    }

    public function test_late_night_orders_count_towards_the_previous_trading_day(): void
    {
        // 22:30 UTC on Jan 15 is 01:30 on Jan 16 in Riyadh, before the cut-off.
        $this->clock->advance('+13 hours');
        $this->postJson('/pos/orders', $this->order());

        $this->assertSame('2026-01-15', $this->db->scalar('SELECT business_date FROM orders'));
    }

    public function test_numbering_is_independent_per_restaurant(): void
    {
        $this->postJson('/pos/orders', $this->order());
        $other = $this->factory->restaurant();
        $otherItem = $this->factory->item($other, $this->factory->category($other));
        $this->actingAs($this->factory->user($other, 'cashier'));
        $this->postJson('/pos/orders', $this->order(['items' => [['id' => $otherItem, 'qty' => 1]]]));

        $this->assertSame([1, 1], array_map('intval', array_column($this->db->select('SELECT number FROM orders'), 'number')));
    }

    public function test_retrying_the_same_request_never_creates_a_second_order(): void
    {
        $payload = $this->order();
        $first = $this->postJson('/pos/orders', $payload);
        $retry = $this->postJson('/pos/orders', $payload);

        $this->assertSame(201, $first->status());
        $this->assertSame(200, $retry->status());
        $this->assertSame(json_decode($first->content(), true)['id'], json_decode($retry->content(), true)['id']);
        $this->assertSame(1, (int) $this->db->scalar('SELECT COUNT(*) FROM orders'));
    }

    public function test_duplicate_lines_are_merged(): void
    {
        $this->postJson('/pos/orders', $this->order(['paid' => '100', 'items' => [
            ['id' => $this->shawarma, 'qty' => 1],
            ['id' => $this->juice, 'qty' => 1],
            ['id' => $this->shawarma, 'qty' => 2],
            ['id' => $this->shawarma, 'qty' => 1, 'note' => 'no garlic'],
        ]]));

        $lines = $this->db->select('SELECT menu_item_id, quantity, note FROM order_items ORDER BY id');
        $this->assertSame([
            ['menu_item_id' => $this->shawarma, 'quantity' => 3, 'note' => null],
            ['menu_item_id' => $this->juice, 'quantity' => 1, 'note' => null],
            ['menu_item_id' => $this->shawarma, 'quantity' => 1, 'note' => 'no garlic'],
        ], $lines);
    }

    public function test_unavailable_or_foreign_items_reject_the_whole_order_and_consume_no_number(): void
    {
        $other = $this->factory->restaurant();
        $foreign = $this->factory->item($other, $this->factory->category($other));
        $soldOut = $this->factory->item($this->restaurant, $this->factory->category($this->restaurant, 'Other'), 'Sold out', 500, false);

        foreach ([$foreign, $soldOut, 999999] as $id) {
            $response = $this->postJson('/pos/orders', $this->order(['items' => [['id' => $this->shawarma, 'qty' => 1], ['id' => $id, 'qty' => 1]]]));
            $this->assertSame(422, $response->status());
            $this->assertArrayHasKey('items', json_decode($response->content(), true)['errors']);
        }

        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM orders'));
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM order_counters'));
    }

    public function test_cash_below_total_is_rejected_and_card_is_always_exact(): void
    {
        $this->assertSame(422, $this->postJson('/pos/orders', $this->order(['paid' => '34.49']))->status());
        $this->assertSame(422, $this->postJson('/pos/orders', $this->order(['paid' => '2000']))->status());

        $this->postJson('/pos/orders', $this->order(['payment_method' => 'card', 'paid' => '1']));
        $this->assertSame(['paid_minor' => 3450, 'change_minor' => 0], $this->db->selectOne('SELECT paid_minor, change_minor FROM orders'));
    }

    public function test_cash_without_amount_means_exact_cash(): void
    {
        $payload = $this->order();
        unset($payload['paid']);
        $this->postJson('/pos/orders', $payload);

        $this->assertSame(['paid_minor' => 3450, 'change_minor' => 0], $this->db->selectOne('SELECT paid_minor, change_minor FROM orders'));
    }

    public function test_dine_in_requires_an_active_table_of_this_restaurant(): void
    {
        $inactive = $this->factory->table($this->restaurant, 'Closed', false);
        $foreign = $this->factory->table($this->factory->restaurant(), 'Theirs');
        $mine = $this->factory->table($this->restaurant, 'T1');

        foreach ([null, $inactive, $foreign] as $table) {
            $this->assertSame(422, $this->postJson('/pos/orders', $this->order(['type' => 'dine_in', 'dining_table_id' => $table]))->status());
        }
        $this->assertSame(201, $this->postJson('/pos/orders', $this->order(['type' => 'dine_in', 'dining_table_id' => $mine]))->status());
        $this->assertSame($mine, (int) $this->db->scalar('SELECT dining_table_id FROM orders'));
    }

    public function test_takeaway_ignores_any_table_sent(): void
    {
        $this->postJson('/pos/orders', $this->order(['dining_table_id' => $this->factory->table($this->restaurant)]));

        $this->assertNull($this->db->scalar('SELECT dining_table_id FROM orders'));
    }

    public function test_prices_excluding_vat_add_it_on_top(): void
    {
        $this->db->execute('UPDATE restaurants SET prices_include_tax = 0 WHERE id = ?', [$this->restaurant->id]);
        $this->actingAs($this->factory->user($this->restaurant, 'cashier'));

        $this->postJson('/pos/orders', $this->order(['payment_method' => 'card']));

        $this->assertSame([3450, 518, 3968], array_values($this->db->selectOne('SELECT subtotal_minor, tax_minor, total_minor FROM orders')));
    }

    public function test_placing_an_order_signals_the_kitchen(): void
    {
        $before = (int) $this->db->scalar('SELECT kitchen_version FROM restaurants WHERE id = ?', [$this->restaurant->id]);
        $this->postJson('/pos/orders', $this->order());

        $this->assertSame($before + 1, (int) $this->db->scalar('SELECT kitchen_version FROM restaurants WHERE id = ?', [$this->restaurant->id]));
    }

    public function test_malformed_payloads_are_rejected(): void
    {
        $cases = [
            ['items' => []],
            ['items' => [['id' => $this->shawarma, 'qty' => 0]]],
            ['items' => [['id' => $this->shawarma, 'qty' => 1000]]],
            ['idempotency_key' => 'not-a-uuid'],
            ['type' => 'delivery'],
            ['payment_method' => 'crypto'],
            ['paid' => '-1'],
        ];
        foreach ($cases as $override) {
            $this->assertSame(422, $this->postJson('/pos/orders', $this->order($override))->status(), json_encode($override));
        }
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM orders'));
    }

    public function test_kitchen_staff_cannot_take_orders(): void
    {
        $this->actingAs($this->factory->user($this->restaurant, 'kitchen'));

        $this->assertSame(403, $this->postJson('/pos/orders', $this->order())->status());
        $this->assertSame(403, $this->get('/pos')->status());
    }

    public function test_menu_item_deletion_keeps_order_history(): void
    {
        $this->postJson('/pos/orders', $this->order());
        $this->db->execute('DELETE FROM menu_items WHERE id = ?', [$this->shawarma]);

        $this->assertSame(['menu_item_id' => null, 'name' => 'Chicken shawarma'], $this->db->selectOne('SELECT menu_item_id, name FROM order_items'));
    }

    public function test_pos_screen_renders_the_menu(): void
    {
        $html = $this->get('/pos')->content();

        $this->assertStringContainsString('Chicken shawarma', $html);
        $this->assertStringContainsString('id="pos-data"', $html);
    }
}
