<?php

declare(strict_types=1);

namespace App\Modules\Terminals\Repositories;

use App\Core\Database\Connection;
use App\Modules\Terminals\Domain\Device;
use App\Modules\Tenancy\TenantContext;

final class DeviceRepository
{
    private const SELECT = 'SELECT d.*, r.name AS register_name FROM devices d LEFT JOIN registers r ON r.id = d.register_id';

    public function __construct(private Connection $db, private TenantContext $tenant)
    {
    }

    /** @return list<Device> paired devices that have not been revoked */
    public function active(): array
    {
        $rows = $this->db->select(
            self::SELECT . ' WHERE d.restaurant_id = ? AND d.revoked_at IS NULL ORDER BY d.name',
            [$this->tenant->id()],
        );

        return array_map(Device::fromRow(...), $rows);
    }

    public function find(int $id): ?Device
    {
        $row = $this->db->selectOne(
            self::SELECT . ' WHERE d.id = ? AND d.restaurant_id = ? AND d.revoked_at IS NULL',
            [$id, $this->tenant->id()],
        );

        return $row === null ? null : Device::fromRow($row);
    }

    /** Looked up before any tenant is known: the token itself identifies the restaurant. */
    public function findByTokenHash(string $hash): ?Device
    {
        $row = $this->db->selectOne(self::SELECT . ' WHERE d.token_hash = ? AND d.revoked_at IS NULL', [$hash]);

        return $row === null ? null : Device::fromRow($row);
    }

    public function create(string $name, ?int $registerId, string $tokenHash, int $pairedBy, string $now): int
    {
        return $this->db->insert(
            'INSERT INTO devices (restaurant_id, register_id, name, token_hash, paired_by, created_at, last_seen_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$this->tenant->id(), $registerId, $name, $tokenHash, $pairedBy, $now, $now],
        );
    }

    public function update(int $id, string $name, ?int $registerId): void
    {
        $this->db->execute(
            'UPDATE devices SET name = ?, register_id = ? WHERE id = ? AND restaurant_id = ? AND revoked_at IS NULL',
            [$name, $registerId, $id, $this->tenant->id()],
        );
    }

    public function revoke(int $id, string $now): void
    {
        $this->db->execute(
            'UPDATE devices SET revoked_at = ? WHERE id = ? AND restaurant_id = ? AND revoked_at IS NULL',
            [$now, $id, $this->tenant->id()],
        );
    }

    /** Written at most every few minutes per device (see DeviceService::TOUCH_EVERY). */
    public function touch(int $id, string $now): void
    {
        $this->db->execute('UPDATE devices SET last_seen_at = ? WHERE id = ?', [$now, $id]);
    }
}
