<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Modules\Auth\Services\AuthService;
use Tests\DatabaseTestCase;
use Tests\Support\Factory;

final class LoginTest extends DatabaseTestCase
{
    public function test_login_page_renders(): void
    {
        $response = $this->get('/login');

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('name="_token"', $response->content());
    }

    public function test_each_role_lands_on_its_home_page(): void
    {
        $restaurant = $this->factory->restaurant();
        foreach (['owner' => '/dashboard', 'manager' => '/dashboard', 'cashier' => '/pos', 'kitchen' => '/kitchen'] as $role => $home) {
            $user = $this->factory->user($restaurant, $role);
            $response = $this->post('/login', ['email' => strtoupper($user->email), 'password' => Factory::PASSWORD]);

            $this->assertRedirectsTo($home, $response);
            $this->assertSame($user->id, $this->session()->get(AuthService::SESSION_KEY));
            $this->session()->invalidate();
        }
    }

    public function test_wrong_password_and_unknown_email_get_the_same_generic_error(): void
    {
        $user = $this->factory->user($this->factory->restaurant());

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'], ['Referer' => 'http://pos.test/login']);
        $wrongPassword = error('email');
        $this->post('/login', ['email' => 'nobody@example.test', 'password' => 'wrong'], ['Referer' => 'http://pos.test/login']);

        $this->assertNotNull($wrongPassword);
        $this->assertSame($wrongPassword, error('email'));
        $this->assertNull($this->session()->get(AuthService::SESSION_KEY));
    }

    public function test_sixth_failed_attempt_is_throttled(): void
    {
        $user = $this->factory->user($this->factory->restaurant());
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        $response = $this->post('/login', ['email' => $user->email, 'password' => Factory::PASSWORD]);

        $this->assertSame(429, $response->status());
        $this->assertNull($this->session()->get(AuthService::SESSION_KEY));
    }

    public function test_throttle_resets_after_the_window(): void
    {
        $user = $this->factory->user($this->factory->restaurant());
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }
        $this->clock->advance('+16 minutes');

        $this->assertRedirectsTo('/dashboard', $this->post('/login', ['email' => $user->email, 'password' => Factory::PASSWORD]));
    }

    public function test_deactivated_users_and_restaurants_cannot_sign_in(): void
    {
        $inactiveUser = $this->factory->user($this->factory->restaurant(), 'cashier', ['is_active' => false]);
        $closed = $this->factory->restaurant(['is_active' => false]);
        $userOfClosed = $this->factory->user($closed);

        $this->post('/login', ['email' => $inactiveUser->email, 'password' => Factory::PASSWORD]);
        $this->post('/login', ['email' => $userOfClosed->email, 'password' => Factory::PASSWORD]);

        $this->assertNull($this->session()->get(AuthService::SESSION_KEY));
    }

    public function test_guests_are_sent_to_login_and_api_calls_get_401(): void
    {
        $this->assertRedirectsTo('/login', $this->get('/staff'));
        $this->assertSame(401, $this->get('/staff', [], ['Accept' => 'application/json'])->status());
    }

    public function test_signed_in_users_skip_the_login_page(): void
    {
        $this->actingAs($this->factory->user($this->factory->restaurant(), 'cashier'));

        $this->assertRedirectsTo('/pos', $this->get('/login'));
    }

    public function test_deactivating_a_user_ends_their_session_on_the_next_request(): void
    {
        $restaurant = $this->factory->restaurant();
        $user = $this->actingAs($this->factory->user($restaurant, 'manager'));
        $this->db->execute('UPDATE users SET is_active = 0 WHERE id = ?', [$user->id]);

        $this->assertRedirectsTo('/login', $this->get('/staff'));
        $this->assertNull($this->session()->get(AuthService::SESSION_KEY));
    }

    public function test_logout_clears_the_session(): void
    {
        $this->actingAs($this->factory->user($this->factory->restaurant()));

        $this->assertRedirectsTo('/login', $this->post('/logout'));
        $this->assertNull($this->session()->get(AuthService::SESSION_KEY));
    }

    public function test_legacy_password_hashes_are_upgraded_on_login(): void
    {
        $user = $this->factory->user($this->factory->restaurant());
        $bcrypt = password_hash(Factory::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]);
        $this->db->execute('UPDATE users SET password_hash = ? WHERE id = ?', [$bcrypt, $user->id]);

        $this->post('/login', ['email' => $user->email, 'password' => Factory::PASSWORD]);

        $stored = (string) $this->db->scalar('SELECT password_hash FROM users WHERE id = ?', [$user->id]);
        $this->assertNotSame($bcrypt, $stored);
        $this->assertTrue(password_verify(Factory::PASSWORD, $stored));
    }
}
