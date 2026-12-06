<?php

declare(strict_types=1);

namespace Tests\Integration\Kitchen;

use App\Core\Support\Str;
use App\Modules\Tenancy\Domain\Restaurant;
use Tests\DatabaseTestCase;

final class KitchenFeedTest extends DatabaseTestCase
{
    private Restaurant $restaurant;

    private int $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->restaurant = $this->factory->restaurant();
        $this->item = $this->factory->item($this->restaurant, $this->factory->category($this->restaurant), 'Falafel wrap', 700);
    }

    private function placeOrder(string $note = ''): int
    {
        $this->actingAs($this->factory->user($this->restaurant, 'cashier'));
        $response = $this->postJson('/pos/orders', [
            'idempotency_key' => Str::uuid(), 'type' => 'takeaway', 'payment_method' => 'cash',
            'items' => [['id' => $this->item, 'qty' => 2, 'note' => $note ?: null]],
        ]);

        return (int) json_decode($response->content(), true)['id'];
    }

    public function test_feed_lists_open_orders_with_items_and_an_etag(): void
    {
        $this->placeOrder('extra tahini');
        $this->actingAs($this->factory->user($this->restaurant, 'kitchen'));

        $response = $this->get('/kitchen/feed', [], ['Accept' => 'application/json']);

        $this->assertSame(200, $response->status());
        $this->assertMatchesRegularExpression('/^"k\d+"$/', (string) $response->header('ETag'));
        $data = json_decode($response->content(), true);
        $this->assertCount(1, $data['orders']);
        $this->assertSame('001', $data['orders'][0]['number']);
        $this->assertSame([['name' => 'Falafel wrap', 'qty' => 2, 'note' => 'extra tahini', 'modifiers' => [], 'station_id' => null, 'round' => 1]], $data['orders'][0]['items']);
    }

    public function test_unchanged_feed_answers_304_without_a_body(): void
    {
        $this->placeOrder();
        $this->actingAs($this->factory->user($this->restaurant, 'kitchen'));
        $etag = (string) $this->get('/kitchen/feed')->header('ETag');

        $again = $this->get('/kitchen/feed', [], ['If-None-Match' => $etag]);

        $this->assertSame(304, $again->status());
        $this->assertSame('', $again->content());
    }

    public function test_any_order_change_invalidates_the_etag(): void
    {
        $this->placeOrder();
        $this->actingAs($this->factory->user($this->restaurant, 'kitchen'));
        $etag = (string) $this->get('/kitchen/feed')->header('ETag');

        $this->placeOrder();
        $this->actingAs($this->factory->user($this->restaurant, 'kitchen'));

        $this->assertSame(200, $this->get('/kitchen/feed', [], ['If-None-Match' => $etag])->status());
    }

    public function test_kitchen_moves_orders_through_the_flow_and_completed_ones_leave_the_board(): void
    {
        $id = $this->placeOrder();
        $this->actingAs($this->factory->user($this->restaurant, 'kitchen'));

        foreach (['pending' => 'preparing', 'preparing' => 'ready', 'ready' => 'completed'] as $from => $to) {
            $response = $this->postJson("/kitchen/orders/{$id}/advance", ['from' => $from]);
            $this->assertSame($to, json_decode($response->content(), true)['status']);
        }

        $this->assertSame([], json_decode($this->get('/kitchen/feed')->content(), true)['orders']);
        $row = $this->db->selectOne('SELECT preparing_at, ready_at, completed_at FROM orders');
        $this->assertNotContains(null, $row);
    }

    public function test_two_screens_cannot_double_advance(): void
    {
        $id = $this->placeOrder();
        $this->actingAs($this->factory->user($this->restaurant, 'kitchen'));

        $this->postJson("/kitchen/orders/{$id}/advance", ['from' => 'pending']);
        $stale = $this->postJson("/kitchen/orders/{$id}/advance", ['from' => 'pending']);

        $this->assertSame(422, $stale->status());
        $this->assertSame('preparing', $this->db->scalar('SELECT status FROM orders'));
    }

    public function test_cashiers_can_watch_but_not_change_the_kitchen(): void
    {
        $id = $this->placeOrder();

        $this->assertSame(200, $this->get('/kitchen')->status());
        $this->assertSame(200, $this->get('/kitchen/feed')->status());
        $this->assertSame(403, $this->postJson("/kitchen/orders/{$id}/advance", ['from' => 'pending'])->status());
    }

    public function test_kitchens_only_see_their_own_restaurant(): void
    {
        $id = $this->placeOrder();
        $this->actingAs($this->factory->user($this->factory->restaurant(), 'kitchen'));

        $this->assertSame([], json_decode($this->get('/kitchen/feed')->content(), true)['orders']);
        $this->assertSame(404, $this->postJson("/kitchen/orders/{$id}/advance", ['from' => 'pending'])->status());
    }
}
