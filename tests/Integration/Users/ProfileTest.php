<?php

declare(strict_types=1);

namespace Tests\Integration\Users;

use Tests\Support\Factory;
use Tests\DatabaseTestCase;

final class ProfileTest extends DatabaseTestCase
{
    public function test_any_role_sets_its_own_theme_and_language(): void
    {
        $kitchen = $this->actingAs($this->factory->user($this->factory->restaurant(), 'kitchen'));

        $this->assertSame(200, $this->get('/profile')->status());
        $this->assertRedirectsTo('/profile', $this->post('/profile', ['name' => 'Chef Khaled', 'locale' => 'ar', 'theme' => 'dark']));

        $this->assertSame(['name' => 'Chef Khaled', 'locale' => 'ar', 'theme' => 'dark'], $this->db->selectOne('SELECT name, locale, theme FROM users WHERE id = ?', [$kitchen->id]));
        $this->actingAs($this->factory->user($this->factory->restaurant(), 'owner'));
    }

    public function test_dark_theme_is_rendered_on_the_html_element(): void
    {
        $user = $this->factory->user($this->factory->restaurant(), 'manager');
        $this->db->execute("UPDATE users SET theme = 'dark' WHERE id = ?", [$user->id]);
        $this->actingAs($this->make(\App\Modules\Users\Repositories\UserRepository::class)->findForSession($user->id));

        $this->assertStringContainsString('data-theme="dark"', $this->get('/profile')->content());
    }

    public function test_password_change_requires_the_current_password(): void
    {
        $user = $this->actingAs($this->factory->user($this->factory->restaurant(), 'cashier'));

        $this->post('/profile/password', ['current_password' => 'wrong', 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123']);
        $this->assertNotNull(error('current_password'));

        $this->post('/profile/password', ['current_password' => Factory::PASSWORD, 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123']);
        $this->assertTrue(password_verify('NewPass123', (string) $this->db->scalar('SELECT password_hash FROM users WHERE id = ?', [$user->id])));
    }

    public function test_invalid_theme_is_rejected(): void
    {
        $this->actingAs($this->factory->user($this->factory->restaurant(), 'owner'));

        $this->post('/profile', ['name' => 'Owner', 'locale' => 'en', 'theme' => 'neon']);

        $this->assertNotNull(error('theme'));
    }
}
