<?php

declare(strict_types=1);

namespace Tests\Integration\Orders;

use App\Core\Http\Response;
use App\Core\Security\PasswordHasher;
use App\Core\Support\Str;
use App\Modules\Tenancy\Domain\Restaurant;
use App\Modules\Users\Domain\User;
use Tests\DatabaseTestCase;

final class TicketTest extends DatabaseTestCase
{
    private Restaurant $restaurant;

    private User $cashier;

    private User $manager;

    private int $grill;

    private int $tea;

    private int $table;

    protected function setUp(): void
    {
        parent::setUp();
        // Prices include 15% VAT.
        $this->restaurant = $this->factory->restaurant();
        $category = $this->factory->category($this->restaurant);
        $this->grill = $this->factory->item($this->restaurant, $category, 'Mixed grill', 6000);
        $this->tea = $this->factory->item($this->restaurant, $category, 'Tea', 400);
        $this->table = $this->factory->table($this->restaurant, 'T4');
        $this->manager = $this->factory->user($this->restaurant, 'manager');
        $this->db->execute('UPDATE users SET pin_hash = ? WHERE id = ?', [(new PasswordHasher())->hash('8521'), $this->manager->id]);
        $this->cashier = $this->actingAs($this->factory->user($this->restaurant, 'cashier'));
    }

    /** @return array<string, mixed> */
    private function json(Response $response): array
    {
        return (array) json_decode($response->content(), true);
    }

    /** @return array<string, mixed> an open dine-in ticket for table T4 */
    private function openTable(): array
    {
        $response = $this->postJson('/pos/orders', [
            'idempotency_key' => Str::uuid(), 'type' => 'dine_in', 'dining_table_id' => $this->table, 'guests' => 3,
            'items' => [['id' => $this->grill, 'qty' => 1], ['id' => $this->tea, 'qty' => 3]],
        ]);
        $this->assertSame(201, $response->status(), $response->content());

        return $this->json($response);
    }

    public function test_a_table_stays_open_takes_more_rounds_and_is_paid_later(): void
    {
        $ticket = $this->openTable();
        $this->assertFalse($ticket['is_paid']);
        $this->assertSame(7200, $ticket['total_minor']);
        $this->assertStringContainsString('T4', $this->json($this->get('/pos/tickets', [], ['Accept' => 'application/json']))['tickets'][0]['table']);
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM orders WHERE payment_status = "paid"'));

        // The kitchen serves the first round, then the table orders dessert.
        $this->db->execute("UPDATE orders SET status = 'completed'");
        $more = $this->json($this->postJson("/pos/tickets/{$ticket['id']}/items", ['version' => $ticket['version'], 'items' => [['id' => $this->tea, 'qty' => 2]]]));
        $this->assertSame(8000, $more['total_minor']);
        $this->assertSame('pending', $more['status'], 'New food goes back to the kitchen');
        $this->assertSame([1, 1, 2], array_column($more['items'], 'round'));

        // A second device still holding the old version is refused.
        $this->assertSame(409, $this->postJson("/pos/tickets/{$ticket['id']}/items", ['version' => $ticket['version'], 'items' => [['id' => $this->tea, 'qty' => 1]]])->status());

        // Split: 50.00 on card, the rest (30.00) in cash from a 50 note.
        $paid = $this->json($this->postJson("/pos/tickets/{$ticket['id']}/pay", ['version' => $more['version'], 'payments' => [
            ['method' => 'card', 'amount' => '50'], ['method' => 'cash', 'amount' => '50'],
        ]]));
        $this->assertTrue($paid['is_paid']);
        $this->assertSame([5000, 2000], [$paid['paid_minor'] - 5000, $paid['change_minor']]);
        $row = $this->db->selectOne('SELECT payment_method, cash_minor, card_minor, paid_by FROM orders');
        $this->assertSame(['mixed', 3000, 5000, $this->cashier->id], [$row['payment_method'], (int) $row['cash_minor'], (int) $row['card_minor'], (int) $row['paid_by']]);

        // Paid tickets are closed for edits and payments.
        $this->assertSame(422, $this->postJson("/pos/tickets/{$ticket['id']}/pay", ['version' => $paid['version'], 'payments' => [['method' => 'card']]])->status());
        $this->assertSame(422, $this->postJson("/pos/tickets/{$ticket['id']}/items", ['version' => $paid['version'], 'items' => [['id' => $this->tea, 'qty' => 1]]])->status());
    }

    public function test_a_bill_is_not_a_tax_invoice_until_paid(): void
    {
        $this->db->execute("UPDATE restaurants SET vat_number = '300000000000003'");
        $ticket = $this->openTable();
        $bill = $this->get("/orders/{$ticket['id']}/receipt")->content();
        $this->assertStringNotContainsString('ZATCA QR', $bill);

        $this->postJson("/pos/tickets/{$ticket['id']}/pay", ['version' => $ticket['version'], 'payments' => [['method' => 'card']]]);
        $this->assertStringContainsString('ZATCA QR', $this->get("/orders/{$ticket['id']}/receipt")->content());
    }

    public function test_voiding_a_line_needs_a_manager_pin_from_a_cashier(): void
    {
        $ticket = $this->openTable();
        $teaLine = $ticket['items'][1]['id'];
        $url = "/pos/tickets/{$ticket['id']}/lines/{$teaLine}/void";

        $this->assertSame(422, $this->postJson($url, ['version' => $ticket['version'], 'reason' => 'Wrong table'])->status());
        $this->assertSame(422, $this->postJson($url, ['version' => $ticket['version'], 'reason' => 'Wrong table', 'approval' => ['user_id' => $this->manager->id, 'pin' => '0000']])->status());
        $this->assertSame(422, $this->postJson($url, ['version' => $ticket['version'], 'reason' => 'Wrong table', 'approval' => ['user_id' => $this->cashier->id, 'pin' => '8521']])->status(), 'A cashier cannot approve');

        $after = $this->json($this->postJson($url, ['version' => $ticket['version'], 'reason' => 'Wrong table', 'approval' => ['user_id' => $this->manager->id, 'pin' => '8521']]));
        $this->assertSame(6000, $after['total_minor']);
        $this->assertTrue($after['items'][1]['voided']);
        $meta = json_decode((string) $this->db->scalar("SELECT meta FROM audit_logs WHERE action = 'order.line_voided'"), true);
        $this->assertSame([$this->cashier->id, $this->manager->id, 'Wrong table'], [$meta['by'], $meta['approved_by'], $meta['reason']]);

        // The last remaining line cannot be voided: cancel the order instead.
        $this->actingAs($this->manager);
        $last = $after['items'][0]['id'];
        $this->assertSame(422, $this->postJson("/pos/tickets/{$ticket['id']}/lines/{$last}/void", ['version' => $after['version'], 'reason' => 'Changed mind'])->status());
    }

    public function test_discounts_are_applied_before_vat_and_need_permission(): void
    {
        $ticket = $this->openTable();
        $url = "/pos/tickets/{$ticket['id']}/discount";
        $this->assertSame(422, $this->postJson($url, ['version' => $ticket['version'], 'type' => 'percent', 'value' => '10'])->status());

        $this->actingAs($this->manager);
        $after = $this->json($this->postJson($url, ['version' => $ticket['version'], 'type' => 'percent', 'value' => '10', 'reason' => 'Regular guest']));
        // 72.00 − 10% = 64.80, VAT 15% inside: 8.45.
        $this->assertSame([7200, 720, 6480, 845], [$after['items_total_minor'], $after['discount_minor'], $after['total_minor'], $after['tax_minor']]);

        // A percent discount follows the bill when more is ordered.
        $more = $this->json($this->postJson("/pos/tickets/{$ticket['id']}/items", ['version' => $after['version'], 'items' => [['id' => $this->tea, 'qty' => 2]]]));
        $this->assertSame([8000, 800, 7200], [$more['items_total_minor'], $more['discount_minor'], $more['total_minor']]);

        $this->assertSame(422, $this->postJson($url, ['version' => $more['version'], 'type' => 'amount', 'value' => '500'])->status(), 'More than the bill');
        $none = $this->json($this->postJson($url, ['version' => $more['version'], 'type' => 'none']));
        $this->assertSame([0, 8000], [$none['discount_minor'], $none['total_minor']]);
    }

    public function test_tickets_of_another_restaurant_are_out_of_reach(): void
    {
        $ticket = $this->openTable();
        $this->actingAs($this->factory->user($this->factory->restaurant(['slug' => 'other']), 'owner'));

        $this->assertSame(404, $this->get("/pos/tickets/{$ticket['id']}", [], ['Accept' => 'application/json'])->status());
        $this->assertSame(404, $this->postJson("/pos/tickets/{$ticket['id']}/pay", ['version' => $ticket['version'], 'payments' => [['method' => 'card']]])->status());
        $this->assertSame([], $this->json($this->get('/pos/tickets', [], ['Accept' => 'application/json']))['tickets']);
    }
}
