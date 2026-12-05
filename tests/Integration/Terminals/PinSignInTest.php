<?php

declare(strict_types=1);

namespace Tests\Integration\Terminals;

use App\Modules\Auth\Services\AuthService;
use App\Modules\Auth\Services\PinService;
use App\Modules\Terminals\Services\TerminalService;
use App\Modules\Tenancy\Domain\Restaurant;
use App\Modules\Users\Domain\User;
use Tests\DatabaseTestCase;
use Tests\Support\Factory;

final class PinSignInTest extends DatabaseTestCase
{
    private Restaurant $restaurant;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->restaurant = $this->factory->restaurant();
        $this->cashier = $this->factory->user($this->restaurant, 'cashier', ['name' => 'Sara']);

        // A manager pairs this browser, then signs out.
        $this->actingAs($this->factory->user($this->restaurant, 'manager'));
        $cookie = $this->post('/devices/pair', ['name' => 'Front counter'])->cookie(TerminalService::COOKIE);
        $this->cookies[TerminalService::COOKIE] = $cookie?->value ?? $this->fail('Not paired');
        $this->setPin($this->cashier, '4826');
        $this->post('/logout');
    }

    private function setPin(User $user, string $pin): void
    {
        $this->actingAs($user);
        $this->post('/profile/pin', ['pin_password' => Factory::PASSWORD, 'pin' => $pin, 'pin_confirmation' => $pin]);
    }

    private function signedInAs(): ?int
    {
        $id = $this->session()->get(AuthService::SESSION_KEY);

        return is_int($id) ? $id : null;
    }

    public function test_staff_switch_user_with_a_pin_on_a_paired_device(): void
    {
        $lock = $this->get('/lock');
        $this->assertSame(200, $lock->status());
        $this->assertStringContainsString('Sara', $lock->content());
        $this->assertStringContainsString('Front counter', $this->get('/lock', ['user' => $this->cashier->id])->content());

        $this->assertRedirectsTo('/pos', $this->post('/lock', ['user_id' => $this->cashier->id, 'pin' => '4826']));
        $this->assertSame($this->cashier->id, $this->signedInAs());

        // "Switch user" signs out but keeps the device on the lock screen.
        $this->assertRedirectsTo('/lock', $this->post('/lock/now'));
        $this->assertNull($this->signedInAs());
        $this->assertSame(200, $this->get('/lock')->status());
    }

    public function test_a_wrong_pin_is_rejected_and_throttled_per_user(): void
    {
        foreach (range(1, PinService::USER_ATTEMPTS) as $i) {
            $this->post('/lock', ['user_id' => $this->cashier->id, 'pin' => '0000']);
            $this->assertNotNull(error('pin'));
        }
        $this->assertSame(429, $this->post('/lock', ['user_id' => $this->cashier->id, 'pin' => '4826'])->status());
        $this->assertNull($this->signedInAs());
    }

    public function test_pins_only_work_on_a_paired_device_of_the_same_restaurant(): void
    {
        $paired = $this->cookies;
        $this->cookies = [];
        $this->assertRedirectsTo('/login', $this->get('/lock'));
        $this->assertSame(403, $this->post('/lock', ['user_id' => $this->cashier->id, 'pin' => '4826'])->status());

        $this->cookies = $paired;
        $other = $this->factory->user($this->factory->restaurant(['slug' => 'other']), 'cashier', ['name' => 'Outsider']);
        $this->db->execute('UPDATE users SET pin_hash = (SELECT pin_hash FROM (SELECT pin_hash FROM users WHERE id = ?) x) WHERE id = ?', [$this->cashier->id, $other->id]);

        $this->assertStringNotContainsString('Outsider', $this->get('/lock')->content());
        $this->post('/lock', ['user_id' => $other->id, 'pin' => '4826']);
        $this->assertNull($this->signedInAs());
    }

    public function test_deactivated_staff_cannot_use_their_pin(): void
    {
        $this->db->execute('UPDATE users SET is_active = 0 WHERE id = ?', [$this->cashier->id]);

        $this->assertStringNotContainsString('Sara', $this->get('/lock')->content());
        $this->post('/lock', ['user_id' => $this->cashier->id, 'pin' => '4826']);
        $this->assertNull($this->signedInAs());
    }

    public function test_setting_a_pin_needs_the_password_and_refuses_obvious_pins(): void
    {
        $this->actingAs($this->cashier);
        $before = $this->db->scalar('SELECT pin_hash FROM users WHERE id = ?', [$this->cashier->id]);

        $this->post('/profile/pin', ['pin_password' => 'wrong', 'pin' => '7391', 'pin_confirmation' => '7391']);
        $this->assertNotNull(error('pin_password'));
        foreach (['1234', '1111', '987654', '12a4', '123'] as $pin) {
            $this->post('/profile/pin', ['pin_password' => Factory::PASSWORD, 'pin' => $pin, 'pin_confirmation' => $pin]);
            $this->assertNotNull(error('pin'), "{$pin} should be refused");
        }
        $this->assertSame($before, $this->db->scalar('SELECT pin_hash FROM users WHERE id = ?', [$this->cashier->id]));
        $this->assertNotSame('4826', $before);

        $this->assertRedirectsTo('/profile', $this->post('/profile/pin/delete'));
        $this->assertNull($this->db->scalar('SELECT pin_hash FROM users WHERE id = ?', [$this->cashier->id]));
        $this->assertSame(1, (int) $this->db->scalar("SELECT COUNT(*) FROM audit_logs WHERE action = 'user.pin_removed'"));
    }

    public function test_login_page_offers_the_pin_screen_on_paired_devices_only(): void
    {
        $this->assertStringContainsString('/lock', $this->get('/login')->content());
        $this->assertRedirectsTo('/lock', $this->get('/'));

        $this->cookies = [];
        $this->assertStringNotContainsString(url('/lock'), $this->get('/login')->content());
        $this->assertRedirectsTo('/login', $this->get('/'));
    }
}
