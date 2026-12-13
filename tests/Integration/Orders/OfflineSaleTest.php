<?php

declare(strict_types=1);

namespace Tests\Integration\Orders;

use App\Core\Security\PasswordHasher;
use App\Core\Support\Str;
use App\Modules\Tenancy\Domain\Restaurant;
use App\Modules\Users\Domain\User;
use Tests\DatabaseTestCase;

/** Counter sales sent later by a POS that was offline, and discounts sent with the sale. */
final class OfflineSaleTest extends DatabaseTestCase
{
    private Restaurant $restaurant;

    private User $cashier;

    private User $manager;

    private int $item;

    protected function setUp(): void
    {
        parent::setUp();
        // The test clock reads 2026-01-15 09:30:00 UTC (12:30 in Riyadh).
        $this->restaurant = $this->factory->restaurant();
        $this->item = $this->factory->item($this->restaurant, $this->factory->category($this->restaurant), 'Shawarma', 2000);
        $this->manager = $this->factory->user($this->restaurant, 'manager');
        $this->db->execute('UPDATE users SET pin_hash = ? WHERE id = ?', [(new PasswordHasher())->hash('8521'), $this->manager->id]);
        $this->cashier = $this->actingAs($this->factory->user($this->restaurant, 'cashier'));
    }

    /** @param array<string, mixed> $extra */
    private function sell(array $extra = []): \App\Core\Http\Response
    {
        return $this->postJson('/pos/orders', $extra + [
            'idempotency_key' => Str::uuid(), 'type' => 'takeaway', 'payment_method' => 'card',
            'items' => [['id' => $this->item, 'qty' => 2]],
        ]);
    }

    public function test_an_offline_sale_keeps_the_time_it_was_rung_up(): void
    {
        $response = $this->sell(['sold_at' => '2026-01-14T21:10:00Z']);           // last night, 00:10 in Riyadh
        $this->assertSame(201, $response->status(), $response->content());

        $row = $this->db->selectOne('SELECT placed_at, paid_at, business_date FROM orders');
        $this->assertSame(['2026-01-14 21:10:00', '2026-01-14 21:10:00', '2026-01-14'], [$row['placed_at'], $row['paid_at'], $row['business_date']],
            'After midnight but before the 04:00 cut-off: still the previous trading day');
    }

    public function test_sale_times_too_old_or_in_the_future_are_refused(): void
    {
        $this->assertSame(422, $this->sell(['sold_at' => '2026-01-12T09:00:00Z'])->status());
        $this->assertSame(422, $this->sell(['sold_at' => '2026-01-15T10:00:00Z'])->status());
        $this->assertSame(422, $this->sell(['sold_at' => 'yesterday'])->status());
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM orders'));

        // An open ticket (not paid now) ignores it: its time is when it reaches the kitchen.
        $table = $this->factory->table($this->restaurant, 'T1');
        $this->postJson('/pos/orders', ['idempotency_key' => Str::uuid(), 'type' => 'dine_in', 'dining_table_id' => $table,
            'sold_at' => '2026-01-15T08:00:00Z', 'items' => [['id' => $this->item, 'qty' => 1]]]);
        $this->assertSame('2026-01-15 09:30:00', $this->db->scalar('SELECT placed_at FROM orders'));
    }

    public function test_a_discount_goes_with_the_sale_under_the_same_rules_as_tickets(): void
    {
        // A cashier without the permission needs a manager's PIN, checked on the server.
        $this->assertSame(422, $this->sell(['discount' => ['type' => 'percent', 'value' => '10']])->status());
        $this->assertSame(422, $this->sell(['discount' => ['type' => 'percent', 'value' => '10', 'approval' => ['user_id' => $this->manager->id, 'pin' => '0000']]])->status());

        $ok = $this->sell(['discount' => ['type' => 'percent', 'value' => '10', 'reason' => 'Regular', 'approval' => ['user_id' => $this->manager->id, 'pin' => '8521']]]);
        $this->assertSame(201, $ok->status(), $ok->content());
        $row = $this->db->selectOne('SELECT items_total_minor, discount_minor, total_minor, discount_reason FROM orders');
        $this->assertSame([4000, 400, 3600, 'Regular'], [(int) $row['items_total_minor'], (int) $row['discount_minor'], (int) $row['total_minor'], $row['discount_reason']]);
        $audit = json_decode((string) $this->db->scalar("SELECT meta FROM audit_logs WHERE action = 'order.discounted'"), true);
        $this->assertSame([$this->cashier->id, $this->manager->id], [$audit['by'], $audit['approved_by']]);

        // A manager discounts on their own; an amount larger than the items is refused.
        $this->actingAs($this->manager);
        $this->assertSame(201, $this->sell(['discount' => ['type' => 'amount', 'value' => '5']])->status());
        $this->assertSame(422, $this->sell(['discount' => ['type' => 'amount', 'value' => '41']])->status());
    }
}
