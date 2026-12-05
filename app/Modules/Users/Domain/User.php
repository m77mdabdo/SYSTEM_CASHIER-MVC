<?php

declare(strict_types=1);

namespace App\Modules\Users\Domain;

final class User
{
    public function __construct(
        public readonly int $id,
        public readonly int $restaurantId,
        public readonly string $name,
        public readonly string $email,
        public readonly Role $role,
        public readonly ?string $locale,
        public readonly bool $isActive,
        public readonly ?string $lastLoginAt,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['restaurant_id'],
            (string) $row['name'],
            (string) $row['email'],
            Role::from((string) $row['role']),
            $row['locale'] !== null ? (string) $row['locale'] : null,
            (bool) $row['is_active'],
            $row['last_login_at'] !== null ? (string) $row['last_login_at'] : null,
        );
    }

    public function can(string $permission): bool
    {
        return $this->isActive && $this->role->can($permission);
    }

    public function isOwner(): bool
    {
        return $this->role === Role::Owner;
    }
}
