<?php

declare(strict_types=1);

namespace Tests\Integration\Inventory;

use App\Core\Support\Str;
use App\Modules\Tenancy\Domain\Restaurant;
use App\Modules\Users\Domain\User;
use Tests\DatabaseTestCase;

final class InventoryTest extends DatabaseTestCase
{
    private Restaurant $restaurant;

    private User $manager;

    private int $burger;

    private int $fries;

    private int $beef;

    private int $buns;

    protected function setUp(): void
    {
        parent::setUp();
        $this->restaurant = $this->factory->restaurant();
        $category = $this->factory->category($this->restaurant);
        $this->burger = $this->factory->item($this->restaurant, $category, 'Burger', 2500);
        $this->fries = $this->factory->item($this->restaurant, $category, 'Fries', 800);
        $this->manager = $this->actingAs($this->factory->user($this->restaurant, 'manager'));

        $this->beef = $this->ingredient('Beef', 'g', '1000', '45');          // 45.00 per kg
        $this->buns = $this->ingredient('Buns', 'pcs', '10', '1.5');         // 1.50 per piece
        $this->post("/inventory/recipes/{$this->burger}", ['ingredient_id' => (string) $this->beef, 'quantity' => '150']);
        $this->post("/inventory/recipes/{$this->burger}", ['ingredient_id' => (string) $this->buns, 'quantity' => '1']);
        $this->post("/inventory/{$this->beef}/move", ['type' => 'purchase', 'quantity' => '5000', 'note' => 'Butcher']);
        $this->post("/inventory/{$this->buns}/move", ['type' => 'purchase', 'quantity' => '40']);
    }

    private function ingredient(string $name, string $unit, string $low, string $cost): int
    {
        $this->post('/inventory', ['name' => $name, 'unit' => $unit, 'low' => $low, 'cost' => $cost]);

        return (int) $this->db->scalar('SELECT id FROM ingredients WHERE name = ?', [$name]);
    }

    private function stock(int $id): int
    {
        return (int) $this->db->scalar('SELECT stock_milli FROM ingredients WHERE id = ?', [$id]);
    }

    /** @param list<array{id: int, qty: int}> $items */
    private function sell(array $items, bool $pay = true): int
    {
        $payload = ['idempotency_key' => Str::uuid(), 'items' => $items] + ($pay
            ? ['type' => 'takeaway', 'payment_method' => 'cash', 'paid' => '500']
            : ['type' => 'dine_in', 'dining_table_id' => $this->factory->table($this->restaurant, 'T' . random_int(1, 99999))]);
        $response = $this->postJson('/pos/orders', $payload);
        $this->assertSame(201, $response->status(), $response->content());

        return (int) json_decode($response->content(), true)['id'];
    }

    public function test_a_paid_sale_takes_its_recipe_out_of_stock(): void
    {
        $this->assertSame([5_000_000, 40_000], [$this->stock($this->beef), $this->stock($this->buns)]);

        $order = $this->sell([['id' => $this->burger, 'qty' => 2], ['id' => $this->fries, 'qty' => 1]]);


        $this->assertSame([4_700_000, 38_000], [$this->stock($this->beef), $this->stock($this->buns)]);
        $sale = $this->db->selectOne("SELECT qty_milli, balance_milli, order_id, user_id FROM stock_movements WHERE type = 'sale' AND ingredient_id = ?", [$this->beef]);
        $this->assertSame([-300_000, 4_700_000, $order, $this->manager->id], array_map('intval', array_values($sale ?? [])));

        $page = $this->get("/inventory/{$this->beef}")->content();
        $this->assertStringContainsString('4700', $page);
        $this->assertStringContainsString('Butcher', $page);
    }

    public function test_an_open_ticket_uses_stock_only_when_paid_and_not_for_voided_lines(): void
    {
        $ticket = $this->sell([['id' => $this->burger, 'qty' => 3]], pay: false);
        $this->assertSame(5_000_000, $this->stock($this->beef), 'Not paid yet');

        $state = (array) json_decode($this->get("/pos/tickets/{$ticket}", [], ['Accept' => 'application/json'])->content(), true);
        $line = (int) $state['items'][0]['id'];                          // the three burgers
        $this->postJson("/pos/tickets/{$ticket}/items", ['version' => $state['version'], 'items' => [['id' => $this->burger, 'qty' => 2]]]);
        $state = (array) json_decode($this->get("/pos/tickets/{$ticket}", [], ['Accept' => 'application/json'])->content(), true);
        $this->postJson("/pos/tickets/{$ticket}/lines/{$line}/void", ['version' => $state['version'], 'reason' => 'Wrong item']);
        $state = (array) json_decode($this->get("/pos/tickets/{$ticket}", [], ['Accept' => 'application/json'])->content(), true);

        $paid = $this->postJson("/pos/tickets/{$ticket}/pay", ['version' => $state['version'], 'payments' => [['method' => 'card']]]);
        $this->assertSame(200, $paid->status(), $paid->content());

        $this->assertSame(5_000_000 - 2 * 150_000, $this->stock($this->beef), 'Only the two burgers that were not voided');
    }

    public function test_a_refund_before_cooking_returns_stock_after_cooking_does_not(): void
    {
        $early = $this->sell([['id' => $this->burger, 'qty' => 2]]);
        $this->post("/orders/{$early}/cancel", ['reason' => 'Changed mind']);
        $this->assertSame(5_000_000, $this->stock($this->beef));
        $this->assertSame(1, (int) $this->db->scalar("SELECT COUNT(*) FROM stock_movements WHERE type = 'return' AND ingredient_id = ?", [$this->beef]));

        $late = $this->sell([['id' => $this->burger, 'qty' => 2]]);
        $this->db->execute("UPDATE orders SET status = 'completed' WHERE id = ?", [$late]);
        $this->post("/orders/{$late}/cancel", ['reason' => 'Cold']);
        $this->assertSame(4_700_000, $this->stock($this->beef), 'The food was made: it is not back on the shelf');
    }

    public function test_refunding_one_item_before_cooking_returns_only_its_ingredients(): void
    {
        $order = $this->sell([['id' => $this->burger, 'qty' => 2]]);
        $line = (int) $this->db->scalar('SELECT id FROM order_items WHERE order_id = ?', [$order]);
        $this->post("/orders/{$order}/refund", ['lines' => [$line => '1'], 'method' => 'cash', 'reason' => 'One too many']);

        $this->assertSame(5_000_000 - 150_000, $this->stock($this->beef));
        $this->assertSame(40_000 - 1_000, $this->stock($this->buns));
    }

    public function test_waste_count_low_stock_and_shortages(): void
    {
        $this->post("/inventory/{$this->buns}/move", ['type' => 'waste', 'quantity' => '5', 'note' => 'Stale']);
        $this->assertSame(35_000, $this->stock($this->buns));

        $this->post("/inventory/{$this->buns}/move", ['type' => 'count', 'quantity' => '8']);
        $this->assertSame(8_000, $this->stock($this->buns));
        $this->assertSame(-27_000, (int) $this->db->scalar("SELECT qty_milli FROM stock_movements WHERE type = 'count'"));

        $this->assertStringContainsString('Buns', $this->get('/dashboard')->content(), 'Below 10 pieces: low stock alert');

        // Sales never wait for stock; the shortage shows instead.
        $this->sell([['id' => $this->burger, 'qty' => 10]]);
        $this->assertSame(-2_000, $this->stock($this->buns));
        $this->assertStringContainsString('Short', $this->get('/inventory')->content());

        $this->post("/inventory/{$this->buns}/move", ['type' => 'waste', 'quantity' => 'lots']);
        $this->assertNotNull(error('quantity'));
        $this->post("/inventory/{$this->buns}/move", ['type' => 'sale', 'quantity' => '1']);
        $this->assertNotNull(error('type'));
    }

    public function test_stock_value_uses_the_cost_per_kg_or_piece(): void
    {
        // 5 kg beef at 45.00 + 40 buns at 1.50 = 225.00 + 60.00
        $this->assertStringContainsString('285.00', $this->get('/inventory')->content());
    }

    public function test_an_ingredient_with_history_is_hidden_not_deleted(): void
    {
        $this->post("/inventory/{$this->beef}/delete");
        $this->assertSame(0, (int) $this->db->scalar('SELECT is_active FROM ingredients WHERE id = ?', [$this->beef]));

        $spare = $this->ingredient('Cheese', 'g', '', '');
        $this->post("/inventory/{$spare}/delete");
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM ingredients WHERE id = ?', [$spare]));

        $this->post('/inventory', ['name' => 'Buns', 'unit' => 'pcs']);
        $this->assertNotNull(error('name'), 'Names are unique per restaurant');
    }

    public function test_cashiers_and_other_restaurants_are_kept_out(): void
    {
        $this->actingAs($this->factory->user($this->restaurant, 'cashier'));
        $this->assertSame(403, $this->get('/inventory')->status());
        $this->assertSame(403, $this->post("/inventory/{$this->beef}/move", ['type' => 'purchase', 'quantity' => '1'])->status());

        $this->actingAs($this->factory->user($this->factory->restaurant(['slug' => 'other']), 'owner'));
        $this->assertSame(404, $this->get("/inventory/{$this->beef}")->status());
        $this->assertSame(404, $this->post("/inventory/{$this->beef}/move", ['type' => 'purchase', 'quantity' => '1'])->status());
        $this->assertSame(404, $this->get("/inventory/recipes/{$this->burger}")->status());
        $this->assertStringNotContainsString('Beef', $this->get('/inventory')->content());
    }
}
