<?php

declare(strict_types=1);

namespace Tests\Integration\Catalog;

use Tests\DatabaseTestCase;

final class CategoryTest extends DatabaseTestCase
{
    public function test_manager_creates_and_renames_categories(): void
    {
        $restaurant = $this->factory->restaurant();
        $this->actingAs($this->factory->user($restaurant, 'manager'));

        $this->assertRedirectsTo('/catalog/categories', $this->post('/catalog/categories', ['name' => 'Grills']));
        $id = (int) $this->db->scalar('SELECT id FROM categories WHERE name = ?', ['Grills']);
        $this->post("/catalog/categories/{$id}", ['name' => 'Charcoal grills', 'sort_order' => '3', 'is_active' => '0']);

        $row = $this->db->selectOne('SELECT name, sort_order, is_active FROM categories WHERE id = ?', [$id]);
        $this->assertSame(['name' => 'Charcoal grills', 'sort_order' => 3, 'is_active' => 0], $row);
        $this->assertSame(200, $this->get('/catalog/categories')->status());
        $this->assertSame(200, $this->get("/catalog/categories/{$id}/edit")->status());
    }

    public function test_names_are_unique_per_restaurant_only(): void
    {
        $mine = $this->factory->restaurant();
        $this->factory->category($this->factory->restaurant(), 'Drinks');
        $this->factory->category($mine, 'Desserts');
        $this->actingAs($this->factory->user($mine, 'owner'));

        $this->post('/catalog/categories', ['name' => 'Drinks']);
        $this->assertNull(error('name'), 'Another restaurant using the name must not block us.');

        $this->post('/catalog/categories', ['name' => 'Desserts']);
        $this->assertNotNull(error('name'));
    }

    public function test_a_category_with_items_cannot_be_deleted(): void
    {
        $restaurant = $this->factory->restaurant();
        $category = $this->factory->category($restaurant);
        $this->factory->item($restaurant, $category);
        $empty = $this->factory->category($restaurant, 'Empty');
        $this->actingAs($this->factory->user($restaurant, 'owner'));

        $this->post("/catalog/categories/{$category}/delete");
        $this->post("/catalog/categories/{$empty}/delete");

        $this->assertSame(1, (int) $this->db->scalar('SELECT COUNT(*) FROM categories'));
        $this->assertNotNull(flash('error'));
    }

    public function test_other_restaurants_categories_are_out_of_reach(): void
    {
        $theirs = $this->factory->category($this->factory->restaurant(), 'Secret');
        $this->actingAs($this->factory->user($this->factory->restaurant(), 'owner'));

        $this->assertSame(404, $this->get("/catalog/categories/{$theirs}/edit")->status());
        $this->assertSame(404, $this->post("/catalog/categories/{$theirs}", ['name' => 'Owned'])->status());
        $this->assertSame(404, $this->post("/catalog/categories/{$theirs}/delete")->status());
        $this->assertSame('Secret', $this->db->scalar('SELECT name FROM categories WHERE id = ?', [$theirs]));
    }

    public function test_cashiers_cannot_manage_the_menu(): void
    {
        $this->actingAs($this->factory->user($this->factory->restaurant(), 'cashier'));

        $this->assertSame(403, $this->get('/catalog/categories')->status());
        $this->assertSame(403, $this->post('/catalog/categories', ['name' => 'X'])->status());
        $this->assertSame(403, $this->get('/catalog/items')->status());
    }
}
