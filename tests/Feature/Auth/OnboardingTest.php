<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Modules\Auth\Services\AuthService;
use Tests\DatabaseTestCase;

final class OnboardingTest extends DatabaseTestCase
{
    /** @return array<string, string> */
    private function form(array $overrides = []): array
    {
        return $overrides + [
            'restaurant_name' => 'Saffron House',
            'name' => 'Mohamed',
            'email' => 'owner@saffron.test',
            'password' => 'Str0ngPass!',
            'password_confirmation' => 'Str0ngPass!',
            'locale' => 'ar',
        ];
    }

    public function test_signing_up_creates_a_ready_to_use_restaurant_and_signs_the_owner_in(): void
    {
        $response = $this->post('/register', $this->form());

        $this->assertRedirectsTo('/dashboard', $response);
        $restaurant = $this->db->selectOne('SELECT * FROM restaurants');
        $this->assertSame('Saffron House', $restaurant['name']);
        $this->assertSame('saffron-house', $restaurant['slug']);
        $owner = $this->db->selectOne('SELECT * FROM users');
        $this->assertSame('owner', $owner['role']);
        $this->assertSame($restaurant['id'], $owner['restaurant_id']);
        $this->assertTrue(password_verify('Str0ngPass!', $owner['password_hash']));
        $this->assertSame(4, (int) $this->db->scalar('SELECT COUNT(*) FROM categories WHERE restaurant_id = ?', [$restaurant['id']]));
        $this->assertSame(6, (int) $this->db->scalar('SELECT COUNT(*) FROM dining_tables WHERE restaurant_id = ?', [$restaurant['id']]));
        $this->assertSame('الأطباق الرئيسية', $this->db->scalar('SELECT name FROM categories ORDER BY sort_order LIMIT 1'));
        $this->assertSame((int) $owner['id'], $this->session()->get(AuthService::SESSION_KEY));
    }

    public function test_duplicate_email_creates_nothing(): void
    {
        $this->factory->user($this->factory->restaurant(), 'owner', ['email' => 'owner@saffron.test']);

        $this->post('/register', $this->form());

        $this->assertNotNull(error('email'));
        $this->assertSame(1, (int) $this->db->scalar('SELECT COUNT(*) FROM restaurants'));
    }

    public function test_slugs_stay_unique_and_arabic_names_get_a_token_slug(): void
    {
        $this->post('/register', $this->form());
        $this->session()->invalidate();
        $this->post('/register', $this->form(['email' => 'b@saffron.test']));
        $this->session()->invalidate();
        $this->post('/register', $this->form(['email' => 'c@saffron.test', 'restaurant_name' => 'مطعم الزعفران']));

        $slugs = array_column($this->db->select('SELECT slug FROM restaurants ORDER BY id'), 'slug');
        $this->assertSame('saffron-house', $slugs[0]);
        $this->assertSame('saffron-house-2', $slugs[1]);
        $this->assertMatchesRegularExpression('/^r-[0-9a-f]{8}$/', $slugs[2]);
    }

    public function test_weak_or_unconfirmed_passwords_are_rejected(): void
    {
        $this->post('/register', $this->form(['password' => 'short', 'password_confirmation' => 'short']));
        $this->assertNotNull(error('password'));

        $this->post('/register', $this->form(['password_confirmation' => 'different1']));
        $this->assertNotNull(error('password'));

        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM restaurants'));
    }

    public function test_sign_ups_are_rate_limited_per_ip(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $this->post('/register', $this->form(['email' => "o{$i}@saffron.test"]));
            $this->session()->invalidate();
        }

        $this->assertSame(429, $this->post('/register', $this->form(['email' => 'o4@saffron.test']))->status());
    }

    public function test_a_private_deployment_has_no_sign_up(): void
    {
        $this->app->config->set('app.registration', false);

        $this->assertSame(404, $this->get('/register')->status());
        $this->assertSame(404, $this->post('/register', $this->form())->status());
        $this->assertStringNotContainsString(url('/register'), $this->get('/login')->content());
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM restaurants'));
    }
}
