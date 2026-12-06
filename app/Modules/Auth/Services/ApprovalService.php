<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\TooManyRequestsException;
use App\Core\Security\PasswordHasher;
use App\Core\Security\RateLimiter;
use App\Modules\Users\Domain\User;
use App\Modules\Users\Repositories\UserRepository;

/**
 * "Manager, can you approve this?" — a discount or a voided line by someone
 * without the permission needs a colleague who has it to type their PIN on
 * the same screen. The approver is recorded in the audit log.
 */
final class ApprovalService
{
    public const MAX_ATTEMPTS = 5;
    public const DECAY_SECONDS = 900;

    public function __construct(
        private UserRepository $users,
        private PasswordHasher $hasher,
        private RateLimiter $limiter,
    ) {
    }

    /**
     * The user who authorises the action: the actor if allowed, else the approver.
     *
     * @param array{user_id?: mixed, pin?: mixed}|null $approval
     * @throws DomainException when approval is needed and missing or wrong
     * @throws TooManyRequestsException
     */
    public function authorize(User $actor, string $permission, ?array $approval): User
    {
        if ($actor->can($permission)) {
            return $actor;
        }
        if ($approval === null || ! isset($approval['user_id'], $approval['pin'])) {
            throw new DomainException('orders.approval_required', [], 'approval');
        }

        $key = 'approval|user:' . $actor->id;
        if ($this->limiter->tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw new TooManyRequestsException($this->limiter->availableIn($key));
        }

        $approverId = (int) $approval['user_id'];
        $pin = (string) $approval['pin'];
        $approver = $this->users->find($approverId);
        $valid = $approver !== null
            && $approver->id !== $actor->id
            && $approver->can($permission)
            && preg_match('/^\d{4,6}$/', $pin) === 1
            && $this->hasher->verify($pin, $this->users->pinHash($actor->restaurantId, $approverId));

        if (! $valid || $approver === null) {
            $this->limiter->hit($key, self::DECAY_SECONDS);
            throw new DomainException('orders.approval_failed', [], 'approval');
        }
        $this->limiter->clear($key);

        return $approver;
    }

    /** @return list<User> staff who can approve this permission and have a PIN */
    public function approvers(int $restaurantId, string $permission): array
    {
        return array_values(array_filter($this->users->withPin($restaurantId), static fn (User $u): bool => $u->can($permission)));
    }
}
