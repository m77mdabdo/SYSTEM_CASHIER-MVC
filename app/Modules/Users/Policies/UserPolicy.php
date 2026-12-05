<?php

declare(strict_types=1);

namespace App\Modules\Users\Policies;

use App\Modules\Users\Domain\Permission;
use App\Modules\Users\Domain\Role;
use App\Modules\Users\Domain\User;

/** Who may manage which staff account. */
final class UserPolicy
{
    public function manage(User $actor, User $target): bool
    {
        if (! $actor->can(Permission::USERS_MANAGE) || $actor->restaurantId !== $target->restaurantId) {
            return false;
        }

        // Managers cannot touch owner accounts.
        return $actor->isOwner() || ! $target->isOwner();
    }

    public function assignRole(User $actor, Role $role): bool
    {
        return $actor->can(Permission::USERS_MANAGE) && ($actor->isOwner() || $role !== Role::Owner);
    }

    /** @return list<Role> */
    public function assignableRoles(User $actor): array
    {
        return array_values(array_filter(Role::cases(), fn (Role $role): bool => $this->assignRole($actor, $role)));
    }
}
