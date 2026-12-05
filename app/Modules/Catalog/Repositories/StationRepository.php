<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Repositories;

use App\Core\Database\Connection;
use App\Modules\Catalog\Domain\Station;
use App\Modules\Tenancy\TenantContext;

final class StationRepository
{
    public function __construct(private Connection $db, private TenantContext $tenant)
    {
    }

    /** @return list<Station> */
    public function all(): array
    {
        $rows = $this->db->select('SELECT * FROM kitchen_stations WHERE restaurant_id = ? ORDER BY sort_order, name', [$this->tenant->id()]);

        return array_map(Station::fromRow(...), $rows);
    }

    public function find(int $id): ?Station
    {
        $row = $this->db->selectOne('SELECT * FROM kitchen_stations WHERE id = ? AND restaurant_id = ?', [$id, $this->tenant->id()]);

        return $row === null ? null : Station::fromRow($row);
    }

    public function nameTaken(string $name, ?int $exceptId = null): bool
    {
        return $this->db->scalar(
            'SELECT 1 FROM kitchen_stations WHERE restaurant_id = ? AND name = ? AND id <> ?',
            [$this->tenant->id(), $name, $exceptId ?? 0],
        ) !== null;
    }

    public function create(string $name, int $sortOrder): int
    {
        return $this->db->insert('INSERT INTO kitchen_stations (restaurant_id, name, sort_order) VALUES (?, ?, ?)', [$this->tenant->id(), $name, $sortOrder]);
    }

    public function update(int $id, string $name, int $sortOrder): void
    {
        $this->db->execute('UPDATE kitchen_stations SET name = ?, sort_order = ? WHERE id = ? AND restaurant_id = ?', [$name, $sortOrder, $id, $this->tenant->id()]);
    }

    /** Categories on this station fall back to "all stations" (FK ON DELETE SET NULL). */
    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM kitchen_stations WHERE id = ? AND restaurant_id = ?', [$id, $this->tenant->id()]);
    }
}
