<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Repositories;

use App\Core\Database\Connection;
use App\Modules\Catalog\Domain\Category;
use App\Modules\Tenancy\TenantContext;

final class CategoryRepository
{
    public function __construct(private Connection $db, private TenantContext $tenant)
    {
    }

    /** @return list<Category> all categories with their item counts (one grouped query). */
    public function all(): array
    {
        $rows = $this->db->select(
            'SELECT c.*, COUNT(m.id) AS items_count
             FROM categories c LEFT JOIN menu_items m ON m.category_id = c.id AND m.restaurant_id = c.restaurant_id
             WHERE c.restaurant_id = ?
             GROUP BY c.id
             ORDER BY c.sort_order, c.name',
            [$this->tenant->id()],
        );

        return array_map(Category::fromRow(...), $rows);
    }

    /** @return list<Category> */
    public function active(): array
    {
        $rows = $this->db->select(
            'SELECT * FROM categories WHERE restaurant_id = ? AND is_active = 1 ORDER BY sort_order, name',
            [$this->tenant->id()],
        );

        return array_map(Category::fromRow(...), $rows);
    }

    public function find(int $id): ?Category
    {
        $row = $this->db->selectOne('SELECT * FROM categories WHERE id = ? AND restaurant_id = ?', [$id, $this->tenant->id()]);

        return $row === null ? null : Category::fromRow($row);
    }

    public function nameTaken(string $name, ?int $exceptId = null): bool
    {
        return $this->db->scalar(
            'SELECT 1 FROM categories WHERE restaurant_id = ? AND name = ? AND id <> ?',
            [$this->tenant->id(), $name, $exceptId ?? 0],
        ) !== null;
    }

    /** @param array{name: string, sort_order: int, is_active: bool} $data */
    public function create(array $data): int
    {
        return $this->db->insert(
            'INSERT INTO categories (restaurant_id, name, sort_order, is_active) VALUES (?, ?, ?, ?)',
            [$this->tenant->id(), $data['name'], $data['sort_order'], $data['is_active']],
        );
    }

    /** @param array{name: string, sort_order: int, is_active: bool, station_id: ?int} $data */
    public function update(int $id, array $data): void
    {
        $this->db->execute(
            'UPDATE categories SET name = ?, sort_order = ?, is_active = ?, station_id = ? WHERE id = ? AND restaurant_id = ?',
            [$data['name'], $data['sort_order'], $data['is_active'], $data['station_id'], $id, $this->tenant->id()],
        );
    }

    public function hasItems(int $id): bool
    {
        return $this->db->scalar('SELECT 1 FROM menu_items WHERE category_id = ? AND restaurant_id = ? LIMIT 1', [$id, $this->tenant->id()]) !== null;
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM categories WHERE id = ? AND restaurant_id = ?', [$id, $this->tenant->id()]);
    }

    public function nextSortOrder(): int
    {
        return (int) $this->db->scalar('SELECT COALESCE(MAX(sort_order), -1) + 1 FROM categories WHERE restaurant_id = ?', [$this->tenant->id()]);
    }
}
