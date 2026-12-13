<?php

declare(strict_types=1);

namespace App\Modules\Orders\Services;

use App\Core\Database\Connection;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Support\Clock;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Orders\Domain\Order;
use App\Modules\Orders\Domain\OrderStatus;
use App\Modules\Orders\Domain\OrderType;
use App\Modules\Orders\Repositories\OrderRepositoryInterface;
use App\Modules\Orders\Repositories\RefundRepository;
use App\Modules\Shifts\Repositories\ShiftRepository;
use App\Modules\Tables\Repositories\DiningTableRepository;
use App\Modules\Tenancy\Domain\Restaurant;
use App\Modules\Tenancy\Repositories\RestaurantRepository;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Users\Domain\User;

/**
 * Order lifecycle: placing (the POS critical path), status moves and cancellation.
 * See docs/04-flows.md §3 and §5.
 */
final class OrderService
{
    public function __construct(
        private Connection $db,
        private OrderRepositoryInterface $orders,
        private DiningTableRepository $tables,
        private RestaurantRepository $restaurants,
        private TenantContext $tenant,
        private LinePricer $pricer,
        private PaymentSettler $settler,
        private OrderNumberGenerator $numbers,
        private AuditLogger $audit,
        private Clock $clock,
        private RefundRepository $refunds,
        private ShiftRepository $shifts,
        private StockService $stock,
        private CustomerService $customers,
    ) {
    }

    /** The order a request with this idempotency key already placed, if any. */
    public function alreadyPlaced(string $idempotencyKey): ?Order
    {
        return $this->orders->findByIdempotencyKey($idempotencyKey);
    }

    /**
     * Place an order. With tenders it is paid now (counter sale); without, it
     * goes to the kitchen as an open ticket and is paid later (table service).
     *
     * @param array{
     *     idempotency_key: string,
     *     type: string,
     *     dining_table_id?: ?int,
     *     note?: ?string,
     *     customer_name?: ?string,
     *     customer_phone?: ?string,
     *     guests?: ?int,
     *     shift_id?: ?int,
     *     payments?: ?list<array{method: string, amount_minor: ?int}>,
     *     items: list<array{id: int, qty: int, note?: ?string, modifiers?: list<int>}>
     * } $command
     * @return array{order: Order, created: bool}
     */
    public function place(User $cashier, array $command): array
    {
        // A retried request (double tap, network timeout) returns the order already placed.
        $existing = $this->orders->findByIdempotencyKey($command['idempotency_key']);
        if ($existing !== null) {
            return ['order' => $existing, 'created' => false];
        }

        $type = OrderType::from($command['type']);
        $restaurant = $this->tenant->restaurant();

        try {
            $order = $this->placeInTransaction($cashier, $command, $type, $restaurant);
        } catch (\PDOException $e) {
            // Two identical requests raced past the check above: the unique key let one win.
            $winner = $e->getCode() === '23000' ? $this->orders->findByIdempotencyKey($command['idempotency_key']) : null;
            if ($winner === null) {
                throw $e;
            }

            return ['order' => $winner, 'created' => false];
        }

        return ['order' => $order, 'created' => true];
    }

    /** @param array<string, mixed> $command */
    private function placeInTransaction(User $cashier, array $command, OrderType $type, Restaurant $restaurant): Order
    {
        return $this->db->transaction(function () use ($cashier, $command, $type, $restaurant): Order {
            $lines = $this->pricer->price($command['items']);
            $priced = $this->pricer->totals(array_sum(array_column($lines, 'line_total_minor')), null, null, $restaurant);
            $totals = $priced['totals'];
            $tableId = $this->resolveTable($type, $command['dining_table_id'] ?? null);

            $now = $this->clock->now();
            $at = $now->format('Y-m-d H:i:s');
            $businessDate = $restaurant->businessDate($now);
            $payment = isset($command['payments']) ? $this->settler->settle($totals->total, $command['payments']) : null;
            $customer = ! empty($command['customer_phone']) ? $this->customers->resolve((string) $command['customer_phone'], $command['customer_name'] ?? null) : null;

            $id = $this->orders->insert([
                'business_date' => $businessDate,
                'number' => $this->numbers->next($restaurant->id, $businessDate),
                'type' => $type->value,
                'dining_table_id' => $tableId,
                'payment_status' => $payment !== null ? 'paid' : 'unpaid',
                'items_total_minor' => $priced['items_total'],
                'subtotal_minor' => $totals->subtotal,
                'tax_minor' => $totals->tax,
                'total_minor' => $totals->total,
                'tax_rate_bps' => $totals->taxRateBps,
                'note' => $command['note'] ?? null,
                'customer_name' => $customer->name ?? ($command['customer_name'] ?? null),
                'customer_id' => $customer?->id,
                'guests' => $command['guests'] ?? null,
                'idempotency_key' => $command['idempotency_key'],
                'cashier_id' => $cashier->id,
                'placed_at' => $at,
            ] + ($payment === null ? [] : $payment + [
                'shift_id' => $command['shift_id'] ?? null,
                'paid_at' => $at,
                'paid_by' => $cashier->id,
            ]), $lines);

            $this->restaurants->bumpKitchenVersion($restaurant->id);
            if ($payment !== null) {
                $this->stock->consumeOrder($id, $cashier->id);
            }

            return $this->orders->find($id) ?? throw new \LogicException('Order vanished after insert.');
        });
    }

    /** Move an order one step forward (kitchen: start → ready, counter: hand over). */
    public function advance(int $id, ?OrderStatus $expected = null): Order
    {
        return $this->db->transaction(function () use ($id, $expected): Order {
            $order = $this->orders->find($id, true) ?? throw new NotFoundException();
            if ($expected !== null && $order->status !== $expected) {
                // Someone else already moved it (two kitchen screens): report, do not double-advance.
                throw new DomainException('orders.already_moved');
            }
            $next = $order->status->next() ?? throw new DomainException('orders.invalid_transition');

            return $this->transition($order, $next);
        });
    }

    /**
     * Cancel an order. A paid order is refunded in full: the money goes back the
     * way it came (cash from a drawer, the card part to the card), and the refund
     * belongs to the shift that pays it out, not the shift that took the sale.
     *
     * @param ?int $refundShiftId the open shift on the refunding device's register;
     *                            null falls back to the order's own shift while it is still open
     */
    public function cancel(int $id, User $by, string $reason, ?int $refundShiftId = null): Order
    {
        return $this->db->transaction(function () use ($id, $by, $reason, $refundShiftId): Order {
            $order = $this->orders->find($id, true) ?? throw new NotFoundException();
            $now = $this->clock->now()->format('Y-m-d H:i:s');
            $refund = null;

            if ($order->isPaid && $order->status->canTransitionTo(OrderStatus::Cancelled)) {
                $shiftId = $refundShiftId ?? $this->stillOpen($order->shiftId);
                if ($shiftId !== null && $order->cashMinor > 0) {
                    $this->assertDrawerCovers($shiftId, $order->cashMinor);
                }
                $refund = $this->refunds->insert($order->id, $shiftId, $order->cashMinor, $order->cardMinor, $reason, $by->id, $now);
                // Nothing was cooked yet, so the ingredients go back on the shelf.
                if ($order->status === OrderStatus::Pending) {
                    $this->stock->returnOrder($order->id, $by->id);
                }
            }
            $cancelled = $this->transition($order, OrderStatus::Cancelled, $by->id, $reason);

            $this->audit->log($refund !== null ? 'order.refunded' : 'order.cancelled', 'order', $order->id, [
                'number' => $order->displayNumber(),
                'date' => $order->businessDate,
                'total' => $order->totalMinor,
                'reason' => $reason,
            ] + ($refund !== null ? ['refund' => $refund, 'cash' => $order->cashMinor, 'card' => $order->cardMinor] : []));

            return $cancelled;
        });
    }

    private function stillOpen(?int $shiftId): ?int
    {
        $shift = $shiftId !== null ? $this->shifts->find($shiftId) : null;

        return $shift?->isOpen() === true ? $shift->id : null;
    }

    /** Cash refunds come out of the drawer, so it must hold that much. */
    private function assertDrawerCovers(int $shiftId, int $cashMinor): void
    {
        $this->shifts->lock($shiftId);
        $shift = $this->shifts->find($shiftId) ?? throw new NotFoundException();
        if (! $shift->isOpen()) {
            throw new DomainException('shifts.already_closed');
        }
        if ($cashMinor > $this->shifts->totals($shift)->expectedCash()) {
            throw new DomainException('shifts.not_enough_cash');
        }
    }

    private function transition(Order $order, OrderStatus $next, ?int $by = null, ?string $reason = null): Order
    {
        if (! $order->status->canTransitionTo($next)) {
            throw new DomainException('orders.invalid_transition');
        }

        $this->orders->updateStatus($order->id, $next, $this->clock->now()->format('Y-m-d H:i:s'), $by, $reason);
        $this->restaurants->bumpKitchenVersion($this->tenant->id());

        return $this->orders->find($order->id) ?? throw new NotFoundException();
    }

    private function resolveTable(OrderType $type, ?int $tableId): ?int
    {
        if (! $type->needsTable()) {
            return null;
        }
        if ($tableId === null || $this->tables->findActive($tableId) === null) {
            throw new DomainException('orders.table_required', [], 'dining_table_id');
        }

        return $tableId;
    }
}
