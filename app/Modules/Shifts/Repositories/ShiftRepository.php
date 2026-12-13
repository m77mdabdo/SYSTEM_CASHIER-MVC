<?php

declare(strict_types=1);

namespace App\Modules\Shifts\Repositories;

use App\Core\Database\Connection;
use App\Modules\Shifts\Domain\CashMovement;
use App\Modules\Shifts\Domain\Shift;
use App\Modules\Shifts\Domain\ShiftTotals;
use App\Modules\Tenancy\TenantContext;

final class ShiftRepository
{
    private const SELECT = 'SELECT s.*, r.name AS register_name, o.name AS opened_by_name, c.name AS closed_by_name
        FROM shifts s
        JOIN registers r ON r.id = s.register_id
        JOIN users o ON o.id = s.opened_by
        LEFT JOIN users c ON c.id = s.closed_by';

    public function __construct(private Connection $db, private TenantContext $tenant)
    {
    }

    public function find(int $id): ?Shift
    {
        $row = $this->db->selectOne(self::SELECT . ' WHERE s.id = ? AND s.restaurant_id = ?', [$id, $this->tenant->id()]);

        return $row === null ? null : Shift::fromRow($row);
    }

    /** Row lock on the shift alone (not the joined users or register), inside a transaction. */
    public function lock(int $id): bool
    {
        return $this->db->scalar('SELECT id FROM shifts WHERE id = ? AND restaurant_id = ? FOR UPDATE', [$id, $this->tenant->id()]) !== null;
    }

    public function openOnRegister(int $registerId): ?Shift
    {
        $row = $this->db->selectOne(
            self::SELECT . ' WHERE s.open_register_id = ? AND s.restaurant_id = ?',
            [$registerId, $this->tenant->id()],
        );

        return $row === null ? null : Shift::fromRow($row);
    }

    /** @return list<Shift> newest first, between two business dates (inclusive) */
    public function between(string $from, string $to, int $limit = 200): array
    {
        $rows = $this->db->select(
            self::SELECT . ' WHERE s.restaurant_id = ? AND s.business_date BETWEEN ? AND ?
            ORDER BY s.opened_at DESC LIMIT ' . max(1, $limit),
            [$this->tenant->id(), $from, $to],
        );

        return array_map(Shift::fromRow(...), $rows);
    }

    /** Throws PDOException 23000 if the register already has an open shift. */
    public function open(int $registerId, string $businessDate, int $userId, string $at, int $floatMinor): int
    {
        return $this->db->insert(
            'INSERT INTO shifts (restaurant_id, register_id, open_register_id, business_date, opened_by, opened_at, opening_float_minor)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$this->tenant->id(), $registerId, $registerId, $businessDate, $userId, $at, $floatMinor],
        );
    }

    /** Returns false if the shift was already closed. */
    public function close(int $id, int $userId, string $at, int $expectedMinor, int $countedMinor, ?string $note): bool
    {
        return $this->db->execute(
            'UPDATE shifts SET open_register_id = NULL, closed_by = ?, closed_at = ?, expected_cash_minor = ?,
                counted_cash_minor = ?, close_note = ?
             WHERE id = ? AND restaurant_id = ? AND closed_at IS NULL',
            [$userId, $at, $expectedMinor, $countedMinor, $note, $id, $this->tenant->id()],
        ) === 1;
    }

    public function addMovement(int $shiftId, string $type, int $amountMinor, string $reason, int $userId, string $at): int
    {
        return $this->db->insert(
            'INSERT INTO cash_movements (restaurant_id, shift_id, type, amount_minor, reason, user_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$this->tenant->id(), $shiftId, $type, $amountMinor, $reason, $userId, $at],
        );
    }

    /** @return list<CashMovement> */
    public function movements(int $shiftId): array
    {
        $rows = $this->db->select(
            'SELECT m.*, u.name AS user_name FROM cash_movements m JOIN users u ON u.id = m.user_id
             WHERE m.shift_id = ? AND m.restaurant_id = ? ORDER BY m.created_at, m.id',
            [$shiftId, $this->tenant->id()],
        );

        return array_map(CashMovement::fromRow(...), $rows);
    }

    /**
     * Sales are counted from orders paid during the shift (split bills by the
     * part each tender paid); refunds come from the refunds table, in the shift that paid them.
     */
    public function totals(Shift $shift): ShiftTotals
    {
        $orders = $this->db->selectOne(
            "SELECT
                COUNT(*) AS orders,
                COALESCE(SUM(cash_minor), 0) AS cash_sales,
                COALESCE(SUM(card_minor), 0) AS card_sales,
                COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN tax_minor - refunded_tax_minor END), 0) AS tax
             FROM orders WHERE restaurant_id = ? AND shift_id = ? AND payment_status = 'paid'",
            [$this->tenant->id(), $shift->id],
        ) ?? [];
        $refunds = $this->db->selectOne(
            'SELECT COUNT(*) AS refunds, COALESCE(SUM(cash_minor), 0) AS cash, COALESCE(SUM(card_minor), 0) AS card
             FROM refunds WHERE restaurant_id = ? AND shift_id = ?',
            [$this->tenant->id(), $shift->id],
        ) ?? [];
        $cash = $this->db->selectOne(
            "SELECT COALESCE(SUM(CASE WHEN type = 'in' THEN amount_minor END), 0) AS cash_in,
                    COALESCE(SUM(CASE WHEN type = 'out' THEN amount_minor END), 0) AS cash_out
             FROM cash_movements WHERE restaurant_id = ? AND shift_id = ?",
            [$this->tenant->id(), $shift->id],
        ) ?? [];

        return new ShiftTotals(
            $shift->openingFloatMinor,
            (int) ($orders['orders'] ?? 0),
            (int) ($orders['cash_sales'] ?? 0),
            (int) ($orders['card_sales'] ?? 0),
            (int) ($refunds['refunds'] ?? 0),
            (int) ($refunds['cash'] ?? 0),
            (int) ($refunds['card'] ?? 0),
            (int) ($cash['cash_in'] ?? 0),
            (int) ($cash['cash_out'] ?? 0),
            (int) ($orders['tax'] ?? 0),
        );
    }
}
