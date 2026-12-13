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

    public function insert(int $orderId, ?int $shiftId, int $cashMinor, int $cardMinor, string $reason, int $by, string $at): int
    {
        return $this->db->insert(
            'INSERT INTO refunds (restaurant_id, order_id, shift_id, cash_minor, card_minor, total_minor, reason, refunded_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$this->tenant->id(), $orderId, $shiftId, $cashMinor, $cardMinor, $cashMinor + $cardMinor, $reason, $by, $at],
        );
    }

    /** @return array{cash_minor: int, card_minor: int, total_minor: int, shift_id: ?int, refunded_by: ?string, created_at: string}|null */
    public function forOrder(int $orderId): ?array
    {
        $row = $this->db->selectOne(
            'SELECT r.cash_minor, r.card_minor, r.total_minor, r.shift_id, u.name AS refunded_by, r.created_at
             FROM refunds r LEFT JOIN users u ON u.id = r.refunded_by
             WHERE r.order_id = ? AND r.restaurant_id = ?',
            [$orderId, $this->tenant->id()],
        );

        return $row === null ? null : [
            'cash_minor' => (int) $row['cash_minor'],
            'card_minor' => (int) $row['card_minor'],
            'total_minor' => (int) $row['total_minor'],
            'shift_id' => $row['shift_id'] !== null ? (int) $row['shift_id'] : null,
            'refunded_by' => $row['refunded_by'] !== null ? (string) $row['refunded_by'] : null,
            'created_at' => (string) $row['created_at'],
        ];
    }
}
