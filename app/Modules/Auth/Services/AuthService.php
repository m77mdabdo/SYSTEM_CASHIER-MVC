<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Core\Exceptions\TooManyRequestsException;
use App\Core\Security\PasswordHasher;
use App\Core\Security\RateLimiter;
use App\Core\Session\Session;
use App\Core\Support\Clock;
use App\Modules\Tenancy\Repositories\RestaurantRepository;
use App\Modules\Users\Domain\User;
use App\Modules\Users\Repositories\UserRepository;

final class AuthService
{
    public const MAX_ATTEMPTS = 5;
    public const DECAY_SECONDS = 900;
    public const SESSION_KEY = 'auth.user_id';
    /** The user's auth_epoch at sign-in; a password change raises it and ends older sessions. */
    public const EPOCH_KEY = 'auth.epoch';

    public function __construct(
        private UserRepository $users,
        private RestaurantRepository $restaurants,
        private PasswordHasher $hasher,
        private RateLimiter $limiter,
        private Session $session,
        private Clock $clock,
    ) {
    }

    /**
     * Verify credentials with throttling. Returns null for any failure so the
     * caller cannot reveal whether the email exists.
     *
     * @throws TooManyRequestsException
     */
    public function attempt(string $email, string $password, string $ip): ?User
    {
        $key = 'login|' . mb_strtolower(trim($email)) . '|' . $ip;
        if ($this->limiter->tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw new TooManyRequestsException($this->limiter->availableIn($key));
        }

        $credentials = $this->users->findCredentials($email);
        $valid = $this->hasher->verify($password, $credentials['hash'] ?? null);

        $user = $credentials['user'] ?? null;
        $restaurant = $user !== null ? $this->restaurants->find($user->restaurantId) : null;

        if (! $valid || $user === null || ! $user->isActive || $restaurant === null || ! $restaurant->isActive) {
            $this->limiter->hit($key, self::DECAY_SECONDS);

            return null;
        }

        $this->limiter->clear($key);
        $hash = (string) ($credentials['hash'] ?? '');
        $this->users->recordLogin(
            $user->id,
            $this->clock->now()->format('Y-m-d H:i:s'),
            $this->hasher->needsRehash($hash) ? $this->hasher->hash($password) : null,
        );

        return $user;
    }

    public function login(User $user): void
    {
        $this->session->regenerate();
        $this->session->put(self::SESSION_KEY, $user->id);
        $this->session->put(self::EPOCH_KEY, $user->authEpoch);
        // A language picked on the sign-in page wins over the saved preference.
        if ($user->locale !== null && ! $this->session->has('locale')) {
            $this->session->put('locale', $user->locale);
        }
    }

    public function logout(): void
    {
        $this->session->invalidate();
    }

    public function currentUserId(): ?int
    {
        $id = $this->session->get(self::SESSION_KEY);

        return is_int($id) ? $id : null;
    }
}
