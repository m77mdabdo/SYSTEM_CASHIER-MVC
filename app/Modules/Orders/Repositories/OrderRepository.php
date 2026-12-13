<?php

declare(strict_types=1);

namespace App\Modules\Orders\Repositories;

use App\Core\Database\Connection;
use App\Core\Support\Paginator;
use App\Modules\Orders\Domain\Order;
use App\Modules\Orders\Domain\OrderStatus;
use App\Modules\Tenancy\TenantContext;

final class OrderRepository implements OrderRepositoryInterface
{
    private const SELECT = 'SELECT o.*, t.name AS table_name, u.name AS cashier_name
        FROM orders o
        LEFT JOIN dining_tables t ON t.id = o.dining_table_id
        LEFT JOIN users u ON u.id = o.cashier_id';

    public function __construct(private Connection $db, private TenantContext $tenant)
    {
    }

    public function findByIdempotencyKey(string $key): ?Order
    {
        $row = $this->db->selectOne(self::SELECT . ' WHERE o.restaurant_id = ? AND o.idempotency_key = ?', [$this->tenant->id(), $key]);

        return $row === null ? null : $this->hydrate([$row])[0];
    }

    public function find(int $id, bool $lockForUpdate = false): ?Order
    {
        if ($lockForUpdate) {
            // Lock only the order row; joins are not needed for a status change.
            $this->db->scalar('SELECT id FROM orders WHERE id = ? AND restaurant_id = ? FOR UPDATE', [$id, $this->tenant->id()]);
        }
        $row = $this->db->selectOne(self::SELECT . ' WHERE o.id = ? AND o.restaurant_id = ?', [$id, $this->tenant->id()]);

        return $row === null ? null : $this->hydrate([$row])[0];
    }

    public function insert(array $order, array $items): int
    {
        $columns = [
            'restaurant_id' => $this->tenant->id(),
            'status' => OrderStatus::Pending->value,
            'payment_status' => $order['payment_status'] ?? 'paid',
        ];
        foreach ([
            'business_date', 'number', 'type', 'dining_table_id', 'payment_method', 'items_total_minor', 'subtotal_minor',
            'tax_minor', 'total_minor', 'paid_minor', 'change_minor', 'cash_minor', 'card_minor', 'tax_rate_bps', 'note',
            'customer_name', 'customer_id', 'guests', 'idempotency_key', 'cashier_id', 'shift_id', 'placed_at', 'paid_at', 'paid_by',
            'discount_type', 'discount_value', 'discount_minor', 'discount_reason',
        ] as $column) {
            $columns[$column] = $order[$column] ?? null;
        }
        foreach (['items_total_minor', 'paid_minor', 'change_minor', 'cash_minor', 'card_minor', 'discount_minor'] as $amount) {
            $columns[$amount] ??= 0;
        }
        $orderId = $this->db->insert(
            'INSERT INTO orders (' . implode(', ', array_keys($columns)) . ') VALUES (' . Connection::placeholders(count($columns)) . ')',
            array_values($columns),
        );

        $this->addLines($orderId, $items, 1);

        return $orderId;
    }

    public function addLines(int $orderId, array $items, int $round): void
    {
        // One multi-row INSERT for all lines.
        $values = [];
        $bindings = [];
        foreach ($items as $item) {
            $values[] = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
            array_push(
                $bindings, $this->tenant->id(), $orderId, $item['menu_item_id'], $item['name'], $item['unit_price_minor'], $item['quantity'],
                $item['line_total_minor'], $item['note'],
                ($item['modifiers'] ?? []) === [] ? null : json_encode($item['modifiers'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                $item['station_id'] ?? null,
                $round,
            );
        }
        $this->db->execute(
            'INSERT INTO order_items (restaurant_id, order_id, menu_item_id, name, unit_price_minor, quantity, line_total_minor, note, modifiers, station_id, round) VALUES '
            . implode(', ', $values),
            $bindings,
        );
    }

    public function voidLine(int $orderId, int $lineId, int $by, string $reason, string $at): bool
    {
        return $this->db->execute(
            'UPDATE order_items SET voided_at = ?, voided_by = ?, void_reason = ?
             WHERE id = ? AND order_id = ? AND restaurant_id = ? AND voided_at IS NULL',
            [$at, $by, $reason, $lineId, $orderId, $this->tenant->id()],
        ) === 1;
    }

    public function updateIfVersion(int $id, int $version, array $columns): bool
    {
        $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = ?", array_keys($columns)));

        return $this->db->execute(
            "UPDATE orders SET {$sets}, version = version + 1 WHERE id = ? AND restaurant_id = ? AND version = ?",
            [...array_values($columns), $id, $this->tenant->id(), $version],
        ) === 1;
    }

    public function unpaid(): array
    {
        $rows = $this->db->select(
            self::SELECT . " WHERE o.restaurant_id = ? AND o.payment_status = 'unpaid' AND o.status <> 'cancelled'
             ORDER BY o.placed_at, o.id LIMIT 300",
            [$this->tenant->id()],
        );

        return $this->hydrate($rows);
    }

    public function updateStatus(int $id, OrderStatus $status, string $at, ?int $cancelledBy = null, ?string $reason = null): void
    {
        $column = $status->timestampColumn();
        $this->db->execute(
            "UPDATE orders SET status = ?, {$column} = ?, cancelled_by = COALESCE(?, cancelled_by), cancel_reason = COALESCE(?, cancel_reason)
             WHERE id = ? AND restaurant_id = ?",
            [$status->value, $at, $cancelledBy, $reason, $id, $this->tenant->id()],
        );
    }

    public function paginate(array $filters, int $page, int $perPage = 25): Paginator
    {
        $where = ['o.restaurant_id = ?'];
        $bindings = [$this->tenant->id()];
        if (! empty($filters['date'])) {
            $where[] = 'o.business_date = ?';
            $bindings[] = $filters['date'];
        }
        if (! empty($filters['status'])) {
            $where[] = 'o.status = ?';
            $bindings[] = $filters['status'];
        }
        if (! empty($filters['number'])) {
            $where[] = 'o.number = ?';
            $bindings[] = $filters['number'];
        }
        $clause = implode(' AND ', $where);

        $total = (int) $this->db->scalar("SELECT COUNT(*) FROM orders o WHERE {$clause}", $bindings);
        // Within one business day the daily number follows placement order and is indexed
        // (restaurant_id, business_date, number), which avoids a filesort.
        $order = ! empty($filters['date']) ? 'o.number DESC' : 'o.placed_at DESC, o.id DESC';
        $rows = $this->db->select(
            self::SELECT . " WHERE {$clause} ORDER BY {$order} LIMIT ? OFFSET ?",
            [...$bindings, $perPage, Paginator::offset($page, $perPage)],
        );

        return new Paginator($this->hydrate($rows), $total, $page, $perPage);
    }

    public function active(): array
    {
        $rows = $this->db->select(
            self::SELECT . " WHERE o.restaurant_id = ? AND o.status IN ('pending', 'preparing', 'ready')
             ORDER BY o.placed_at, o.id LIMIT 200",
            [$this->tenant->id()],
        );

        return $this->hydrate($rows);
    }

    /**
     * Attach items to orders with ONE query for the whole page (no N+1).
     *
     * @param list<array<string, mixed>> $rows
     * @return list<Order>
     */
    private function hydrate(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $byOrder = [];
        foreach ($this->db->select(
            'SELECT * FROM order_items WHERE restaurant_id = ? AND order_id IN (' . Connection::placeholders(count($ids)) . ') ORDER BY id',
            [$this->tenant->id(), ...$ids],
        ) as $item) {
            $byOrder[(int) $item['order_id']][] = $item;
        }

        return array_map(static fn (array $r): Order => Order::fromRow($r, $byOrder[(int) $r['id']] ?? []), $rows);
    }
}
