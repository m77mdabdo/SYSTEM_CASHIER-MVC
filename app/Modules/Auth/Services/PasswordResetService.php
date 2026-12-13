<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Core\Config;
use App\Core\Database\Connection;
use App\Core\Exceptions\TooManyRequestsException;
use App\Core\I18n\Translator;
use App\Core\Logging\Logger;
use App\Core\Mail\MailException;
use App\Core\Mail\Mailer;
use App\Core\Mail\Message;
use App\Core\Security\PasswordHasher;
use App\Core\Security\RateLimiter;
use App\Core\Support\Clock;
use App\Modules\Tenancy\Repositories\RestaurantRepository;
use App\Modules\Users\Repositories\UserRepository;

/**
 * "Forgot password": a one-time link, valid for an hour, sent to the account's
 * email. The answer is the same whether or not the email exists, and only the
 * SHA-256 of the token is stored.
 */
final class PasswordResetService
{
    public const TTL_SECONDS = 3600;
    public const MAX_REQUESTS = 3;
    public const DECAY_SECONDS = 900;

    public function __construct(
        private Connection $db,
        private UserRepository $users,
        private RestaurantRepository $restaurants,
        private PasswordHasher $hasher,
        private RateLimiter $limiter,
        private Mailer $mailer,
        private Translator $translator,
        private Config $config,
        private Logger $logger,
        private Clock $clock,
    ) {
    }

    /** @throws TooManyRequestsException */
    public function request(string $email, string $ip): void
    {
        $email = mb_strtolower(trim($email));
        foreach (['reset|' . $email . '|' . $ip => self::MAX_REQUESTS, 'reset-ip|' . $ip => self::MAX_REQUESTS * 3] as $key => $max) {
            if ($this->limiter->tooManyAttempts($key, $max)) {
                throw new TooManyRequestsException($this->limiter->availableIn($key));
            }
            $this->limiter->hit($key, self::DECAY_SECONDS);
        }

        $user = $this->users->findCredentials($email)['user'] ?? null;
        $restaurant = $user !== null ? $this->restaurants->find($user->restaurantId) : null;
        if ($user === null || ! $user->isActive || $restaurant === null || ! $restaurant->isActive) {
            return;
        }

        $token = bin2hex(random_bytes(32));
        $now = $this->clock->now();
        $this->db->transaction(function () use ($user, $token, $now): void {
            // Only the newest link works.
            $this->db->execute('DELETE FROM password_resets WHERE user_id = ?', [$user->id]);
            $this->db->execute(
                'INSERT INTO password_resets (user_id, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?)',
                [$user->id, hash('sha256', $token), $now->modify('+' . self::TTL_SECONDS . ' seconds')->format('Y-m-d H:i:s'), $now->format('Y-m-d H:i:s')],
            );
        });

        $locale = $user->locale ?? $this->translator->locale();
        $link = rtrim((string) $this->config->get('app.url'), '/') . '/reset-password/' . $token;
        $vars = ['name' => $user->name, 'app' => (string) $this->config->get('app.name'), 'link' => $link, 'minutes' => intdiv(self::TTL_SECONDS, 60)];

        try {
            $this->mailer->send(new Message(
                $user->email,
                $this->translator->get('auth.reset_mail_subject', $vars, $locale),
                $this->translator->get('auth.reset_mail_body', $vars, $locale),
            ));
        } catch (MailException $e) {
            // The person still sees the neutral answer; the reason goes to the log.
            $this->logger->error('Password reset mail failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }

    /** The user id a valid, unused, unexpired token belongs to. */
    public function userFor(string $token): ?int
    {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return null;
        }
        $id = $this->db->scalar(
            'SELECT user_id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?',
            [hash('sha256', $token), $this->clock->now()->format('Y-m-d H:i:s')],
        );

        return $id !== null ? (int) $id : null;
    }

    /** Sets the new password and ends every session of that user. False if the link is no longer valid. */
    public function reset(string $token, string $password): bool
    {
        return $this->db->transaction(function () use ($token, $password): bool {
            $userId = $this->userFor($token);
            if ($userId === null) {
                return false;
            }
            $used = $this->db->execute(
                'UPDATE password_resets SET used_at = ? WHERE token_hash = ? AND used_at IS NULL',
                [$this->clock->now()->format('Y-m-d H:i:s'), hash('sha256', $token)],
            );
            if ($used !== 1) {
                return false;
            }
            $this->users->resetPassword($userId, $this->hasher->hash($password));

            return true;
        });
    }
}
