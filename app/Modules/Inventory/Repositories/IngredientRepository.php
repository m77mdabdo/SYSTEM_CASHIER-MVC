<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Repositories;

use App\Core\Database\Connection;
use App\Modules\Inventory\Domain\Ingredient;
use App\Modules\Tenancy\TenantContext;

final class IngredientRepository
{
    private const COLUMNS = 'id, name, unit, stock_milli, low_milli, cost_minor, is_active';

    public function __construct(private Connection $db, private TenantContext $tenant)
    {
    }

    /** @return list<Ingredient> */
    public function all(bool $activeOnly = false): array
    {
        $rows = $this->db->select(
            'SELECT ' . self::COLUMNS . ' FROM ingredients WHERE restaurant_id = ?' . ($activeOnly ? ' AND is_active = 1' : '') . ' ORDER BY is_active DESC, name',
            [$this->tenant->id()],
        );

        return array_map(Ingredient::fromRow(...), $rows);
    }

    /** @return list<Ingredient> */
    public function low(int $limit = 8): array
    {
        $rows = $this->db->select(
            'SELECT ' . self::COLUMNS . ' FROM ingredients
             WHERE restaurant_id = ? AND is_active = 1 AND low_milli > 0 AND stock_milli <= low_milli
             ORDER BY stock_milli / low_milli, name LIMIT ' . max(1, $limit),
            [$this->tenant->id()],
        );

        return array_map(Ingredient::fromRow(...), $rows);
    }

    public function find(int $id, bool $lockForUpdate = false): ?Ingredient
    {
        $row = $this->db->selectOne(
            'SELECT ' . self::COLUMNS . ' FROM ingredients WHERE id = ? AND restaurant_id = ?' . ($lockForUpdate ? ' FOR UPDATE' : ''),
            [$id, $this->tenant->id()],
        );

        return $row === null ? null : Ingredient::fromRow($row);
    }

    public function nameTaken(string $name, ?int $exceptId = null): bool
    {
        return $this->db->scalar(
            'SELECT 1 FROM ingredients WHERE restaurant_id = ? AND name = ? AND id <> ?',
            [$this->tenant->id(), $name, $exceptId ?? 0],
        ) !== null;
    }

    /** @param array{name: string, unit: string, low_milli: int, cost_minor: int} $data */
    public function create(array $data): int
    {
        return $this->db->insert(
            'INSERT INTO ingredients (restaurant_id, name, unit, low_milli, cost_minor) VALUES (?, ?, ?, ?, ?)',
            [$this->tenant->id(), $data['name'], $data['unit'], $data['low_milli'], $data['cost_minor']],
        );
    }

    /** @param array{name: string, low_milli: int, cost_minor: int, is_active: bool} $data */
    public function update(int $id, array $data): void
    {
        $this->db->execute(
            'UPDATE ingredients SET name = ?, low_milli = ?, cost_minor = ?, is_active = ? WHERE id = ? AND restaurant_id = ?',
            [$data['name'], $data['low_milli'], $data['cost_minor'], (int) $data['is_active'], $id, $this->tenant->id()],
        );
    }

    public function hasMovements(int $id): bool
    {
        return $this->db->scalar('SELECT 1 FROM stock_movements WHERE ingredient_id = ? AND restaurant_id = ? LIMIT 1', [$id, $this->tenant->id()]) !== null;
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM ingredients WHERE id = ? AND restaurant_id = ?', [$id, $this->tenant->id()]);
    }

    /** Applies a change and records it; returns the new level. Call inside a transaction. */
    public function move(int $id, string $type, int $deltaMilli, ?int $orderId, ?string $note, ?int $userId, string $at): int
    {
        $this->db->execute(
            'UPDATE ingredients SET stock_milli = stock_milli + ? WHERE id = ? AND restaurant_id = ?',
            [$deltaMilli, $id, $this->tenant->id()],
        );
        $balance = (int) $this->db->scalar('SELECT stock_milli FROM ingredients WHERE id = ? AND restaurant_id = ?', [$id, $this->tenant->id()]);
        $this->db->insert(
            'INSERT INTO stock_movements (restaurant_id, ingredient_id, type, qty_milli, balance_milli, order_id, note, user_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$this->tenant->id(), $id, $type, $deltaMilli, $balance, $orderId, $note, $userId, $at],
        );

        return $balance;
    }

    /** @return list<array{type: string, qty_milli: int, balance_milli: int, order_id: ?int, order_number: ?string, note: ?string, user: ?string, created_at: string}> */
    public function movements(int $ingredientId, int $limit = 100): array
    {
        $rows = $this->db->select(
            "SELECT m.type, m.qty_milli, m.balance_milli, m.order_id, o.number, o.business_date, m.note, u.name AS user, m.created_at
             FROM stock_movements m
             LEFT JOIN orders o ON o.id = m.order_id
             LEFT JOIN users u ON u.id = m.user_id
             WHERE m.ingredient_id = ? AND m.restaurant_id = ?
             ORDER BY m.id DESC LIMIT " . max(1, $limit),
            [$ingredientId, $this->tenant->id()],
        );

        return array_map(static fn (array $r): array => [
            'type' => (string) $r['type'],
            'qty_milli' => (int) $r['qty_milli'],
            'balance_milli' => (int) $r['balance_milli'],
            'order_id' => $r['order_id'] !== null ? (int) $r['order_id'] : null,
            'order_number' => $r['number'] !== null ? (string) $r['number'] : null,
            'note' => $r['note'] !== null ? (string) $r['note'] : null,
            'user' => $r['user'] !== null ? (string) $r['user'] : null,
            'created_at' => (string) $r['created_at'],
        ], $rows);
    }

    /** @return list<array{ingredient_id: int, name: string, unit: string, qty_milli: int}> */
    public function recipe(int $menuItemId): array
    {
        $rows = $this->db->select(
            'SELECT r.ingredient_id, i.name, i.unit, r.qty_milli FROM recipe_lines r
             JOIN ingredients i ON i.id = r.ingredient_id
             WHERE r.menu_item_id = ? AND r.restaurant_id = ? ORDER BY i.name',
            [$menuItemId, $this->tenant->id()],
        );

        return array_map(static fn (array $r): array => [
            'ingredient_id' => (int) $r['ingredient_id'],
            'name' => (string) $r['name'],
            'unit' => (string) $r['unit'],
            'qty_milli' => (int) $r['qty_milli'],
        ], $rows);
    }

    public function setRecipeLine(int $menuItemId, int $ingredientId, int $qtyMilli): void
    {
        $this->db->execute(
            'INSERT INTO recipe_lines (menu_item_id, ingredient_id, restaurant_id, qty_milli) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE qty_milli = VALUES(qty_milli)',
            [$menuItemId, $ingredientId, $this->tenant->id(), $qtyMilli],
        );
    }

    public function removeRecipeLine(int $menuItemId, int $ingredientId): void
    {
        $this->db->execute(
            'DELETE FROM recipe_lines WHERE menu_item_id = ? AND ingredient_id = ? AND restaurant_id = ?',
            [$menuItemId, $ingredientId, $this->tenant->id()],
        );
    }

    /**
     * Ingredient use of an order's live (not voided) lines, summed per ingredient.
     *
     * @return array<int, int> ingredient id => milli units
     */
    public function usageForOrder(int $orderId): array
    {
        $rows = $this->db->select(
            'SELECT r.ingredient_id, SUM(r.qty_milli * oi.quantity) AS used
             FROM order_items oi
             JOIN recipe_lines r ON r.menu_item_id = oi.menu_item_id AND r.restaurant_id = oi.restaurant_id
             WHERE oi.order_id = ? AND oi.restaurant_id = ? AND oi.voided_at IS NULL
             GROUP BY r.ingredient_id ORDER BY r.ingredient_id',
            [$orderId, $this->tenant->id()],
        );
        $usage = [];
        foreach ($rows as $row) {
            $usage[(int) $row['ingredient_id']] = (int) $row['used'];
        }

        return $usage;
    }

    /**
     * Ingredient use of some quantity of given order lines.
     *
     * @param list<array{order_item_id: int, quantity: int}> $lines
     * @return array<int, int> ingredient id => milli units
     */
    public function usageForLines(int $orderId, array $lines): array
    {
        $usage = [];
        foreach ($lines as $line) {
            $rows = $this->db->select(
                'SELECT r.ingredient_id, r.qty_milli FROM order_items oi
                 JOIN recipe_lines r ON r.menu_item_id = oi.menu_item_id AND r.restaurant_id = oi.restaurant_id
                 WHERE oi.id = ? AND oi.order_id = ? AND oi.restaurant_id = ?',
                [$line['order_item_id'], $orderId, $this->tenant->id()],
            );
            foreach ($rows as $row) {
                $usage[(int) $row['ingredient_id']] = ($usage[(int) $row['ingredient_id']] ?? 0) + (int) $row['qty_milli'] * $line['quantity'];
            }
        }
        ksort($usage);

        return $usage;
    }

    /** @return array<int, int> ingredient id => milli units this order took from stock (net) */
    public function takenByOrder(int $orderId): array
    {
        $rows = $this->db->select(
            'SELECT ingredient_id, -SUM(qty_milli) AS taken FROM stock_movements
             WHERE order_id = ? AND restaurant_id = ? AND type IN (\'sale\', \'return\')
             GROUP BY ingredient_id HAVING taken <> 0 ORDER BY ingredient_id',
            [$orderId, $this->tenant->id()],
        );
        $taken = [];
        foreach ($rows as $row) {
            $taken[(int) $row['ingredient_id']] = (int) $row['taken'];
        }

        return $taken;
    }
}
