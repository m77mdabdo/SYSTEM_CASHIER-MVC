<?php

declare(strict_types=1);

namespace App\Modules\Customers\Repositories;

use App\Core\Database\Connection;
use App\Core\Support\Paginator;
use App\Modules\Customers\Domain\Customer;
use App\Modules\Tenancy\TenantContext;

final class CustomerRepository
{
    // Visits and spend count paid orders that were not refunded.
    private const SELECT = "SELECT c.id, c.name, c.phone, c.notes, c.created_at,
            COUNT(o.id) AS visits, COALESCE(SUM(o.total_minor - o.refunded_minor), 0) AS spent, MAX(o.placed_at) AS last_visit
        FROM customers c
        LEFT JOIN orders o ON o.customer_id = c.id AND o.restaurant_id = c.restaurant_id
            AND o.payment_status = 'paid' AND o.status <> 'cancelled'";

    public function __construct(private Connection $db, private TenantContext $tenant)
    {
    }

    public function find(int $id): ?Customer
    {
        $row = $this->db->selectOne(self::SELECT . ' WHERE c.id = ? AND c.restaurant_id = ? GROUP BY c.id', [$id, $this->tenant->id()]);

        return $row === null ? null : Customer::fromRow($row);
    }

    public function findByPhone(string $phone): ?Customer
    {
        $row = $this->db->selectOne(self::SELECT . ' WHERE c.phone = ? AND c.restaurant_id = ? GROUP BY c.id', [$phone, $this->tenant->id()]);

        return $row === null ? null : Customer::fromRow($row);
    }

    public function create(string $phone, ?string $name, string $at): int
    {
        return $this->db->insert(
            'INSERT INTO customers (restaurant_id, name, phone, created_at) VALUES (?, ?, ?, ?)',
            [$this->tenant->id(), $name, $phone, $at],
        );
    }

    public function update(int $id, ?string $name, ?string $notes): void
    {
        $this->db->execute('UPDATE customers SET name = ?, notes = ? WHERE id = ? AND restaurant_id = ?', [$name, $notes, $id, $this->tenant->id()]);
    }

    public function setNameIfEmpty(int $id, string $name): void
    {
        $this->db->execute('UPDATE customers SET name = ? WHERE id = ? AND restaurant_id = ? AND (name IS NULL OR name = \'\')', [$name, $id, $this->tenant->id()]);
    }

    /** @return Paginator<Customer> */
    public function paginate(string $search, int $page, int $perPage = 25): Paginator
    {
        $where = 'c.restaurant_id = ?';
        $bindings = [$this->tenant->id()];
        if ($search !== '') {
            $where .= ' AND (c.name LIKE ? OR c.phone LIKE ?)';
            $like = '%' . addcslashes($search, '%_\\') . '%';
            array_push($bindings, $like, $like);
        }
        $total = (int) $this->db->scalar("SELECT COUNT(*) FROM customers c WHERE {$where}", $bindings);
        $rows = $this->db->select(
            self::SELECT . " WHERE {$where} GROUP BY c.id ORDER BY MAX(o.placed_at) IS NULL, MAX(o.placed_at) DESC, c.id DESC LIMIT ? OFFSET ?",
            [...$bindings, $perPage, ($page - 1) * $perPage],
        );

        return new Paginator(array_map(Customer::fromRow(...), $rows), $total, $page, $perPage);
    }

    /** @return list<array{id: int, number: string, placed_at: string, total_minor: int, status: string, is_paid: bool}> */
    public function orders(int $customerId, int $limit = 50): array
    {
        $rows = $this->db->select(
            'SELECT id, number, business_date, placed_at, total_minor, status, payment_status FROM orders
             WHERE customer_id = ? AND restaurant_id = ? ORDER BY placed_at DESC LIMIT ' . max(1, $limit),
            [$customerId, $this->tenant->id()],
        );

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'number' => str_pad((string) $r['number'], 3, '0', STR_PAD_LEFT),
            'placed_at' => (string) $r['placed_at'],
            'total_minor' => (int) $r['total_minor'],
            'status' => (string) $r['status'],
            'is_paid' => $r['payment_status'] === 'paid',
        ], $rows);
    }
}
