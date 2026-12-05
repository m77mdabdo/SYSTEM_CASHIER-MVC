<?php

declare(strict_types=1);

namespace Tests\Integration\Catalog;

use App\Modules\Catalog\Repositories\MenuItemRepository;
use Tests\DatabaseTestCase;

final class MenuItemTest extends DatabaseTestCase
{
    public function test_prices_are_parsed_into_halalas_and_codes_are_generated(): void
    {
        $restaurant = $this->factory->restaurant();
        $category = $this->factory->category($restaurant);
        $this->actingAs($this->factory->user($restaurant, 'manager'));

        $response = $this->post('/catalog/items', ['category_id' => (string) $category, 'name' => 'Kabsa', 'price' => '32.5']);

        $this->assertRedirectsTo('/catalog/items', $response);
        $row = $this->db->selectOne('SELECT * FROM menu_items');
        $this->assertSame(3250, $row['price_minor']);
        $this->assertMatchesRegularExpression('/^M[0-9A-F]{5}$/', $row['sku']);
        $this->assertSame(1, $row['is_available']);
    }

    /** @return iterable<string, array{string}> */
    public static function badPrices(): iterable
    {
        yield 'negative' => ['-5'];
        yield 'three decimals' => ['1.999'];
        yield 'text' => ['free'];
        yield 'too large' => ['100000'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badPrices')]
    public function test_invalid_prices_are_rejected(string $price): void
    {
        $restaurant = $this->factory->restaurant();
        $category = $this->factory->category($restaurant);
        $this->actingAs($this->factory->user($restaurant, 'owner'));

        $this->post('/catalog/items', ['category_id' => (string) $category, 'name' => 'X', 'price' => $price]);

        $this->assertNotNull(error('price'));
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM menu_items'));
    }

    public function test_item_cannot_be_put_in_another_restaurants_category(): void
    {
        $foreignCategory = $this->factory->category($this->factory->restaurant());
        $restaurant = $this->factory->restaurant();
        $this->factory->category($restaurant);
        $this->actingAs($this->factory->user($restaurant, 'owner'));

        $this->post('/catalog/items', ['category_id' => (string) $foreignCategory, 'name' => 'X', 'price' => '10']);

        $this->assertNotNull(error('category_id'));
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM menu_items'));
    }

    public function test_codes_are_unique_per_restaurant(): void
    {
        $restaurant = $this->factory->restaurant();
        $category = $this->factory->category($restaurant);
        $this->actingAs($this->factory->user($restaurant, 'owner'));

        $this->post('/catalog/items', ['category_id' => (string) $category, 'name' => 'A', 'price' => '1', 'sku' => 'bur-1']);
        $this->post('/catalog/items', ['category_id' => (string) $category, 'name' => 'B', 'price' => '1', 'sku' => 'BUR-1']);

        $this->assertNotNull(error('sku'));
        $this->assertSame('BUR-1', $this->db->scalar('SELECT sku FROM menu_items'));
    }

    public function test_price_changes_are_audited(): void
    {
        $restaurant = $this->factory->restaurant();
        $category = $this->factory->category($restaurant);
        $item = $this->factory->item($restaurant, $category, 'Falafel', 800);
        $this->actingAs($this->factory->user($restaurant, 'manager'));

        $this->post("/catalog/items/{$item}", ['category_id' => (string) $category, 'name' => 'Falafel', 'price' => '9.00', 'is_available' => '1']);

        $log = $this->db->selectOne('SELECT action, meta FROM audit_logs');
        $this->assertSame('menu_item.price_changed', $log['action']);
        $this->assertSame(['name' => 'Falafel', 'from' => 800, 'to' => 900], json_decode($log['meta'], true));
    }

    public function test_availability_can_be_toggled_from_the_list(): void
    {
        $restaurant = $this->factory->restaurant();
        $item = $this->factory->item($restaurant, $this->factory->category($restaurant));
        $this->actingAs($this->factory->user($restaurant, 'manager'));

        $response = $this->postJson("/catalog/items/{$item}/toggle");

        $this->assertSame(['is_available' => false], json_decode($response->content(), true));
        $this->assertSame(0, (int) $this->db->scalar('SELECT is_available FROM menu_items'));
    }

    public function test_pos_menu_hides_sold_out_items_and_hidden_categories(): void
    {
        $restaurant = $this->factory->restaurant();
        $visible = $this->factory->category($restaurant, 'Visible');
        $hidden = $this->factory->category($restaurant, 'Hidden', false);
        $this->factory->item($restaurant, $visible, 'On sale');
        $this->factory->item($restaurant, $visible, 'Sold out', 100, false);
        $this->factory->item($restaurant, $hidden, 'In hidden category');
        $this->factory->item($this->factory->restaurant(), $this->factory->category($this->factory->restaurant()), 'Other restaurant');
        $this->actingAs($this->factory->user($restaurant, 'cashier'));

        $names = array_map(static fn ($i) => $i->name, $this->make(MenuItemRepository::class)->forPos());

        $this->assertSame(['On sale'], $names);
    }

    public function test_search_treats_wildcards_literally_and_stays_in_tenant(): void
    {
        $restaurant = $this->factory->restaurant();
        $category = $this->factory->category($restaurant);
        $this->factory->item($restaurant, $category, '100% juice');
        $this->factory->item($restaurant, $category, 'Water');
        $this->actingAs($this->factory->user($restaurant, 'owner'));

        $page = $this->make(MenuItemRepository::class)->paginate(null, '%', 1);

        $this->assertSame(1, $page->total);
        $this->assertSame('100% juice', $page->items[0]->name);
        $this->assertStringContainsString('100% juice', $this->get('/catalog/items', ['q' => '%'])->content());
    }

    public function test_other_restaurants_items_are_out_of_reach(): void
    {
        $other = $this->factory->restaurant();
        $theirs = $this->factory->item($other, $this->factory->category($other), 'Secret recipe', 100);
        $this->actingAs($this->factory->user($this->factory->restaurant(), 'owner'));

        $this->assertSame(404, $this->get("/catalog/items/{$theirs}/edit")->status());
        $this->assertSame(404, $this->postJson("/catalog/items/{$theirs}/toggle")->status());
        $this->assertSame(404, $this->post("/catalog/items/{$theirs}/delete")->status());
        $this->assertStringNotContainsString('Secret recipe', $this->get('/catalog/items')->content());
        $this->assertSame(1, (int) $this->db->scalar('SELECT COUNT(*) FROM menu_items'));
    }

    public function test_forms_render(): void
    {
        $restaurant = $this->factory->restaurant();
        $item = $this->factory->item($restaurant, $this->factory->category($restaurant));
        $this->actingAs($this->factory->user($restaurant, 'owner'));

        $this->assertSame(200, $this->get('/catalog/items/create')->status());
        $this->assertStringContainsString('value="15.00"', $this->get("/catalog/items/{$item}/edit")->content());
    }
}
