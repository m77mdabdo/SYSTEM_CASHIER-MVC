<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Database\Seeds\DemoSeeder;
use Tests\DatabaseTestCase;
use Tests\Support\Factory;

final class DemoModeTest extends DatabaseTestCase
{
    private function demo(bool $on, string $env = 'production'): void
    {
        $this->app->config->set('app.demo', $on);
        $this->app->config->set('app.env', $env);
    }

    public function test_the_live_demo_shows_one_click_logins_on_the_sign_in_page(): void
    {
        $this->demo(true);

        $html = $this->get('/login')->content();

        foreach (['owner', 'manager', 'cashier', 'kitchen'] as $role) {
            $this->assertStringContainsString("data-demo-login=\"{$role}@demo.test\"", $html);
        }
        $this->assertStringContainsString('Demo@12345', $html);
    }

    public function test_a_real_production_site_never_shows_demo_logins(): void
    {
        $this->demo(false);

        $html = $this->get('/login')->content();

        $this->assertStringNotContainsString('demo.test', $html);
        $this->assertStringNotContainsString('Demo@12345', $html);
    }

    public function test_demo_users_cannot_change_their_password_or_pin(): void
    {
        $this->demo(true);
        $user = $this->actingAs($this->factory->user($this->factory->restaurant(), 'owner', ['email' => 'owner@demo.test']));
        $hash = $this->db->scalar('SELECT password_hash FROM users WHERE id = ?', [$user->id]);

        $this->post('/profile/password', ['current_password' => Factory::PASSWORD, 'password' => 'Taken0ver!', 'password_confirmation' => 'Taken0ver!']);
        $this->post('/profile/pin', ['pin_password' => Factory::PASSWORD, 'pin' => '7391', 'pin_confirmation' => '7391']);

        $this->assertSame($hash, $this->db->scalar('SELECT password_hash FROM users WHERE id = ?', [$user->id]));
        $this->assertNull($this->db->scalar('SELECT pin_hash FROM users WHERE id = ?', [$user->id]));
    }

    public function test_the_demo_owner_cannot_take_over_another_demo_login(): void
    {
        $this->demo(true);
        $restaurant = $this->factory->restaurant();
        $owner = $this->actingAs($this->factory->user($restaurant, 'owner', ['email' => 'owner@demo.test']));
        $cashier = $this->factory->user($restaurant, 'cashier', ['email' => 'cashier@demo.test']);

        $this->post("/staff/{$cashier->id}", ['name' => 'X', 'email' => 'mine@example.test', 'role' => 'cashier', 'is_active' => '1', 'password' => 'Taken0ver!']);

        $this->assertSame('cashier@demo.test', $this->db->scalar('SELECT email FROM users WHERE id = ?', [$cashier->id]));
        $this->assertFalse(password_verify('Taken0ver!', (string) $this->db->scalar('SELECT password_hash FROM users WHERE id = ?', [$cashier->id])));
        $this->assertNotNull($owner);
    }

    public function test_outside_demo_mode_the_same_accounts_are_normal(): void
    {
        $this->demo(false, 'local');
        $user = $this->actingAs($this->factory->user($this->factory->restaurant(), 'owner', ['email' => 'owner@demo.test']));

        $this->post('/profile/password', ['current_password' => Factory::PASSWORD, 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123']);

        $this->assertTrue(password_verify('NewPass123', (string) $this->db->scalar('SELECT password_hash FROM users WHERE id = ?', [$user->id])));
    }

    public function test_reset_rebuilds_the_demo_and_leaves_real_restaurants_alone(): void
    {
        $real = $this->factory->restaurant(['name' => 'Real Grill']);
        $realOwner = $this->factory->user($real, 'owner');
        $seeder = $this->make(DemoSeeder::class);
        $out = static fn (string $line) => null;

        $seeder->run($out);
        $first = (int) $this->db->scalar('SELECT id FROM restaurants WHERE slug = ?', [DemoSeeder::SLUG]);
        $this->assertGreaterThan(300, (int) $this->db->scalar('SELECT COUNT(*) FROM orders WHERE restaurant_id = ?', [$first]));
        $this->assertSame(8, (int) $this->db->scalar('SELECT COUNT(*) FROM customers WHERE restaurant_id = ?', [$first]));

        // A visitor's changes during the day.
        $this->db->execute("UPDATE restaurants SET name = 'Changed' WHERE id = ?", [$first]);

        $seeder->reset($out);

        $second = (int) $this->db->scalar('SELECT id FROM restaurants WHERE slug = ?', [DemoSeeder::SLUG]);
        $this->assertNotSame($first, $second);
        $this->assertSame('بيت الزعفران', $this->db->scalar('SELECT name FROM restaurants WHERE id = ?', [$second]));
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM orders WHERE restaurant_id = ?', [$first]));
        $this->assertSame(5, (int) $this->db->scalar("SELECT COUNT(*) FROM users WHERE email LIKE '%@demo.test'"));
        $this->assertSame('Real Grill', $this->db->scalar('SELECT name FROM restaurants WHERE id = ?', [$real->id]));
        $this->assertSame((int) $real->id, (int) $this->db->scalar('SELECT restaurant_id FROM users WHERE id = ?', [$realOwner->id]));
    }
}
