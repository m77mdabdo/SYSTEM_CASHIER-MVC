<?php

declare(strict_types=1);

namespace App\Modules\Orders\Repositories;

use App\Core\Database\Connection;
use App\Modules\Tenancy\TenantContext;

final class RefundRepository
{
    public function __construct(private Connection $db, private TenantContext $tenant)
    {
    }

    /**
     * Records a refund, its lines, and the running totals on the order and its lines.
     *
     * @param array{cash: int, card: int, tax: int, full: bool} $money
     * @param list<array{order_item_id: int, quantity: int, amount_minor: int}> $lines
     */
    public function insert(int $orderId, ?int $shiftId, array $money, array $lines, string $reason, int $by, string $at): int
    {
        $total = $money['cash'] + $money['card'];
        $id = $this->db->insert(
            'INSERT INTO refunds (restaurant_id, order_id, shift_id, cash_minor, card_minor, total_minor, tax_minor, is_full, reason, refunded_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$this->tenant->id(), $orderId, $shiftId, $money['cash'], $money['card'], $total, $money['tax'], (int) $money['full'], $reason, $by, $at],
        );
        foreach ($lines as $line) {
            $this->db->insert(
                'INSERT INTO refund_lines (refund_id, order_item_id, quantity, amount_minor) VALUES (?, ?, ?, ?)',
                [$id, $line['order_item_id'], $line['quantity'], $line['amount_minor']],
            );
            $this->db->execute(
                'UPDATE order_items SET refunded_qty = refunded_qty + ? WHERE id = ? AND order_id = ? AND restaurant_id = ?',
                [$line['quantity'], $line['order_item_id'], $orderId, $this->tenant->id()],
            );
        }
        $this->db->execute(
            'UPDATE orders SET refunded_minor = refunded_minor + ?, refunded_tax_minor = refunded_tax_minor + ?,
                refunded_cash_minor = refunded_cash_minor + ?, refunded_card_minor = refunded_card_minor + ?
             WHERE id = ? AND restaurant_id = ?',
            [$total, $money['tax'], $money['cash'], $money['card'], $orderId, $this->tenant->id()],
        );

        return $id;
    }

    /** @return list<array{id: int, cash_minor: int, card_minor: int, total_minor: int, tax_minor: int, is_full: bool, reason: string, shift_id: ?int, refunded_by: ?string, created_at: string}> */
    public function forOrder(int $orderId): array
    {
        $rows = $this->db->select(
            'SELECT r.id, r.cash_minor, r.card_minor, r.total_minor, r.tax_minor, r.is_full, r.reason, r.shift_id, u.name AS refunded_by, r.created_at
             FROM refunds r LEFT JOIN users u ON u.id = r.refunded_by
             WHERE r.order_id = ? AND r.restaurant_id = ? ORDER BY r.id',
            [$orderId, $this->tenant->id()],
        );

        return array_map(self::row(...), $rows);
    }

    /** @return array{id: int, order_id: int, cash_minor: int, card_minor: int, total_minor: int, tax_minor: int, is_full: bool, reason: string, shift_id: ?int, refunded_by: ?string, created_at: string}|null */
    public function find(int $id): ?array
    {
        $row = $this->db->selectOne(
            'SELECT r.id, r.order_id, r.cash_minor, r.card_minor, r.total_minor, r.tax_minor, r.is_full, r.reason, r.shift_id, u.name AS refunded_by, r.created_at
             FROM refunds r LEFT JOIN users u ON u.id = r.refunded_by
             WHERE r.id = ? AND r.restaurant_id = ?',
            [$id, $this->tenant->id()],
        );

        return $row === null ? null : ['order_id' => (int) $row['order_id']] + self::row($row);
    }

    /** @return list<array{name: string, quantity: int, amount_minor: int}> */
    public function lines(int $refundId): array
    {
        $rows = $this->db->select(
            'SELECT i.name, l.quantity, l.amount_minor FROM refund_lines l
             JOIN refunds r ON r.id = l.refund_id
             JOIN order_items i ON i.id = l.order_item_id
             WHERE l.refund_id = ? AND r.restaurant_id = ? ORDER BY l.id',
            [$refundId, $this->tenant->id()],
        );

        return array_map(static fn (array $r): array => ['name' => (string) $r['name'], 'quantity' => (int) $r['quantity'], 'amount_minor' => (int) $r['amount_minor']], $rows);
    }

    /**
     * @param array<string, mixed> $r
     * @return array{id: int, cash_minor: int, card_minor: int, total_minor: int, tax_minor: int, is_full: bool, reason: string, shift_id: ?int, refunded_by: ?string, created_at: string}
     */
    private static function row(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'cash_minor' => (int) $r['cash_minor'],
            'card_minor' => (int) $r['card_minor'],
            'total_minor' => (int) $r['total_minor'],
            'tax_minor' => (int) $r['tax_minor'],
            'is_full' => (bool) $r['is_full'],
            'reason' => (string) $r['reason'],
            'shift_id' => $r['shift_id'] !== null ? (int) $r['shift_id'] : null,
            'refunded_by' => $r['refunded_by'] !== null ? (string) $r['refunded_by'] : null,
            'created_at' => (string) $r['created_at'],
        ];
    }
}
