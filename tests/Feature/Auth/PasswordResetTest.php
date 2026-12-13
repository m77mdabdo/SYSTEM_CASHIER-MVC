<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Core\Mail\ArrayMailer;
use App\Core\Mail\Mailer;
use App\Modules\Auth\Services\AuthService;
use App\Modules\Users\Domain\User;
use Tests\DatabaseTestCase;
use Tests\Support\Factory;

final class PasswordResetTest extends DatabaseTestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->factory->user($this->factory->restaurant(), 'owner');
    }

    private function mailer(): ArrayMailer
    {
        $mailer = $this->make(Mailer::class);
        $this->assertInstanceOf(ArrayMailer::class, $mailer);

        return $mailer;
    }

    private function requestLink(): string
    {
        $this->post('/forgot-password', ['email' => strtoupper($this->user->email)]);
        $message = end($this->mailer()->sent) ?: $this->fail('No mail sent');
        $this->assertSame($this->user->email, $message->to);
        $this->assertSame(1, preg_match('#http://pos\.test/reset-password/([a-f0-9]{64})#', $message->text, $m));

        return $m[1];
    }

    public function test_the_link_is_mailed_and_only_its_hash_is_stored(): void
    {
        $this->assertStringContainsString('/forgot-password', $this->get('/login')->content());

        $token = $this->requestLink();

        $this->assertSame(hash('sha256', $token), $this->db->scalar('SELECT token_hash FROM password_resets'));
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM password_resets WHERE token_hash = ?', [$token]));
    }

    public function test_unknown_emails_get_the_same_answer_and_no_mail(): void
    {
        $this->assertRedirectsTo('/forgot-password', $this->post('/forgot-password', ['email' => 'nobody@example.test']));
        $this->assertSame(__('auth.reset_sent'), flash('success'));
        $this->assertRedirectsTo('/forgot-password', $this->post('/forgot-password', ['email' => $this->user->email]));

        $this->assertCount(1, $this->mailer()->sent, 'Only the real account gets mail; both see the same message');
    }

    public function test_the_link_sets_a_new_password_once_and_signs_out_other_sessions(): void
    {
        $token = $this->requestLink();
        $this->actingAs($this->user);                         // signed in somewhere else
        $this->session()->invalidate();

        $page = $this->get("/reset-password/{$token}");
        $this->assertSame(200, $page->status());
        $this->assertSame('no-referrer', $page->header('Referrer-Policy'));

        $this->post("/reset-password/{$token}", ['password' => 'short', 'password_confirmation' => 'short']);
        $this->assertNotNull(error('password'));

        $response = $this->post("/reset-password/{$token}", ['password' => 'Fresh-Pass-2026', 'password_confirmation' => 'Fresh-Pass-2026']);
        $this->assertRedirectsTo('/login', $response);

        $this->post('/login', ['email' => $this->user->email, 'password' => Factory::PASSWORD]);
        $this->assertNull($this->session()->get(AuthService::SESSION_KEY), 'The old password no longer works');
        $this->post('/login', ['email' => $this->user->email, 'password' => 'Fresh-Pass-2026']);
        $this->assertSame($this->user->id, $this->session()->get(AuthService::SESSION_KEY));

        // A session started before the reset (epoch 0) is ended.
        $this->session()->put(AuthService::EPOCH_KEY, 0);
        $this->assertRedirectsTo('/login', $this->get('/dashboard'));

        $this->assertSame(410, $this->get("/reset-password/{$token}")->status(), 'One use only');
    }

    public function test_expired_and_forged_links_are_refused(): void
    {
        $token = $this->requestLink();
        $this->db->execute('UPDATE password_resets SET expires_at = ?', ['2000-01-01 00:00:00']);

        $this->assertSame(410, $this->get("/reset-password/{$token}")->status());
        $this->post("/reset-password/{$token}", ['password' => 'Fresh-Pass-2026', 'password_confirmation' => 'Fresh-Pass-2026']);
        $this->assertRedirectsTo('/dashboard', $this->post('/login', ['email' => $this->user->email, 'password' => Factory::PASSWORD])); // password unchanged
        $this->session()->invalidate();

        $this->assertSame(410, $this->get('/reset-password/' . str_repeat('a', 64))->status());
        $this->assertSame(410, $this->get('/reset-password/not-a-token')->status());
    }

    public function test_only_the_newest_link_works(): void
    {
        $first = $this->requestLink();
        $second = $this->requestLink();

        $this->assertSame(410, $this->get("/reset-password/{$first}")->status());
        $this->assertSame(200, $this->get("/reset-password/{$second}")->status());
    }

    public function test_requests_are_rate_limited(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->post('/forgot-password', ['email' => $this->user->email]);
        }

        $this->assertSame(429, $this->post('/forgot-password', ['email' => $this->user->email])->status());
        $this->assertCount(3, $this->mailer()->sent);
    }

    public function test_changing_the_password_keeps_this_session_and_ends_the_others(): void
    {
        $this->post('/login', ['email' => $this->user->email, 'password' => Factory::PASSWORD]);
        $this->post('/profile/password', [
            'current_password' => Factory::PASSWORD, 'password' => 'Another-Pass-1', 'password_confirmation' => 'Another-Pass-1',
        ]);

        $this->assertSame(200, $this->get('/profile')->status(), 'This device stays signed in');

        $this->session()->put(AuthService::EPOCH_KEY, 0);       // a device signed in before the change
        $this->assertRedirectsTo('/login', $this->get('/profile'));
    }
}
