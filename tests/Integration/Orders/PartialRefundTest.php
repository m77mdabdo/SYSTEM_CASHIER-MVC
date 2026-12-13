<?php

declare(strict_types=1);

namespace Tests\Integration\Orders;

use App\Core\Support\Str;
use App\Modules\Reports\Repositories\SalesReportRepository;
use App\Modules\Tenancy\Domain\Restaurant;
use App\Modules\Users\Domain\User;
use Tests\DatabaseTestCase;

final class PartialRefundTest extends DatabaseTestCase
{
    private Restaurant $restaurant;

    private User $manager;

    private int $burger;

    private int $fries;

    protected function setUp(): void
    {
        parent::setUp();
        // Prices include 15% VAT.
        $this->restaurant = $this->factory->restaurant();
        $category = $this->factory->category($this->restaurant);
        $this->burger = $this->factory->item($this->restaurant, $category, 'Burger', 2500);
        $this->fries = $this->factory->item($this->restaurant, $category, 'Fries', 800);
        $this->manager = $this->actingAs($this->factory->user($this->restaurant, 'manager'));
    }

    /**
     * 2 burgers + 1 fries = 58.00, optionally with a percent discount, paid with the given tenders.
     *
     * @param list<array{method: string, amount?: string}> $payments
     * @return array<string, mixed>
     */
    private function order(array $payments, ?string $discountPercent = null): array
    {
        $ticket = (array) json_decode($this->postJson('/pos/orders', [
            'idempotency_key' => Str::uuid(), 'type' => 'dine_in', 'dining_table_id' => $this->factory->table($this->restaurant, 'T' . random_int(1, 99999)),
            'items' => [['id' => $this->burger, 'qty' => 2], ['id' => $this->fries, 'qty' => 1]],
        ])->content(), true);
        if ($discountPercent !== null) {
            $ticket = (array) json_decode($this->postJson("/pos/tickets/{$ticket['id']}/discount", [
                'version' => $ticket['version'], 'type' => 'percent', 'value' => $discountPercent, 'reason' => 'Regular',
            ])->content(), true);
        }
        $paid = $this->postJson("/pos/tickets/{$ticket['id']}/pay", ['version' => $ticket['version'], 'payments' => $payments]);
        $this->assertSame(200, $paid->status(), $paid->content());

        return (array) json_decode($paid->content(), true);
    }

    /** @return array<int, int> menu item id => order item id */
    private function lines(int $orderId): array
    {
        $out = [];
        foreach ($this->db->select('SELECT id, menu_item_id FROM order_items WHERE order_id = ?', [$orderId]) as $row) {
            $out[(int) $row['menu_item_id']] = (int) $row['id'];
        }

        return $out;
    }

    /** @param array<int, int> $quantities order item id => qty */
    private function refund(int $orderId, array $quantities, string $method = 'cash'): void
    {
        $this->post("/orders/{$orderId}/refund", ['lines' => array_map('strval', $quantities), 'method' => $method, 'reason' => 'Customer returned it']);
    }

    /** @return array{cash: int, card: int, total: int, tax: int} */
    private function lastRefund(): array
    {
        $r = $this->db->selectOne('SELECT cash_minor, card_minor, total_minor, tax_minor FROM refunds ORDER BY id DESC LIMIT 1') ?? [];

        return ['cash' => (int) $r['cash_minor'], 'card' => (int) $r['card_minor'], 'total' => (int) $r['total_minor'], 'tax' => (int) $r['tax_minor']];
    }

    public function test_one_item_is_refunded_and_the_rest_later_adds_up_to_the_invoice(): void
    {
        $order = $this->order([['method' => 'cash', 'amount' => '100']]);
        $id = (int) $order['id'];
        $lines = $this->lines($id);
        $tax = (int) $this->db->scalar('SELECT tax_minor FROM orders');

        $this->assertStringContainsString('lines[', $this->get("/orders/{$id}/refund")->content());
        $this->refund($id, [$lines[$this->burger] => 1]);
        $this->assertSame(['cash' => 2500, 'card' => 0, 'total' => 2500, 'tax' => (int) round(2500 * $tax / 5800)], $this->lastRefund());
        $this->assertSame('pending', $this->db->scalar('SELECT status FROM orders'), 'A partial refund keeps the order');
        $this->assertSame(1, (int) $this->db->scalar('SELECT refunded_qty FROM order_items WHERE id = ?', [$lines[$this->burger]]));

        // Sales report: 58.00 sold, 25.00 back.
        $report = $this->make(SalesReportRepository::class);
        $date = (string) $this->db->scalar('SELECT business_date FROM orders');
        $this->assertSame([3300, 2500], [$report->summary($date, $date)['gross'], $report->summary($date, $date)['refunded']]);

        // "Refund the rest" gives back exactly what is left and cancels the order.
        $this->post("/orders/{$id}/cancel", ['reason' => 'Left']);
        $this->assertSame(3300, $this->lastRefund()['total']);
        $this->assertSame(5800, (int) $this->db->scalar('SELECT SUM(total_minor) FROM refunds'));
        $this->assertSame($tax, (int) $this->db->scalar('SELECT SUM(tax_minor) FROM refunds'), 'VAT refunded in full, no rounding left over');
        $this->assertSame('cancelled', $this->db->scalar('SELECT status FROM orders'));
        $this->assertSame(0, $report->summary($date, $date)['gross']);
    }

    public function test_a_discounted_order_refunds_each_item_at_its_discounted_price(): void
    {
        $order = $this->order([['method' => 'card']], '10');                  // 58.00 - 10% = 52.20
        $this->assertSame(5220, $order['total_minor']);
        $id = (int) $order['id'];
        $lines = $this->lines($id);

        $this->refund($id, [$lines[$this->burger] => 1], 'card');
        $this->assertSame(2250, $this->lastRefund()['card']);                 // 25.00 - 10%
        $this->refund($id, [$lines[$this->fries] => 1], 'card');
        $this->assertSame(720, $this->lastRefund()['card']);
        $this->refund($id, [$lines[$this->burger] => 1], 'card');             // the last item takes what is left
        $this->assertSame(2250, $this->lastRefund()['card']);

        $this->assertSame(5220, (int) $this->db->scalar('SELECT refunded_minor FROM orders'));
        $this->assertSame('cancelled', $this->db->scalar('SELECT status FROM orders'));
        $this->assertSame(1, (int) $this->db->scalar('SELECT is_full FROM refunds ORDER BY id DESC LIMIT 1'));
    }

    public function test_a_tender_with_too_little_left_spills_over_to_the_other(): void
    {
        $order = $this->order([['method' => 'card', 'amount' => '50'], ['method' => 'cash', 'amount' => '8']]);
        $lines = $this->lines((int) $order['id']);

        $this->refund((int) $order['id'], [$lines[$this->burger] => 1], 'cash');
        $this->assertSame(['cash' => 800, 'card' => 1700, 'total' => 2500], array_slice($this->lastRefund(), 0, 3, true));
    }

    public function test_quantities_are_checked_and_only_managers_refund(): void
    {
        $order = $this->order([['method' => 'card']]);
        $id = (int) $order['id'];
        $lines = $this->lines($id);

        $this->refund($id, [$lines[$this->fries] => 2], 'card');
        $this->assertNotNull(flash('error') ?? error('lines'));
        $this->refund($id, [], 'card');
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM refunds'));

        $this->refund($id, [$lines[$this->fries] => 1], 'card');
        $this->refund($id, [$lines[$this->fries] => 1], 'card');
        $this->assertSame(1, (int) $this->db->scalar('SELECT COUNT(*) FROM refunds'), 'The fries were already refunded');

        $this->actingAs($this->factory->user($this->restaurant, 'cashier'));
        $this->assertSame(403, $this->post("/orders/{$id}/refund", ['lines' => [$lines[$this->burger] => '1'], 'method' => 'card', 'reason' => 'Trying'])->status());
    }

    public function test_the_credit_note_lists_what_went_back(): void
    {
        $order = $this->order([['method' => 'card']]);
        $lines = $this->lines((int) $order['id']);
        $this->refund((int) $order['id'], [$lines[$this->burger] => 1], 'card');
        $refundId = (int) $this->db->scalar('SELECT id FROM refunds');

        $note = $this->get("/refunds/{$refundId}/receipt");
        $this->assertSame(200, $note->status());
        $this->assertStringContainsString('Credit note', $note->content());
        $this->assertStringContainsString('Burger', $note->content());
        $this->assertStringContainsString('25.00', $note->content());
        $this->assertStringContainsString("/refunds/{$refundId}/receipt", $this->get('/orders/' . $order['id'])->content());

        $this->actingAs($this->factory->user($this->factory->restaurant(['slug' => 'other']), 'owner'));
        $this->assertSame(404, $this->get("/refunds/{$refundId}/receipt")->status());
    }
}
