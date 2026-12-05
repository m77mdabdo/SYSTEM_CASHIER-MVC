<?php

declare(strict_types=1);

namespace Tests\Integration\Shifts;

use App\Core\Support\Str;
use App\Modules\Orders\Services\OrderService;
use App\Modules\Terminals\Services\TerminalService;
use App\Modules\Tenancy\Domain\Restaurant;
use App\Modules\Users\Domain\User;
use Tests\DatabaseTestCase;

final class ShiftTest extends DatabaseTestCase
{
    private Restaurant $restaurant;

    private User $manager;

    private User $cashier;

    private int $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->restaurant = $this->factory->restaurant();
        $this->item = $this->factory->item($this->restaurant, $this->factory->category($this->restaurant), 'Shawarma', 1150);
        $this->cashier = $this->factory->user($this->restaurant, 'cashier');
        $this->manager = $this->actingAs($this->factory->user($this->restaurant, 'manager'));

        $this->post('/devices/registers', ['name' => 'Main drawer']);
        $register = (int) $this->db->scalar('SELECT id FROM registers');
        $cookie = $this->post('/devices/pair', ['name' => 'Counter', 'register_id' => (string) $register])->cookie(TerminalService::COOKIE);
        $this->cookies[TerminalService::COOKIE] = $cookie?->value ?? $this->fail('Not paired');
        $this->actingAs($this->cashier);
    }

    /** @return array{status: int, body: array<string, mixed>, key: string} */
    private function sell(string $method = 'cash', int $qty = 2, ?string $key = null): array
    {
        $key ??= Str::uuid();
        $response = $this->postJson('/pos/orders', [
            'idempotency_key' => $key, 'type' => 'takeaway', 'payment_method' => $method,
            'paid' => $method === 'cash' ? '100' : null, 'items' => [['id' => $this->item, 'qty' => $qty]],
        ]);

        return ['status' => $response->status(), 'body' => (array) json_decode($response->content(), true), 'key' => $key];
    }

    private function shiftId(): int
    {
        return (int) $this->db->scalar('SELECT id FROM shifts ORDER BY id DESC LIMIT 1');
    }

    public function test_a_register_device_sells_only_during_an_open_shift(): void
    {
        $blocked = $this->sell();
        $this->assertSame(422, $blocked['status']);
        $this->assertStringContainsString('shift', strtolower((string) $blocked['body']['message']));
        $this->assertStringContainsString('pos-gate', $this->get('/pos')->content());

        $this->assertRedirectsTo('/pos', $this->post('/shift/open', ['opening_float' => '200.00']));
        $this->assertStringNotContainsString('pos-gate', $this->get('/pos')->content());

        $sale = $this->sell();
        $this->assertSame(201, $sale['status']);
        $this->assertSame($this->shiftId(), (int) $this->db->scalar('SELECT shift_id FROM orders'));
    }

    public function test_browsers_without_a_register_sell_without_shifts(): void
    {
        $this->cookies = [];
        $this->assertSame(201, $this->sell()['status']);
        $this->assertNull($this->db->scalar('SELECT shift_id FROM orders'));
    }

    public function test_one_open_shift_per_register(): void
    {
        $this->post('/shift/open', ['opening_float' => '200']);
        $this->post('/shift/open', ['opening_float' => '50']);

        $this->assertSame(1, (int) $this->db->scalar('SELECT COUNT(*) FROM shifts'));
        $this->assertNotNull(flash('error') ?? error('general'));
    }

    public function test_blind_close_records_expected_counted_and_difference(): void
    {
        $this->post('/shift/open', ['opening_float' => '200.00']);
        $this->sell('cash', 2);                                // 23.00 cash
        $this->sell('card', 1);                                // 11.50 card
        $cancelled = $this->sell('cash', 4);                   // 46.00 cash, then refunded
        $this->make(OrderService::class)->cancel((int) $cancelled['body']['id'], $this->manager, 'Customer left');

        $this->post('/shift/cash', ['type' => 'out', 'amount' => '30', 'reason' => 'Bread supplier']);
        $this->post('/shift/cash', ['type' => 'in', 'amount' => '10', 'reason' => 'Change from the safe']);
        $this->post('/shift/cash', ['type' => 'out', 'amount' => '9999', 'reason' => 'Too much']);
        $this->assertSame(2, (int) $this->db->scalar('SELECT COUNT(*) FROM cash_movements'), 'Cannot pay out more than the drawer holds');

        // The cashier never sees the expected amount.
        $page = $this->get('/shift')->content();
        $this->assertStringNotContainsString('203.00', $page);

        $response = $this->post('/shift/close', ['counted_cash' => '201.50', 'close_note' => 'Short by a coin roll']);
        $this->assertRedirectsTo('/shift', $response);

        // 200 + 23 + 10 - 30 = 203.00 expected; counted 201.50 → 1.50 short.
        $shift = $this->db->selectOne('SELECT expected_cash_minor, counted_cash_minor, open_register_id, closed_by FROM shifts');
        $this->assertSame([20300, 20150, null, $this->cashier->id], [
            (int) $shift['expected_cash_minor'], (int) $shift['counted_cash_minor'], $shift['open_register_id'], (int) $shift['closed_by'],
        ]);
        $meta = json_decode((string) $this->db->scalar("SELECT meta FROM audit_logs WHERE action = 'shift.closed'"), true);
        $this->assertSame(-150, $meta['difference']);

        // Selling stops again until the next shift; an earlier order retried still returns.
        $this->assertSame(422, $this->sell()['status']);
        $this->assertSame(200, $this->sell('cash', 2, $cancelled['key'])['status']);
    }

    public function test_managers_see_the_x_and_z_reports_cashiers_do_not(): void
    {
        $this->post('/shift/open', ['opening_float' => '100']);
        $this->sell();
        $id = $this->shiftId();
        $this->assertSame(403, $this->get("/shifts/{$id}")->status());
        $this->assertSame(403, $this->get('/shifts')->status());

        $this->actingAs($this->manager);
        $x = $this->get("/shifts/{$id}")->content();
        $this->assertStringContainsString('123.00', $x, 'Expected cash: 100 float + 23 sales');
        $this->assertStringContainsString('Main drawer', $this->get('/shifts')->content());

        $this->assertRedirectsTo("/shifts/{$id}", $this->post('/shift/close', ['counted_cash' => '125']));
        $z = $this->get("/shifts/{$id}")->content();
        $this->assertStringContainsString('2.00', $z);
    }

    public function test_shifts_of_another_restaurant_are_hidden(): void
    {
        $this->post('/shift/open', ['opening_float' => '100']);
        $id = $this->shiftId();

        $this->actingAs($this->factory->user($this->factory->restaurant(['slug' => 'other']), 'owner'));
        $this->assertSame(404, $this->get("/shifts/{$id}")->status());
        $this->assertStringNotContainsString('Main drawer', $this->get('/shifts')->content());
    }
}
