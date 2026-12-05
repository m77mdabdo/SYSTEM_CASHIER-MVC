<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\Database\Connection;
use App\Core\Security\PasswordHasher;
use App\Modules\Tenancy\Domain\Restaurant;
use App\Modules\Tenancy\Repositories\RestaurantRepository;
use App\Modules\Users\Domain\User;
use App\Modules\Users\Repositories\UserRepository;

/** Builds test data directly through the repositories. */
final class Factory
{
    public const PASSWORD = 'Secret@123';

    private static ?string $hash = null;

    public function __construct(private Connection $db, private RestaurantRepository $restaurants, private UserRepository $users)
    {
    }

    /** @param array<string, mixed> $overrides */
    public function restaurant(array $overrides = []): Restaurant
    {
        $id = $this->restaurants->create([
            'name' => $overrides['name'] ?? 'Saffron House',
            'slug' => $overrides['slug'] ?? 'r-' . bin2hex(random_bytes(4)),
            'locale' => 'en',
        ]);
        if ($overrides !== []) {
            $this->restaurants->update($id, $overrides);
        }
        if (isset($overrides['is_active'])) {
            $this->db->execute('UPDATE restaurants SET is_active = ? WHERE id = ?', [(int) $overrides['is_active'], $id]);
        }

        return $this->restaurants->find($id) ?? throw new \LogicException();
    }

    public function user(Restaurant $restaurant, string $role = 'owner', array $overrides = []): User
    {
        self::$hash ??= (new PasswordHasher())->hash(self::PASSWORD);
        $id = $this->users->create([
            'name' => $overrides['name'] ?? ucfirst($role) . ' ' . bin2hex(random_bytes(2)),
            'email' => $overrides['email'] ?? $role . '.' . bin2hex(random_bytes(4)) . '@example.test',
            'password_hash' => self::$hash,
            'role' => $role,
        ], $restaurant->id);
        if (array_key_exists('is_active', $overrides)) {
            $this->db->execute('UPDATE users SET is_active = ? WHERE id = ?', [(int) $overrides['is_active'], $id]);
        }

        return $this->users->findForSession($id) ?? throw new \LogicException();
    }
}
