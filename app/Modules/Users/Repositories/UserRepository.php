<?php

declare(strict_types=1);

namespace App\Modules\Users\Repositories;

use App\Core\Database\Connection;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Users\Domain\User;

final class UserRepository
{
    private const COLUMNS = 'id, restaurant_id, name, email, role, locale, theme, is_active, last_login_at, auth_epoch';

    public function __construct(private Connection $db, private TenantContext $tenant)
    {
    }

    // ---- Global lookups (authentication happens before a tenant is known)

    public function findForSession(int $id): ?User
    {
        $row = $this->db->selectOne('SELECT ' . self::COLUMNS . ' FROM users WHERE id = ?', [$id]);

        return $row === null ? null : User::fromRow($row);
    }

    /** @return array{user: User, hash: string}|null */
    public function findCredentials(string $email): ?array
    {
        $row = $this->db->selectOne('SELECT ' . self::COLUMNS . ', password_hash FROM users WHERE email = ?', [mb_strtolower(trim($email))]);

        return $row === null ? null : ['user' => User::fromRow($row), 'hash' => (string) $row['password_hash']];
    }

    public function emailTaken(string $email, ?int $exceptId = null): bool
    {
        return $this->db->scalar(
            'SELECT 1 FROM users WHERE email = ? AND id <> ?',
            [mb_strtolower(trim($email)), $exceptId ?? 0],
        ) !== null;
    }

    public function recordLogin(int $id, string $at, ?string $newHash = null): void
    {
        if ($newHash !== null) {
            $this->db->execute('UPDATE users SET last_login_at = ?, password_hash = ? WHERE id = ?', [$at, $newHash, $id]);

            return;
        }
        $this->db->execute('UPDATE users SET last_login_at = ? WHERE id = ?', [$at, $id]);
    }

    /** A user's PIN hash, only if they belong to the given restaurant and are active. */
    public function pinHash(int $restaurantId, int $userId): ?string
    {
        $hash = $this->db->scalar(
            'SELECT pin_hash FROM users WHERE id = ? AND restaurant_id = ? AND is_active = 1',
            [$userId, $restaurantId],
        );

        return is_string($hash) ? $hash : null;
    }

    /** @return list<User> active staff who can sign in with a PIN on this restaurant's devices */
    public function withPin(int $restaurantId): array
    {
        $rows = $this->db->select(
            'SELECT ' . self::COLUMNS . " FROM users
             WHERE restaurant_id = ? AND is_active = 1 AND pin_hash IS NOT NULL
             ORDER BY FIELD(role, 'cashier', 'manager', 'owner', 'kitchen'), name",
            [$restaurantId],
        );

        return array_map(User::fromRow(...), $rows);
    }

    // ---- Tenant-scoped

    /** @return list<User> */
    public function all(): array
    {
        $rows = $this->db->select(
            'SELECT ' . self::COLUMNS . " FROM users WHERE restaurant_id = ?
             ORDER BY is_active DESC, FIELD(role, 'owner', 'manager', 'cashier', 'kitchen'), name",
            [$this->tenant->id()],
        );

        return array_map(User::fromRow(...), $rows);
    }

    public function find(int $id): ?User
    {
        $row = $this->db->selectOne(
            'SELECT ' . self::COLUMNS . ' FROM users WHERE id = ? AND restaurant_id = ?',
            [$id, $this->tenant->id()],
        );

        return $row === null ? null : User::fromRow($row);
    }

    /**
     * @param array{name: string, email: string, password_hash: string, role: string, locale?: ?string} $data
     */
    public function create(array $data, ?int $restaurantId = null): int
    {
        return $this->db->insert(
            'INSERT INTO users (restaurant_id, name, email, password_hash, role, locale) VALUES (?, ?, ?, ?, ?, ?)',
            [
                $restaurantId ?? $this->tenant->id(),
                $data['name'],
                mb_strtolower(trim($data['email'])),
                $data['password_hash'],
                $data['role'],
                $data['locale'] ?? null,
            ],
        );
    }

    /** @param array{name: string, email: string, role: string, is_active: bool, password_hash?: string} $data */
    public function update(int $id, array $data): void
    {
        $sql = 'UPDATE users SET name = ?, email = ?, role = ?, is_active = ?';
        $bindings = [$data['name'], mb_strtolower(trim($data['email'])), $data['role'], $data['is_active']];
        if (isset($data['password_hash'])) {
            $sql .= ', password_hash = ?, auth_epoch = auth_epoch + 1';
            $bindings[] = $data['password_hash'];
        }

        $this->db->execute($sql . ' WHERE id = ? AND restaurant_id = ?', [...$bindings, $id, $this->tenant->id()]);
    }

    /** The signed-in user's own preferences (tenant-scoped like every write). */
    public function updateProfile(int $id, string $name, ?string $locale, string $theme): void
    {
        $this->db->execute(
            'UPDATE users SET name = ?, locale = ?, theme = ? WHERE id = ? AND restaurant_id = ?',
            [$name, $locale, $theme, $id, $this->tenant->id()],
        );
    }

    public function passwordHash(int $id): ?string
    {
        $hash = $this->db->scalar('SELECT password_hash FROM users WHERE id = ? AND restaurant_id = ?', [$id, $this->tenant->id()]);

        return is_string($hash) ? $hash : null;
    }

    public function setPassword(int $id, string $hash): void
    {
        $this->db->execute('UPDATE users SET password_hash = ?, auth_epoch = auth_epoch + 1 WHERE id = ? AND restaurant_id = ?', [$hash, $id, $this->tenant->id()]);
    }

    /** Password reset by email: the user is not signed in, so there is no tenant yet. */
    public function resetPassword(int $id, string $hash): void
    {
        $this->db->execute('UPDATE users SET password_hash = ?, auth_epoch = auth_epoch + 1 WHERE id = ?', [$hash, $id]);
    }

    public function authEpoch(int $id): int
    {
        return (int) $this->db->scalar('SELECT auth_epoch FROM users WHERE id = ?', [$id]);
    }

    public function setPin(int $id, ?string $hash): void
    {
        $this->db->execute('UPDATE users SET pin_hash = ? WHERE id = ? AND restaurant_id = ?', [$hash, $id, $this->tenant->id()]);
    }

    public function hasPin(int $id): bool
    {
        return $this->db->scalar(
            'SELECT 1 FROM users WHERE id = ? AND restaurant_id = ? AND pin_hash IS NOT NULL',
            [$id, $this->tenant->id()],
        ) !== null;
    }

    public function countActiveOwners(): int
    {
        return (int) $this->db->scalar(
            "SELECT COUNT(*) FROM users WHERE restaurant_id = ? AND role = 'owner' AND is_active = 1",
            [$this->tenant->id()],
        );
    }
}
