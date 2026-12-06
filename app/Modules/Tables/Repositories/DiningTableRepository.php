<?php

declare(strict_types=1);

namespace App\Modules\Tables\Repositories;

use App\Core\Database\Connection;
use App\Modules\Tables\Domain\DiningTable;
use App\Modules\Tenancy\TenantContext;

final class DiningTableRepository
{
    public function __construct(private Connection $db, private TenantContext $tenant)
    {
    }

    /** @return list<DiningTable> with the number of open (not completed/cancelled) orders per table */
    public function all(bool $activeOnly = false): array
    {
        $rows = $this->db->select(
            "SELECT t.*, (
                SELECT COUNT(*) FROM orders o
                WHERE o.restaurant_id = t.restaurant_id AND o.dining_table_id = t.id
                  AND o.status <> 'cancelled' AND (o.payment_status = 'unpaid' OR o.status IN ('pending', 'preparing', 'ready'))
             ) AS open_orders
             FROM dining_tables t
             WHERE t.restaurant_id = ?" . ($activeOnly ? ' AND t.is_active = 1' : '') . '
             ORDER BY t.sort_order, t.name',
            [$this->tenant->id()],
        );

        return array_map(DiningTable::fromRow(...), $rows);
    }

    public function find(int $id): ?DiningTable
    {
        $row = $this->db->selectOne('SELECT * FROM dining_tables WHERE id = ? AND restaurant_id = ?', [$id, $this->tenant->id()]);

        return $row === null ? null : DiningTable::fromRow($row);
    }

    public function findActive(int $id): ?DiningTable
    {
        $table = $this->find($id);

        return $table !== null && $table->isActive ? $table : null;
    }

    public function nameTaken(string $name, ?int $exceptId = null): bool
    {
        return $this->db->scalar(
            'SELECT 1 FROM dining_tables WHERE restaurant_id = ? AND name = ? AND id <> ?',
            [$this->tenant->id(), $name, $exceptId ?? 0],
        ) !== null;
    }

    /** @param array{name: string, seats: int, is_active: bool, sort_order: int} $data */
    public function create(array $data): int
    {
        return $this->db->insert(
            'INSERT INTO dining_tables (restaurant_id, name, seats, is_active, sort_order) VALUES (?, ?, ?, ?, ?)',
            [$this->tenant->id(), $data['name'], $data['seats'], $data['is_active'], $data['sort_order']],
        );
    }

    /** @param array{name: string, seats: int, is_active: bool, sort_order: int} $data */
    public function update(int $id, array $data): void
    {
        $this->db->execute(
            'UPDATE dining_tables SET name = ?, seats = ?, is_active = ?, sort_order = ? WHERE id = ? AND restaurant_id = ?',
            [$data['name'], $data['seats'], $data['is_active'], $data['sort_order'], $id, $this->tenant->id()],
        );
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM dining_tables WHERE id = ? AND restaurant_id = ?', [$id, $this->tenant->id()]);
    }

    public function openOrders(int $id): int
    {
        return (int) $this->db->scalar(
            "SELECT COUNT(*) FROM orders WHERE restaurant_id = ? AND dining_table_id = ? AND status <> 'cancelled' AND (payment_status = 'unpaid' OR status IN ('pending', 'preparing', 'ready'))",
            [$this->tenant->id(), $id],
        );
    }

    public function nextSortOrder(): int
    {
        return (int) $this->db->scalar('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM dining_tables WHERE restaurant_id = ?', [$this->tenant->id()]);
    }
}
