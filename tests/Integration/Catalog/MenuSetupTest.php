<?php

declare(strict_types=1);

namespace Tests\Integration\Catalog;

use App\Modules\Tenancy\Domain\Restaurant;
use Tests\DatabaseTestCase;

final class MenuSetupTest extends DatabaseTestCase
{
    private Restaurant $restaurant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->restaurant = $this->factory->restaurant();
        $this->actingAs($this->factory->user($this->restaurant, 'manager'));
    }

    public function test_group_limits_and_names_are_validated(): void
    {
        $this->post('/catalog/modifiers', ['name' => 'Size', 'min_select' => '2', 'max_select' => '1']);
        $this->assertNotNull(error('max_select'));
        $this->post('/catalog/modifiers', ['name' => 'Size', 'min_select' => '1', 'max_select' => '1']);
        $this->post('/catalog/modifiers', ['name' => 'Size', 'min_select' => '0', 'max_select' => '3']);
        $this->assertNotNull(error('name'));
        $this->assertSame(1, (int) $this->db->scalar('SELECT COUNT(*) FROM modifier_groups'));

        $group = (int) $this->db->scalar('SELECT id FROM modifier_groups');
        $this->post("/catalog/modifiers/{$group}/options", ['name' => 'Large', 'price' => '5']);
        $this->post("/catalog/modifiers/{$group}/options", ['name' => 'Large', 'price' => '6']);
        $this->assertSame(500, (int) $this->db->scalar('SELECT price_minor FROM modifiers'));
        $this->assertStringContainsString('Large', $this->get('/catalog/modifiers')->content());
    }

    public function test_another_restaurant_cannot_touch_groups_options_or_stations(): void
    {
        $this->post('/catalog/modifiers', ['name' => 'Size', 'min_select' => '1', 'max_select' => '1']);
        $group = (int) $this->db->scalar('SELECT id FROM modifier_groups');
        $this->post("/catalog/modifiers/{$group}/options", ['name' => 'Large', 'price' => '5']);
        $option = (int) $this->db->scalar('SELECT id FROM modifiers');
        $this->post('/catalog/stations', ['name' => 'Grill']);
        $station = (int) $this->db->scalar('SELECT id FROM kitchen_stations');

        $other = $this->factory->restaurant(['slug' => 'other']);
        $this->actingAs($this->factory->user($other, 'owner'));
        $this->assertSame(404, $this->post("/catalog/modifiers/{$group}", ['name' => 'Mine', 'min_select' => '0', 'max_select' => '1'])->status());
        $this->assertSame(404, $this->post("/catalog/modifiers/{$group}/options", ['name' => 'Mine'])->status());
        $this->assertSame(404, $this->post("/catalog/modifiers/options/{$option}/delete")->status());
        $this->assertSame(404, $this->post("/catalog/stations/{$station}/delete")->status());
        $this->assertStringNotContainsString('Large', $this->get('/catalog/modifiers')->content());

        // Linking their station or groups to my items is ignored or refused.
        $category = $this->factory->category($other);
        $this->post("/catalog/categories/{$category}", ['name' => 'Main dishes', 'is_active' => '1', 'station_id' => (string) $station]);
        $this->assertNotNull(error('station_id'));
        $item = $this->factory->item($other, $category, 'Theirs', 1000);
        $this->post("/catalog/items/{$item}", ['category_id' => (string) $category, 'name' => 'Theirs', 'price' => '10', 'modifier_groups' => [(string) $group]]);
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM menu_item_modifier_groups'));
    }

    public function test_cashiers_cannot_change_the_menu_setup(): void
    {
        $this->actingAs($this->factory->user($this->restaurant, 'cashier'));
        $this->assertSame(403, $this->get('/catalog/modifiers')->status());
        $this->assertSame(403, $this->post('/catalog/stations', ['name' => 'Grill'])->status());
    }
}
