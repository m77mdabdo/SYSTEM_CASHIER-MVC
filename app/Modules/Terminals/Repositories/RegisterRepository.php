<?php

declare(strict_types=1);

namespace App\Modules\Terminals\Repositories;

use App\Core\Database\Connection;
use App\Modules\Terminals\Domain\Register;
use App\Modules\Tenancy\TenantContext;

final class RegisterRepository
{
    public function __construct(private Connection $db, private TenantContext $tenant)
    {
    }

    /** @return list<Register> */
    public function all(bool $activeOnly = false): array
    {
        $rows = $this->db->select(
            'SELECT * FROM registers WHERE restaurant_id = ?' . ($activeOnly ? ' AND is_active = 1' : '') . ' ORDER BY name',
            [$this->tenant->id()],
        );

        return array_map(Register::fromRow(...), $rows);
    }

    public function find(int $id): ?Register
    {
        $row = $this->db->selectOne('SELECT * FROM registers WHERE id = ? AND restaurant_id = ?', [$id, $this->tenant->id()]);

        return $row === null ? null : Register::fromRow($row);
    }

    public function nameTaken(string $name, ?int $exceptId = null): bool
    {
        return $this->db->scalar(
            'SELECT 1 FROM registers WHERE restaurant_id = ? AND name = ? AND id <> ?',
            [$this->tenant->id(), $name, $exceptId ?? 0],
        ) !== null;
    }

    public function create(string $name): int
    {
        return $this->db->insert('INSERT INTO registers (restaurant_id, name) VALUES (?, ?)', [$this->tenant->id(), $name]);
    }

    public function update(int $id, string $name, bool $active): void
    {
        $this->db->execute(
            'UPDATE registers SET name = ?, is_active = ? WHERE id = ? AND restaurant_id = ?',
            [$name, (int) $active, $id, $this->tenant->id()],
        );
    }
}
