<?php

declare(strict_types=1);

namespace Tests\Integration\Orders;

use App\Core\Support\Str;
use App\Modules\Terminals\Services\TerminalService;
use App\Modules\Tenancy\Domain\Restaurant;
use App\Modules\Users\Domain\User;
use Tests\DatabaseTestCase;

final class RefundTest extends DatabaseTestCase
{
    private Restaurant $restaurant;

    private User $manager;

    private int $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->restaurant = $this->factory->restaurant();
        $this->item = $this->factory->item($this->restaurant, $this->factory->category($this->restaurant), 'Shawarma', 1150);
        $this->manager = $this->actingAs($this->factory->user($this->restaurant, 'manager'));

        $this->post('/devices/registers', ['name' => 'Main drawer']);
        $register = (int) $this->db->scalar('SELECT id FROM registers');
        $cookie = $this->post('/devices/pair', ['name' => 'Counter', 'register_id' => (string) $register])->cookie(TerminalService::COOKIE);
        $this->cookies[TerminalService::COOKIE] = $cookie?->value ?? $this->fail('Not paired');
    }

    private function sell(string $method, int $qty): int
    {
        $response = $this->postJson('/pos/orders', [
            'idempotency_key' => Str::uuid(), 'type' => 'takeaway', 'payment_method' => $method,
            'paid' => $method === 'cash' ? '500' : null, 'items' => [['id' => $this->item, 'qty' => $qty]],
        ]);
        $this->assertSame(201, $response->status(), $response->content());

        return (int) json_decode($response->content(), true)['id'];
    }

    private function openShift(string $float): int
    {
        $this->post('/shift/open', ['opening_float' => $float]);

        return (int) $this->db->scalar('SELECT id FROM shifts WHERE closed_at IS NULL');
    }

    private function expectedCash(int $shiftId): string
    {
        $this->get("/shifts/{$shiftId}");
        $shifts = $this->make(\App\Modules\Shifts\Repositories\ShiftRepository::class);
        $shift = $shifts->find($shiftId) ?? $this->fail('No shift');

        return number_format($shifts->totals($shift)->expectedCash() / 100, 2, '.', '');
    }

    public function test_a_completed_order_is_refunded_and_leaves_the_sales_report(): void
    {
        $this->openShift('100');
        $id = $this->sell('cash', 2);                                         // 23.00
        $this->db->execute("UPDATE orders SET status = 'completed', completed_at = NOW() WHERE id = ?", [$id]);

        $response = $this->post("/orders/{$id}/cancel", ['reason' => 'Wrong order']);
        $this->assertSame(303, $response->status());
        $this->assertSame('cancelled', $this->db->scalar('SELECT status FROM orders WHERE id = ?', [$id]));

        $refund = $this->db->selectOne('SELECT cash_minor, card_minor, total_minor, reason FROM refunds');
        $this->assertSame(['cash_minor' => 2300, 'card_minor' => 0, 'total_minor' => 2300, 'reason' => 'Wrong order'], array_map(
            static fn ($v) => is_numeric($v) ? (int) $v : $v,
            $refund ?? [],
        ));
        $this->assertSame(1, (int) $this->db->scalar("SELECT COUNT(*) FROM audit_logs WHERE action = 'order.refunded'"));

        $page = $this->get("/orders/{$id}")->content();
        $this->assertStringContainsString('Refunded', $page);
        $this->assertStringNotContainsString('Refund order', $page, 'No second refund button');
    }

    public function test_a_refund_counts_in_the_shift_that_pays_it_out(): void
    {
        $first = $this->openShift('100');
        $id = $this->sell('cash', 4);                                         // 46.00 cash in shift 1
        $this->post('/shift/close', ['counted_cash' => '146']);
        $this->assertSame('146.00', $this->expectedCash($first));

        $second = $this->openShift('100');
        $this->post("/orders/{$id}/cancel", ['reason' => 'Cold food']);

        $this->assertSame($second, (int) $this->db->scalar('SELECT shift_id FROM refunds'));
        $this->assertSame('146.00', $this->expectedCash($first), 'A closed shift does not change after the fact');
        $this->assertSame('54.00', $this->expectedCash($second), 'The cash left this drawer: 100 - 46');

        $this->post('/shift/close', ['counted_cash' => '54']);
        $this->assertSame(0, (int) $this->db->scalar('SELECT counted_cash_minor - expected_cash_minor FROM shifts WHERE id = ?', [$second]));
    }

    public function test_a_cash_refund_needs_an_open_shift_and_enough_cash(): void
    {
        $this->openShift('0');
        $id = $this->sell('cash', 2);
        $this->post('/shift/close', ['counted_cash' => '23']);

        $this->post("/orders/{$id}/cancel", ['reason' => 'No shift open']);
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM refunds'));
        $this->assertSame('pending', $this->db->scalar('SELECT status FROM orders WHERE id = ?', [$id]));

        $this->openShift('10');                                               // only 10.00 in the drawer
        $this->post("/orders/{$id}/cancel", ['reason' => 'Drawer too low']);
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM refunds'));
        $this->assertSame('pending', $this->db->scalar('SELECT status FROM orders WHERE id = ?', [$id]));
    }

    public function test_a_card_refund_needs_no_drawer(): void
    {
        $this->openShift('0');
        $id = $this->sell('card', 1);
        $this->post('/shift/close', ['counted_cash' => '0']);

        $this->post("/orders/{$id}/cancel", ['reason' => 'Charged twice']);
        $this->assertSame([0, 1150], array_map('intval', array_values($this->db->selectOne('SELECT cash_minor, card_minor FROM refunds') ?? [])));
        $this->assertNull($this->db->scalar('SELECT shift_id FROM refunds'));
    }

    public function test_an_order_is_refunded_only_once(): void
    {
        $this->openShift('100');
        $id = $this->sell('cash', 1);
        $this->post("/orders/{$id}/cancel", ['reason' => 'First time']);
        $this->post("/orders/{$id}/cancel", ['reason' => 'Second time']);

        $this->assertSame(1, (int) $this->db->scalar('SELECT COUNT(*) FROM refunds'));
    }

    public function test_cashiers_cannot_refund(): void
    {
        $this->openShift('100');
        $id = $this->sell('cash', 1);
        $this->actingAs($this->factory->user($this->restaurant, 'cashier'));

        $this->assertSame(403, $this->post("/orders/{$id}/cancel", ['reason' => 'Trying'])->status());
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM refunds'));
    }
}
