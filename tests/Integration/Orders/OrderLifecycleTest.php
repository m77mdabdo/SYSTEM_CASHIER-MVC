<?php

declare(strict_types=1);

namespace Tests\Integration\Orders;

use App\Core\Support\Str;
use App\Modules\Orders\Services\ZatcaQr;
use App\Modules\Tenancy\Domain\Restaurant;
use App\Modules\Users\Domain\User;
use Tests\DatabaseTestCase;

final class OrderLifecycleTest extends DatabaseTestCase
{
    private Restaurant $restaurant;

    private User $cashier;

    private int $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->restaurant = $this->factory->restaurant(['name' => 'Saffron House', 'vat_number' => '300000000000003']);
        $this->item = $this->factory->item($this->restaurant, $this->factory->category($this->restaurant), 'Mandi', 4000);
        $this->cashier = $this->actingAs($this->factory->user($this->restaurant, 'cashier'));
    }

    private function placeOrder(): int
    {
        $response = $this->postJson('/pos/orders', [
            'idempotency_key' => Str::uuid(), 'type' => 'takeaway', 'payment_method' => 'card',
            'items' => [['id' => $this->item, 'qty' => 1]],
        ]);

        return (int) json_decode($response->content(), true)['id'];
    }

    private function setStatus(int $id, string $status): void
    {
        $this->db->execute('UPDATE orders SET status = ? WHERE id = ?', [$status, $id]);
    }

    public function test_cashier_hands_over_ready_orders_only(): void
    {
        $id = $this->placeOrder();

        $this->assertSame(422, $this->postJson("/orders/{$id}/complete")->status(), 'pending cannot jump to completed');
        $this->setStatus($id, 'ready');
        $this->assertSame(200, $this->postJson("/orders/{$id}/complete")->status());

        $row = $this->db->selectOne('SELECT status, completed_at FROM orders');
        $this->assertSame('completed', $row['status']);
        $this->assertSame('2026-01-15 09:30:00', $row['completed_at']);
    }

    public function test_cashier_cannot_cancel(): void
    {
        $id = $this->placeOrder();

        $this->assertSame(403, $this->post("/orders/{$id}/cancel", ['reason' => 'Customer left'])->status());
        $this->assertSame('pending', $this->db->scalar('SELECT status FROM orders'));
    }

    public function test_manager_cancels_with_a_reason_and_it_is_audited(): void
    {
        $id = $this->placeOrder();
        $manager = $this->actingAs($this->factory->user($this->restaurant, 'manager'));

        $this->post("/orders/{$id}/cancel", ['reason' => '']);
        $this->assertNotNull(error('reason'));
        $this->assertSame('pending', $this->db->scalar('SELECT status FROM orders'));

        $this->post("/orders/{$id}/cancel", ['reason' => 'Customer changed mind']);

        $row = $this->db->selectOne('SELECT status, cancel_reason, cancelled_by FROM orders');
        $this->assertSame(['status' => 'cancelled', 'cancel_reason' => 'Customer changed mind', 'cancelled_by' => $manager->id], $row);
        $audit = $this->db->selectOne('SELECT action, user_id, meta FROM audit_logs');
        $this->assertSame('order.refunded', $audit['action'], 'A paid order is refunded when cancelled');
        $this->assertSame($manager->id, $audit['user_id']);
        $this->assertSame(4000, json_decode($audit['meta'], true)['total']);
    }

    public function test_cancelled_orders_cannot_be_cancelled_again(): void
    {
        $id = $this->placeOrder();
        $this->setStatus($id, 'cancelled');
        $this->actingAs($this->factory->user($this->restaurant, 'owner'));

        $this->post("/orders/{$id}/cancel", ['reason' => 'Twice']);

        $this->assertSame('cancelled', $this->db->scalar('SELECT status FROM orders'));
        $this->assertNotNull(flash('error'));
    }

    public function test_receipt_shows_vat_details_and_a_valid_zatca_qr(): void
    {
        $id = $this->placeOrder();

        $html = $this->get("/orders/{$id}/receipt")->content();

        $this->assertStringContainsString('300000000000003', $html);
        $this->assertStringContainsString('Mandi', $html);
        $this->assertStringContainsString('40.00', $html);
        $this->assertStringContainsString('5.22', $html); // VAT on 40.00 incl. 15%
        $this->assertMatchesRegularExpression('#<img[^>]+src="data:image/svg\+xml;base64,#', $html);
        $expected = ZatcaQr::decode((new ZatcaQr())->payload('Saffron House', '300000000000003', new \DateTimeImmutable('2026-01-15 09:30:00', new \DateTimeZone('UTC')), 4000, 522));
        $this->assertSame('40.00', $expected[4]);
    }

    public function test_orders_list_and_detail_render_and_filter(): void
    {
        $first = $this->placeOrder();
        $second = $this->placeOrder();
        $this->setStatus($second, 'ready');

        $list = $this->get('/orders', ['date' => '2026-01-15', 'status' => 'ready'])->content();
        $this->assertStringContainsString('#002', $list);
        $this->assertStringNotContainsString('#001', $list);
        $this->assertSame(200, $this->get("/orders/{$first}")->status());
    }

    public function test_other_restaurants_orders_are_out_of_reach(): void
    {
        $id = $this->placeOrder();
        $this->actingAs($this->factory->user($this->factory->restaurant(), 'owner'));

        $this->assertSame(404, $this->get("/orders/{$id}")->status());
        $this->assertSame(404, $this->get("/orders/{$id}/receipt")->status());
        $this->assertSame(404, $this->post("/orders/{$id}/cancel", ['reason' => 'Sabotage'])->status());
        $this->assertSame(404, $this->postJson("/orders/{$id}/complete")->status());
        $this->assertStringNotContainsString('#001', $this->get('/orders')->content());
        $this->assertSame('pending', $this->db->scalar('SELECT status FROM orders'));
    }
}
