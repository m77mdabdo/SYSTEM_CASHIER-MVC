<?php

declare(strict_types=1);

namespace App\Modules\Users\Services;

use App\Core\Database\Connection;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\NotFoundException;
use App\Core\I18n\Translator;
use App\Core\Security\PasswordHasher;
use App\Core\Validation\ValidationException;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Users\Domain\DemoAccount;
use App\Modules\Users\Domain\Role;
use App\Modules\Users\Domain\User;
use App\Modules\Users\Policies\UserPolicy;
use App\Modules\Users\Repositories\UserRepository;

final class UserService
{
    public function __construct(
        private UserRepository $users,
        private UserPolicy $policy,
        private PasswordHasher $hasher,
        private AuditLogger $audit,
        private Translator $translator,
        private Connection $db,
        private DemoAccount $demo,
    ) {
    }

    /**
     * @param array{name: string, email: string, role: string, password: string, locale?: ?string} $data
     */
    public function create(User $actor, array $data): int
    {
        $role = Role::from($data['role']);
        if (! $this->policy->assignRole($actor, $role)) {
            throw new ForbiddenException();
        }
        $this->ensureEmailFree($data['email'], null, $data);

        return $this->db->transaction(function () use ($data, $role): int {
            $id = $this->users->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password_hash' => $this->hasher->hash($data['password']),
                'role' => $role->value,
                'locale' => $data['locale'] ?? null,
            ]);
            $this->audit->log('user.created', 'user', $id, ['role' => $role->value]);

            return $id;
        });
    }

    /**
     * @param array{name: string, email: string, role: string, is_active: bool, password?: ?string} $data
     */
    public function update(User $actor, int $id, array $data): void
    {
        $target = $this->findManageable($actor, $id);
        $this->demo->guard($target->email, 'email');
        $role = Role::from($data['role']);
        $active = (bool) $data['is_active'];

        if (! $this->policy->assignRole($actor, $role)) {
            throw new ForbiddenException();
        }
        if ($target->id === $actor->id && (! $active || $role !== $actor->role)) {
            throw new DomainException('staff.cannot_demote_self', [], 'role');
        }
        $this->ensureEmailFree($data['email'], $target->id, $data);

        $this->db->transaction(function () use ($target, $data, $role, $active): void {
            $this->users->update($target->id, [
                'name' => $data['name'],
                'email' => $data['email'],
                'role' => $role->value,
                'is_active' => $active,
            ] + (! empty($data['password']) ? ['password_hash' => $this->hasher->hash((string) $data['password'])] : []));

            // Checked after the write, inside the transaction, so two concurrent edits cannot both remove the last owner.
            if ($target->isOwner() && $this->users->countActiveOwners() === 0) {
                throw new DomainException('staff.last_owner', [], 'role');
            }

            if ($target->role !== $role) {
                $this->audit->log('user.role_changed', 'user', $target->id, ['from' => $target->role->value, 'to' => $role->value]);
            }
            if ($target->isActive !== $active) {
                $this->audit->log($active ? 'user.activated' : 'user.deactivated', 'user', $target->id);
            }
        });
    }

    public function findManageable(User $actor, int $id): User
    {
        $target = $this->users->find($id) ?? throw new NotFoundException();
        if (! $this->policy->manage($actor, $target)) {
            throw new ForbiddenException();
        }

        return $target;
    }

    /** @param array<string, mixed> $input */
    private function ensureEmailFree(string $email, ?int $exceptId, array $input): void
    {
        if ($this->users->emailTaken($email, $exceptId)) {
            unset($input['password']);
            throw ValidationException::withMessage('email', $this->translator->get('auth.email_taken'), $input);
        }
    }
}
