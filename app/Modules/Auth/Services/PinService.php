<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Core\Exceptions\TooManyRequestsException;
use App\Core\I18n\Translator;
use App\Core\Security\PasswordHasher;
use App\Core\Security\RateLimiter;
use App\Core\Support\Clock;
use App\Core\Validation\ValidationException;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Terminals\Domain\Device;
use App\Modules\Users\Domain\User;
use App\Modules\Users\Repositories\UserRepository;

/**
 * Staff PINs: a quick way to switch user on a paired terminal.
 *
 * A PIN alone is weak, so it is only accepted on a device a manager paired,
 * for a user of that device's restaurant, and attempts are throttled per
 * user and per device. Email + password remains the way in everywhere else.
 */
final class PinService
{
    public const USER_ATTEMPTS = 5;
    public const DEVICE_ATTEMPTS = 20;
    public const DECAY_SECONDS = 900;

    public function __construct(
        private UserRepository $users,
        private PasswordHasher $hasher,
        private RateLimiter $limiter,
        private AuditLogger $audit,
        private Translator $translator,
        private Clock $clock,
    ) {
    }

    /** Rejects PINs a colleague could guess at a glance. */
    public static function isWeak(string $pin): bool
    {
        if (count(array_unique(str_split($pin))) === 1) {
            return true;
        }

        return str_contains('0123456789', $pin) || str_contains('9876543210', $pin);
    }

    public function set(User $user, string $pin): void
    {
        if (preg_match('/^\d{4,6}$/', $pin) !== 1) {
            throw ValidationException::withMessage('pin', $this->translator->get('profile.pin_format'));
        }
        if (self::isWeak($pin)) {
            throw ValidationException::withMessage('pin', $this->translator->get('profile.pin_weak'));
        }

        $this->users->setPin($user->id, $this->hasher->hash($pin));
        $this->audit->log('user.pin_set', 'user', $user->id);
    }

    public function remove(User $user): void
    {
        $this->users->setPin($user->id, null);
        $this->audit->log('user.pin_removed', 'user', $user->id);
    }

    /**
     * Returns the user on success, null otherwise.
     *
     * @throws TooManyRequestsException
     */
    public function attempt(Device $device, int $userId, string $pin): ?User
    {
        $deviceKey = 'pin|device:' . $device->id;
        $userKey = $deviceKey . '|user:' . $userId;
        foreach ([[$deviceKey, self::DEVICE_ATTEMPTS], [$userKey, self::USER_ATTEMPTS]] as [$key, $max]) {
            if ($this->limiter->tooManyAttempts($key, $max)) {
                throw new TooManyRequestsException($this->limiter->availableIn($key));
            }
        }

        $hash = $this->users->pinHash($device->restaurantId, $userId);
        $valid = preg_match('/^\d{4,6}$/', $pin) === 1 && $this->hasher->verify($pin, $hash);
        $user = $valid ? $this->users->findForSession($userId) : null;

        if ($user === null || ! $user->isActive) {
            $this->limiter->hit($deviceKey, self::DECAY_SECONDS);
            $this->limiter->hit($userKey, self::DECAY_SECONDS);

            return null;
        }

        $this->limiter->clear($userKey);
        $this->users->recordLogin($user->id, $this->clock->now()->format('Y-m-d H:i:s'));

        return $user;
    }
}
