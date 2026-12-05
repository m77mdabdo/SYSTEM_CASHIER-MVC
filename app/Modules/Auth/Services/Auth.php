<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Modules\Users\Domain\User;

/** Holds the authenticated user for the current request (set by Authenticate). */
final class Auth
{
    private ?User $user = null;

    public function setUser(?User $user): void
    {
        $this->user = $user;
    }

    public function user(): ?User
    {
        return $this->user;
    }

    public function check(): bool
    {
        return $this->user !== null;
    }

    public function id(): ?int
    {
        return $this->user?->id;
    }

    public function userOrFail(): User
    {
        return $this->user ?? throw new \LogicException('No authenticated user.');
    }
}
