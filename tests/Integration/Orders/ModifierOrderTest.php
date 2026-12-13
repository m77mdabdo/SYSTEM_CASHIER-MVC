<?php

declare(strict_types=1);

namespace Tests\Integration\Orders;

use App\Core\Support\Str;
use App\Modules\Tenancy\Domain\Restaurant;
use Tests\DatabaseTestCase;

final class ModifierOrderTest extends DatabaseTestCase
{
    private Restaurant $restaurant;

    private int $burger;

    /** @var array<string, int> */
    private array $mod = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->restaurant = $this->factory->restaurant();
        $this->burger = $this->factory->item($this->restaurant, $this->factory->category($this->restaurant), 'Burger', 2000);
        $this->actingAs($this->factory->user($this->restaurant, 'manager'));

        // Size: exactly one. Extras: up to two.
        $this->post('/catalog/modifiers', ['name' => 'Size', 'min_select' => '1', 'max_select' => '1']);
        $this->post('/catalog/modifiers', ['name' => 'Extras', 'min_select' => '0', 'max_select' => '2']);
        [$size, $extras] = array_map('intval', array_column($this->db->select('SELECT id FROM modifier_groups ORDER BY id'), 'id'));
        foreach ([[$size, 'Regular', ''], [$size, 'Large', '5'], [$extras, 'Cheese', '3'], [$extras, 'Egg', '4.50'], [$extras, 'Bacon', '6']] as [$group, $name, $price]) {
            $this->post("/catalog/modifiers/{$group}/options", ['name' => $name, 'price' => $price]);
            $this->mod[$name] = (int) $this->db->scalar('SELECT id FROM modifiers WHERE name = ?', [$name]);
        }
        $this->post("/catalog/items/{$this->burger}", [
            'category_id' => (string) $this->db->scalar('SELECT category_id FROM menu_items WHERE id = ?', [$this->burger]),
            'name' => 'Burger', 'price' => '20', 'is_available' => '1', 'modifier_groups' => [(string) $size, (string) $extras],
        ]);
    }

    /** @param list<array<string, mixed>> $items */
    private function order(array $items): \App\Core\Http\Response
    {
        return $this->postJson('/pos/orders', [
            'idempotency_key' => Str::uuid(), 'type' => 'takeaway', 'payment_method' => 'card', 'items' => $items,
        ]);
    }

    public function test_modifier_prices_come_from_the_database_and_are_snapshotted(): void
    {
        $response = $this->order([
            ['id' => $this->burger, 'qty' => 2, 'modifiers' => [$this->mod['Large'], $this->mod['Cheese'], $this->mod['Egg']], 'price' => 1],
            ['id' => $this->burger, 'qty' => 1, 'modifiers' => [$this->mod['Egg'], $this->mod['Cheese'], $this->mod['Large']]],
        ]);
        $this->assertSame(201, $response->status(), $response->content());

        // Same item + same options (any order) merges into one line: 20 + 5 + 3 + 4.50 = 32.50 × 3.
        $line = $this->db->selectOne('SELECT unit_price_minor, quantity, line_total_minor, modifiers FROM order_items');
        $this->assertSame([3250, 3, 9750], [(int) $line['unit_price_minor'], (int) $line['quantity'], (int) $line['line_total_minor']]);
        $this->assertSame(
            [
                ['id' => $this->mod['Large'], 'group' => 'Size', 'name' => 'Large', 'price_minor' => 500],
                ['id' => $this->mod['Cheese'], 'group' => 'Extras', 'name' => 'Cheese', 'price_minor' => 300],
                ['id' => $this->mod['Egg'], 'group' => 'Extras', 'name' => 'Egg', 'price_minor' => 450],
            ],
            json_decode((string) $line['modifiers'], true),
        );

        // Renaming or repricing an option later never changes the sold order.
        $this->post("/catalog/modifiers/options/{$this->mod['Cheese']}", ['name' => 'Cheddar', 'price' => '9', 'is_available' => '1']);
        $id = (int) $this->db->scalar('SELECT id FROM orders');
        $this->assertStringContainsString('Cheese', $this->get("/orders/{$id}")->content());
        $this->assertStringContainsString('Cheese', $this->get("/orders/{$id}/receipt")->content());
    }

    public function test_group_rules_are_enforced(): void
    {
        $this->assertSame(422, $this->order([['id' => $this->burger, 'qty' => 1]])->status(), 'Size is required');
        $this->assertSame(422, $this->order([['id' => $this->burger, 'qty' => 1, 'modifiers' => [$this->mod['Regular'], $this->mod['Large']]]])->status(), 'Only one size');
        $this->assertSame(422, $this->order([['id' => $this->burger, 'qty' => 1, 'modifiers' => [$this->mod['Regular'], $this->mod['Cheese'], $this->mod['Egg'], $this->mod['Bacon']]]])->status(), 'At most two extras');
        $this->assertSame(201, $this->order([['id' => $this->burger, 'qty' => 1, 'modifiers' => [$this->mod['Regular']]]])->status());
        $this->assertSame(1, (int) $this->db->scalar('SELECT COUNT(*) FROM orders'));
    }

    public function test_unavailable_foreign_or_unoffered_options_are_refused(): void
    {
        $this->post("/catalog/modifiers/options/{$this->mod['Bacon']}", ['name' => 'Bacon', 'price' => '6']);
        $this->assertSame(422, $this->order([['id' => $this->burger, 'qty' => 1, 'modifiers' => [$this->mod['Regular'], $this->mod['Bacon']]]])->status(), 'Sold out');

        $other = $this->factory->restaurant(['slug' => 'other']);
        $this->db->execute("INSERT INTO modifier_groups (restaurant_id, name) VALUES (?, 'Theirs')", [$other->id]);
        $this->db->execute("INSERT INTO modifiers (restaurant_id, modifier_group_id, name, price_minor) VALUES (?, LAST_INSERT_ID(), 'Gold leaf', 0)", [$other->id]);
        $foreign = (int) $this->db->scalar("SELECT id FROM modifiers WHERE name = 'Gold leaf'");
        $this->assertSame(422, $this->order([['id' => $this->burger, 'qty' => 1, 'modifiers' => [$this->mod['Regular'], $foreign]]])->status());

        $plain = $this->factory->item($this->restaurant, (int) $this->db->scalar('SELECT MIN(id) FROM categories'), 'Water', 200);
        $this->assertSame(422, $this->order([['id' => $plain, 'qty' => 1, 'modifiers' => [$this->mod['Cheese']]]])->status(), 'Not offered on water');
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM orders'));
    }

    public function test_kitchen_screens_can_follow_one_station(): void
    {
        $this->post('/catalog/stations', ['name' => 'Grill']);
        $this->post('/catalog/stations', ['name' => 'Drinks']);
        [$grill, $drinks] = array_map('intval', array_column($this->db->select('SELECT id FROM kitchen_stations ORDER BY id'), 'id'));
        $food = (int) $this->db->scalar('SELECT category_id FROM menu_items WHERE id = ?', [$this->burger]);
        $this->post("/catalog/categories/{$food}", ['name' => 'Main dishes', 'is_active' => '1', 'station_id' => (string) $grill]);
        $this->post('/catalog/categories', ['name' => 'Drinks']);
        $drinkCat = (int) $this->db->scalar("SELECT id FROM categories WHERE name = 'Drinks'");
        $this->post("/catalog/categories/{$drinkCat}", ['name' => 'Drinks', 'is_active' => '1', 'station_id' => (string) $drinks]);
        $cola = $this->factory->item($this->restaurant, $drinkCat, 'Cola', 500);

        $this->order([['id' => $this->burger, 'qty' => 1, 'modifiers' => [$this->mod['Regular']]], ['id' => $cola, 'qty' => 2]]);
        $this->order([['id' => $cola, 'qty' => 1]]);

        $feed = fn (string $q): array => json_decode($this->get('/kitchen/feed' . $q, [], ['Accept' => 'application/json'])->content(), true)['orders'];
        $this->assertCount(2, $feed(''));
        $grillView = $feed("?station={$grill}");
        $this->assertCount(1, $grillView, 'The drinks-only order does not reach the grill');
        $this->assertSame(['Burger'], array_column($grillView[0]['items'], 'name'));
        $this->assertSame(['Regular'], $grillView[0]['items'][0]['modifiers']);
        $this->assertCount(2, $feed("?station={$drinks}"));
    }

    public function test_options_change_stock_and_a_minus_never_goes_below_zero(): void
    {
        $this->post('/inventory', ['name' => 'Cheese slices', 'unit' => 'pcs']);
        $this->post('/inventory', ['name' => 'Beef', 'unit' => 'g']);
        [$slices, $beef] = array_map('intval', array_column($this->db->select('SELECT id FROM ingredients ORDER BY id'), 'id'));
        $this->post("/inventory/recipes/{$this->burger}", ['ingredient_id' => (string) $beef, 'quantity' => '150']);
        $this->post("/inventory/modifiers/{$this->mod['Large']}", ['ingredient_id' => (string) $beef, 'quantity' => '50']);
        $this->post("/inventory/modifiers/{$this->mod['Cheese']}", ['ingredient_id' => (string) $slices, 'quantity' => '2']);
        // A "minus" larger than what the burger has: the line uses none, never a negative amount.
        $this->post("/inventory/modifiers/{$this->mod['Regular']}", ['ingredient_id' => (string) $beef, 'quantity' => '-500']);
        $this->assertStringContainsString('-500', $this->get("/inventory/modifiers/{$this->mod['Regular']}")->content());

        $this->assertSame(201, $this->order([
            ['id' => $this->burger, 'qty' => 2, 'modifiers' => [$this->mod['Large'], $this->mod['Cheese']]],   // 200 g beef, 2 slices each
            ['id' => $this->burger, 'qty' => 1, 'modifiers' => [$this->mod['Regular']]],                       // 0 g beef
        ])->status());

        $stock = fn (int $id): int => (int) $this->db->scalar('SELECT stock_milli FROM ingredients WHERE id = ?', [$id]);
        $this->assertSame(-400_000, $stock($beef));
        $this->assertSame(-4_000, $stock($slices));
        $this->assertNotNull(json_decode((string) $this->db->scalar('SELECT modifiers FROM order_items LIMIT 1'), true)[0]['id'] ?? null, 'The snapshot keeps the option id');
    }
}
