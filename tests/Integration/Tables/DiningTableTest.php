<?php

declare(strict_types=1);

namespace Tests\Integration\Tables;

use Tests\DatabaseTestCase;

final class DiningTableTest extends DatabaseTestCase
{
    public function test_tables_are_created_with_unique_names(): void
    {
        $restaurant = $this->factory->restaurant();
        $this->actingAs($this->factory->user($restaurant, 'manager'));

        $this->post('/tables', ['name' => 'Terrace 1', 'seats' => '6']);
        $this->post('/tables', ['name' => 'Terrace 1', 'seats' => '2']);

        $this->assertNotNull(error('name'));
        $this->assertSame(['name' => 'Terrace 1', 'seats' => 6], $this->db->selectOne('SELECT name, seats FROM dining_tables'));
        $this->assertSame(200, $this->get('/tables')->status());
    }

    public function test_table_with_open_orders_cannot_be_deleted(): void
    {
        $restaurant = $this->factory->restaurant();
        $table = $this->factory->table($restaurant);
        $user = $this->actingAs($this->factory->user($restaurant, 'owner'));
        $this->db->insert(
            "INSERT INTO orders (restaurant_id, business_date, number, type, dining_table_id, status, payment_method,
                subtotal_minor, tax_minor, total_minor, paid_minor, tax_rate_bps, idempotency_key, cashier_id, placed_at)
             VALUES (?, '2026-01-15', 1, 'dine_in', ?, 'preparing', 'cash', 870, 130, 1000, 1000, 1500, UUID(), ?, NOW())",
            [$restaurant->id, $table, $user->id],
        );

        $this->post("/tables/{$table}/delete");

        $this->assertSame(1, (int) $this->db->scalar('SELECT COUNT(*) FROM dining_tables'));
        $this->assertNotNull(flash('error'));
    }

    public function test_tables_can_be_edited_and_deactivated(): void
    {
        $restaurant = $this->factory->restaurant();
        $table = $this->factory->table($restaurant);
        $this->actingAs($this->factory->user($restaurant, 'owner'));

        $this->assertSame(200, $this->get("/tables/{$table}/edit")->status());
        $this->post("/tables/{$table}", ['name' => 'VIP', 'seats' => '10', 'is_active' => '0']);

        $this->assertSame(['name' => 'VIP', 'seats' => 10, 'is_active' => 0], $this->db->selectOne('SELECT name, seats, is_active FROM dining_tables'));
    }

    public function test_other_restaurants_tables_are_out_of_reach(): void
    {
        $theirs = $this->factory->table($this->factory->restaurant(), 'Theirs');
        $this->actingAs($this->factory->user($this->factory->restaurant(), 'owner'));

        $this->assertSame(404, $this->get("/tables/{$theirs}/edit")->status());
        $this->assertSame(404, $this->post("/tables/{$theirs}/delete")->status());
    }

    public function test_kitchen_staff_cannot_manage_tables(): void
    {
        $this->actingAs($this->factory->user($this->factory->restaurant(), 'kitchen'));

        $this->assertSame(403, $this->get('/tables')->status());
    }
}
