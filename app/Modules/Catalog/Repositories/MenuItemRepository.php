<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Repositories;

use App\Core\Database\Connection;
use App\Core\Support\Paginator;
use App\Modules\Catalog\Domain\MenuItem;
use App\Modules\Tenancy\TenantContext;

final class MenuItemRepository
{
    private const SELECT = 'SELECT m.*, c.name AS category_name, c.station_id FROM menu_items m JOIN categories c ON c.id = m.category_id';

    public function __construct(private Connection $db, private TenantContext $tenant)
    {
    }

    /** @return Paginator<MenuItem> */
    public function paginate(?int $categoryId, ?string $search, int $page, int $perPage = 25): Paginator
    {
        $where = ['m.restaurant_id = ?'];
        $bindings = [$this->tenant->id()];
        if ($categoryId !== null) {
            $where[] = 'm.category_id = ?';
            $bindings[] = $categoryId;
        }
        if ($search !== null && $search !== '') {
            $where[] = '(m.name LIKE ? OR m.sku LIKE ?)';
            $like = '%' . addcslashes($search, '%_\\') . '%';
            array_push($bindings, $like, $like);
        }
        $clause = implode(' AND ', $where);

        $total = (int) $this->db->scalar("SELECT COUNT(*) FROM menu_items m WHERE {$clause}", $bindings);
        $rows = $this->db->select(
            self::SELECT . " WHERE {$clause} ORDER BY c.sort_order, m.sort_order, m.name LIMIT ? OFFSET ?",
            [...$bindings, $perPage, Paginator::offset($page, $perPage)],
        );

        return new Paginator(array_map(MenuItem::fromRow(...), $rows), $total, $page, $perPage);
    }

    /** @return list<MenuItem> everything the POS needs in one query (available items of active categories). */
    public function forPos(): array
    {
        $rows = $this->db->select(
            self::SELECT . ' WHERE m.restaurant_id = ? AND m.is_available = 1 AND c.is_active = 1
             ORDER BY c.sort_order, m.sort_order, m.name',
            [$this->tenant->id()],
        );

        return array_map(MenuItem::fromRow(...), $rows);
    }

    /**
     * Sellable items by id — the only source of prices for an order.
     * Locks the rows so a concurrent price edit cannot interleave with the sale.
     *
     * @param list<int> $ids
     * @return array<int, MenuItem>
     */
    public function findSellable(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->db->select(
            self::SELECT . ' WHERE m.restaurant_id = ? AND m.id IN (' . Connection::placeholders(count($ids)) . ')
             AND m.is_available = 1 AND c.is_active = 1 FOR UPDATE',
            [$this->tenant->id(), ...$ids],
        );

        $items = [];
        foreach ($rows as $row) {
            $items[(int) $row['id']] = MenuItem::fromRow($row);
        }

        return $items;
    }

    public function find(int $id): ?MenuItem
    {
        $row = $this->db->selectOne(self::SELECT . ' WHERE m.id = ? AND m.restaurant_id = ?', [$id, $this->tenant->id()]);

        return $row === null ? null : MenuItem::fromRow($row);
    }

    public function skuTaken(string $sku, ?int $exceptId = null): bool
    {
        return $this->db->scalar(
            'SELECT 1 FROM menu_items WHERE restaurant_id = ? AND sku = ? AND id <> ?',
            [$this->tenant->id(), $sku, $exceptId ?? 0],
        ) !== null;
    }

    /** @param array{category_id: int, sku: string, name: string, description: ?string, price_minor: int, is_available: bool, sort_order: int} $data */
    public function create(array $data): int
    {
        return $this->db->insert(
            'INSERT INTO menu_items (restaurant_id, category_id, sku, name, description, price_minor, is_available, sort_order)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$this->tenant->id(), $data['category_id'], $data['sku'], $data['name'], $data['description'], $data['price_minor'], $data['is_available'], $data['sort_order']],
        );
    }

    /** @param array{category_id: int, sku: string, name: string, description: ?string, price_minor: int, is_available: bool, sort_order: int} $data */
    public function update(int $id, array $data): void
    {
        $this->db->execute(
            'UPDATE menu_items SET category_id = ?, sku = ?, name = ?, description = ?, price_minor = ?, is_available = ?, sort_order = ?
             WHERE id = ? AND restaurant_id = ?',
            [$data['category_id'], $data['sku'], $data['name'], $data['description'], $data['price_minor'], $data['is_available'], $data['sort_order'], $id, $this->tenant->id()],
        );
    }

    public function setAvailability(int $id, bool $available): void
    {
        $this->db->execute('UPDATE menu_items SET is_available = ? WHERE id = ? AND restaurant_id = ?', [$available, $id, $this->tenant->id()]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM menu_items WHERE id = ? AND restaurant_id = ?', [$id, $this->tenant->id()]);
    }
}
