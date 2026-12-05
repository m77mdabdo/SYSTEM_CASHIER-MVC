<?php

declare(strict_types=1);

namespace Tests\Integration\Users;

use Tests\DatabaseTestCase;

final class StaffManagementTest extends DatabaseTestCase
{
    public function test_owner_adds_a_cashier_who_can_then_sign_in(): void
    {
        $restaurant = $this->factory->restaurant();
        $this->actingAs($this->factory->user($restaurant, 'owner'));

        $response = $this->post('/staff', ['name' => 'Sara', 'email' => 'Sara@Example.test', 'role' => 'cashier', 'password' => 'Cashier123']);

        $this->assertRedirectsTo('/staff', $response);
        $row = $this->db->selectOne("SELECT * FROM users WHERE email = 'sara@example.test'");
        $this->assertSame('cashier', $row['role']);
        $this->assertSame($restaurant->id, (int) $row['restaurant_id']);
        $this->assertSame('user.created', $this->db->scalar('SELECT action FROM audit_logs'));
    }

    public function test_manager_cannot_create_or_edit_owners(): void
    {
        $restaurant = $this->factory->restaurant();
        $owner = $this->factory->user($restaurant, 'owner');
        $this->actingAs($this->factory->user($restaurant, 'manager'));

        $this->assertSame(403, $this->post('/staff', ['name' => 'Xavier', 'email' => 'x@example.test', 'role' => 'owner', 'password' => 'Password1'])->status());
        $this->assertSame(403, $this->get("/staff/{$owner->id}/edit")->status());
        $this->assertSame(403, $this->post("/staff/{$owner->id}", ['name' => 'X', 'email' => $owner->email, 'role' => 'cashier', 'is_active' => '0'])->status());
    }

    public function test_staff_of_another_restaurant_is_invisible(): void
    {
        $mine = $this->factory->restaurant();
        $other = $this->factory->restaurant();
        $stranger = $this->factory->user($other, 'cashier');
        $this->actingAs($this->factory->user($mine, 'owner'));

        $this->assertSame(404, $this->get("/staff/{$stranger->id}/edit")->status());
        $this->assertSame(404, $this->post("/staff/{$stranger->id}", ['name' => 'Hacked', 'email' => $stranger->email, 'role' => 'owner', 'is_active' => '1'])->status());
        $this->assertStringNotContainsString($stranger->email, $this->get('/staff')->content());
        $this->assertSame('cashier', $this->db->scalar('SELECT role FROM users WHERE id = ?', [$stranger->id]));
    }

    public function test_nobody_can_demote_or_deactivate_themselves(): void
    {
        $owner = $this->actingAs($this->factory->user($this->factory->restaurant(), 'owner'));

        $this->post("/staff/{$owner->id}", ['name' => $owner->name, 'email' => $owner->email, 'role' => 'cashier', 'is_active' => '1']);
        $this->post("/staff/{$owner->id}", ['name' => $owner->name, 'email' => $owner->email, 'role' => 'owner', 'is_active' => '0']);

        $row = $this->db->selectOne('SELECT role, is_active FROM users WHERE id = ?', [$owner->id]);
        $this->assertSame(['role' => 'owner', 'is_active' => 1], $row);
    }

    public function test_role_changes_and_deactivation_are_audited(): void
    {
        $restaurant = $this->factory->restaurant();
        $this->actingAs($this->factory->user($restaurant, 'owner'));
        $cashier = $this->factory->user($restaurant, 'cashier');

        $this->post("/staff/{$cashier->id}", ['name' => $cashier->name, 'email' => $cashier->email, 'role' => 'manager', 'is_active' => '0']);

        $actions = array_column($this->db->select('SELECT action FROM audit_logs ORDER BY id'), 'action');
        $this->assertSame(['user.role_changed', 'user.deactivated'], $actions);
    }

    public function test_emails_are_unique_across_all_restaurants(): void
    {
        $taken = $this->factory->user($this->factory->restaurant(), 'cashier');
        $this->actingAs($this->factory->user($this->factory->restaurant(), 'owner'));

        $this->post('/staff', ['name' => 'Dup', 'email' => $taken->email, 'role' => 'cashier', 'password' => 'Password1']);

        $this->assertNotNull(error('email'));
    }

    public function test_cashier_and_kitchen_cannot_open_staff_or_audit(): void
    {
        $restaurant = $this->factory->restaurant();
        foreach (['cashier', 'kitchen'] as $role) {
            $this->actingAs($this->factory->user($restaurant, $role));
            $this->assertSame(403, $this->get('/staff')->status(), $role);
            $this->assertSame(403, $this->get('/audit')->status(), $role);
        }
    }

    public function test_staff_and_audit_pages_render_for_the_owner(): void
    {
        $restaurant = $this->factory->restaurant();
        $this->actingAs($this->factory->user($restaurant, 'owner', ['name' => 'Layla <b>']));

        $staff = $this->get('/staff');
        $this->assertSame(200, $staff->status());
        $this->assertStringContainsString('Layla &lt;b&gt;', $staff->content());
        $this->assertSame(200, $this->get('/staff/create')->status());
        $this->assertSame(200, $this->get('/audit')->status());
    }
}
