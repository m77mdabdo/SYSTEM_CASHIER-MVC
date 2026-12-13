<?php

declare(strict_types=1);

namespace App\Modules\Reports\Repositories;

use App\Core\Database\Connection;
use App\Modules\Tenancy\TenantContext;

/**
 * Aggregate queries for reports. They run on the read replica when one is
 * configured and use the (restaurant_id, business_date, …) index.
 * Cancelled orders never count as sales.
 */
final class SalesReportRepository
{
    public function __construct(private Connection $db, private TenantContext $tenant)
    {
    }

    /**
     * @param string|null $placedUntilUtc only orders placed up to this moment (fair "same time yesterday" comparisons)
     * Partial refunds are taken off the order they belong to; fully refunded orders count as cancelled.
     *
     * @return array{orders: int, gross: int, tax: int, net: int, cancelled: int, cancelled_amount: int, cash: int, card: int, refunded: int}
     */
    public function summary(string $from, string $to, ?string $placedUntilUtc = null): array
    {
        $until = $placedUntilUtc !== null ? ' AND placed_at <= ?' : '';
        $bindings = [$this->tenant->id(), $from, $to];
        if ($placedUntilUtc !== null) {
            $bindings[] = $placedUntilUtc;
        }

        $row = $this->db->select(
            "SELECT
                SUM(status <> 'cancelled') AS orders,
                COALESCE(SUM(IF(status <> 'cancelled', total_minor - refunded_minor, 0)), 0) AS gross,
                COALESCE(SUM(IF(status <> 'cancelled', tax_minor - refunded_tax_minor, 0)), 0) AS tax,
                COALESCE(SUM(IF(status <> 'cancelled', subtotal_minor - (refunded_minor - refunded_tax_minor), 0)), 0) AS net,
                SUM(status = 'cancelled') AS cancelled,
                COALESCE(SUM(IF(status = 'cancelled', total_minor, 0)), 0) AS cancelled_amount,
                COALESCE(SUM(IF(status <> 'cancelled', cash_minor - refunded_cash_minor, 0)), 0) AS cash,
                COALESCE(SUM(IF(status <> 'cancelled', card_minor - refunded_card_minor, 0)), 0) AS card,
                COALESCE(SUM(IF(status <> 'cancelled', refunded_minor, 0)), 0) AS refunded
             FROM orders
             WHERE restaurant_id = ? AND business_date BETWEEN ? AND ? AND payment_status = 'paid'{$until}",
            $bindings,
            true,
        )[0] ?? [];

        return array_map('intval', array_merge(
            ['orders' => 0, 'gross' => 0, 'tax' => 0, 'net' => 0, 'cancelled' => 0, 'cancelled_amount' => 0, 'cash' => 0, 'card' => 0, 'refunded' => 0],
            array_filter($row, static fn ($v) => $v !== null),
        ));
    }

    /** @return array<string, array{orders: int, gross: int}> keyed by Y-m-d */
    public function byDay(string $from, string $to): array
    {
        $rows = $this->db->select(
            "SELECT business_date AS day, COUNT(*) AS orders, SUM(total_minor - refunded_minor) AS gross
             FROM orders
             WHERE restaurant_id = ? AND business_date BETWEEN ? AND ? AND status <> 'cancelled' AND payment_status = 'paid'
             GROUP BY business_date ORDER BY business_date",
            [$this->tenant->id(), $from, $to],
            true,
        );

        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['day']] = ['orders' => (int) $row['orders'], 'gross' => (int) $row['gross']];
        }

        return $out;
    }

    /**
     * @param string $utcOffset e.g. "+03:00" — numeric offsets need no time-zone tables in MySQL
     * @return array<int, array{orders: int, gross: int}> keyed by local hour 0–23
     */
    public function byHour(string $from, string $to, string $utcOffset): array
    {
        $rows = $this->db->select(
            "SELECT HOUR(CONVERT_TZ(placed_at, '+00:00', ?)) AS hour, COUNT(*) AS orders, SUM(total_minor - refunded_minor) AS gross
             FROM orders
             WHERE restaurant_id = ? AND business_date BETWEEN ? AND ? AND status <> 'cancelled' AND payment_status = 'paid'
             GROUP BY hour ORDER BY hour",
            [$utcOffset, $this->tenant->id(), $from, $to],
            true,
        );

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['hour']] = ['orders' => (int) $row['orders'], 'gross' => (int) $row['gross']];
        }

        return $out;
    }

    /** @return list<array{name: string, quantity: int, gross: int}> */
    public function topItems(string $from, string $to, int $limit = 10): array
    {
        $rows = $this->db->select(
            "SELECT i.name, SUM(i.quantity - i.refunded_qty) AS quantity, SUM(ROUND(i.line_total_minor * (i.quantity - i.refunded_qty) / i.quantity)) AS gross
             FROM order_items i
             JOIN orders o ON o.id = i.order_id
             WHERE o.restaurant_id = ? AND o.business_date BETWEEN ? AND ? AND o.status <> 'cancelled'
               AND o.payment_status = 'paid' AND i.voided_at IS NULL AND i.quantity > i.refunded_qty
             GROUP BY i.name
             ORDER BY quantity DESC, gross DESC
             LIMIT ?",
            [$this->tenant->id(), $from, $to, $limit],
            true,
        );

        return array_map(static fn (array $r): array => ['name' => (string) $r['name'], 'quantity' => (int) $r['quantity'], 'gross' => (int) $r['gross']], $rows);
    }

    /** @return list<array{name: string, orders: int, gross: int}> */
    public function byCashier(string $from, string $to): array
    {
        $rows = $this->db->select(
            "SELECT COALESCE(u.name, '—') AS name, COUNT(*) AS orders, SUM(o.total_minor - o.refunded_minor) AS gross
             FROM orders o LEFT JOIN users u ON u.id = o.cashier_id
             WHERE o.restaurant_id = ? AND o.business_date BETWEEN ? AND ? AND o.status <> 'cancelled' AND o.payment_status = 'paid'
             GROUP BY o.cashier_id, u.name ORDER BY gross DESC",
            [$this->tenant->id(), $from, $to],
            true,
        );

        return array_map(static fn (array $r): array => ['name' => (string) $r['name'], 'orders' => (int) $r['orders'], 'gross' => (int) $r['gross']], $rows);
    }

    /**
     * Order rows for CSV export, streamed in chunks by id (keyset pagination).
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public function exportRows(string $from, string $to, int $chunk = 1000): \Generator
    {
        $lastId = 0;
        do {
            $rows = $this->db->select(
                'SELECT o.id, o.business_date, o.number, o.placed_at, o.type, o.payment_method, o.status,
                        o.subtotal_minor, o.tax_minor, o.total_minor, t.name AS table_name, u.name AS cashier_name, o.cancel_reason
                 FROM orders o
                 LEFT JOIN dining_tables t ON t.id = o.dining_table_id
                 LEFT JOIN users u ON u.id = o.cashier_id
                 WHERE o.restaurant_id = ? AND o.business_date BETWEEN ? AND ? AND o.id > ?
                 ORDER BY o.id LIMIT ?',
                [$this->tenant->id(), $from, $to, $lastId, $chunk],
                true,
            );
            foreach ($rows as $row) {
                $lastId = (int) $row['id'];
                yield $row;
            }
        } while (count($rows) === $chunk);
    }
}
