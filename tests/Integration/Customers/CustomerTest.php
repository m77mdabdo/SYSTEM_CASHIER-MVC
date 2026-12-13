<?php

declare(strict_types=1);

namespace Tests\Integration\Customers;

use App\Core\Support\Str;
use App\Modules\Customers\Domain\Phone;
use App\Modules\Tenancy\Domain\Restaurant;
use App\Modules\Users\Domain\User;
use Tests\DatabaseTestCase;

final class CustomerTest extends DatabaseTestCase
{
    private Restaurant $restaurant;

    private User $cashier;

    private int $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->restaurant = $this->factory->restaurant();
        $this->item = $this->factory->item($this->restaurant, $this->factory->category($this->restaurant), 'Shawarma', 1150);
        $this->cashier = $this->actingAs($this->factory->user($this->restaurant, 'cashier'));
    }

    /** @return array<string, mixed> */
    private function sell(?string $phone, ?string $name = null, int $qty = 1): array
    {
        $response = $this->postJson('/pos/orders', [
            'idempotency_key' => Str::uuid(), 'type' => 'takeaway', 'payment_method' => 'card',
            'customer_phone' => $phone, 'customer_name' => $name, 'items' => [['id' => $this->item, 'qty' => $qty]],
        ]);

        return ['status' => $response->status(), 'body' => (array) json_decode($response->content(), true)];
    }

    /** @return array<string, mixed>|null */
    private function lookup(string $phone): ?array
    {
        $response = $this->get('/pos/customers', ['phone' => $phone], ['Accept' => 'application/json']);
        $this->assertSame(200, $response->status());

        return json_decode($response->content(), true)['customer'];
    }

    public function test_phone_numbers_are_kept_as_digits(): void
    {
        $this->assertSame('966551234567', Phone::normalize('+966 55 123 4567'));
        $this->assertSame('966551234567', Phone::normalize('00966551234567'));
        $this->assertSame('0551234567', Phone::normalize('٠٥٥١٢٣٤٥٦٧'));
        $this->assertNull(Phone::normalize('12345'));
        $this->assertNull(Phone::normalize('call me'));
    }

    public function test_the_first_order_saves_the_customer_and_the_next_one_finds_them(): void
    {
        $this->assertNull($this->lookup('0551234567'));

        $this->assertSame(201, $this->sell('055 123 4567', 'Huda')['status']);
        $this->assertSame(['name' => 'Huda', 'visits' => 1, 'notes' => null], $this->lookup('0551234567'));

        // Same number, typed differently, no name: the order still gets the saved name.
        $second = $this->sell('0551234567', null, 2);
        $this->assertSame('Huda', $second['body']['customer_name']);
        $this->assertSame(1, (int) $this->db->scalar('SELECT COUNT(*) FROM customers'));
        $this->assertSame(2, $this->lookup('0551234567')['visits']);

        // A different name at the till never renames a saved customer.
        $this->sell('0551234567', 'Someone else');
        $this->assertSame('Huda', $this->db->scalar('SELECT name FROM customers'));
    }

    public function test_an_invalid_phone_is_refused_and_no_phone_saves_nobody(): void
    {
        $this->assertSame(422, $this->sell('123', 'Short')['status']);
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM orders'));

        $this->assertSame(201, $this->sell(null, 'Walk-in')['status']);
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM customers'));
    }

    public function test_managers_see_history_and_spend_without_refunded_orders(): void
    {
        $this->sell('0551234567', 'Huda', 2);                                  // 23.00
        $refunded = $this->sell('0551234567', null, 4)['body']['id'];          // 46.00, refunded below
        $customer = (int) $this->db->scalar('SELECT id FROM customers');

        $this->assertSame(403, $this->get('/customers')->status(), 'Cashiers only look up at the till');

        $this->actingAs($this->factory->user($this->restaurant, 'manager'));
        $this->post("/orders/{$refunded}/cancel", ['reason' => 'Wrong order']);

        $list = $this->get('/customers', ['q' => 'hud'])->content();
        $this->assertStringContainsString('Huda', $list);
        $this->assertStringContainsString('23.00', $list);

        $this->post("/customers/{$customer}", ['name' => 'Huda A.', 'notes' => 'No onions']);
        $page = $this->get("/customers/{$customer}")->content();
        $this->assertStringContainsString('Huda A.', $page);
        $this->assertStringContainsString('No onions', $page);

        $this->actingAs($this->cashier);
        $this->assertSame('No onions', $this->lookup('0551234567')['notes']);
    }

    public function test_customers_belong_to_one_restaurant(): void
    {
        $this->sell('0551234567', 'Huda');
        $customer = (int) $this->db->scalar('SELECT id FROM customers');

        $this->actingAs($this->factory->user($this->factory->restaurant(['slug' => 'other']), 'owner'));
        $this->assertNull($this->lookup('0551234567'));
        $this->assertSame(404, $this->get("/customers/{$customer}")->status());
        $this->assertStringNotContainsString('Huda', $this->get('/customers')->content());
    }
}
