<?php

declare(strict_types=1);

namespace App\Modules\Orders\Services;

use App\Core\Database\Connection;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Support\Clock;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Auth\Services\ApprovalService;
use App\Modules\Users\Domain\Permission;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Orders\Domain\Order;
use App\Modules\Orders\Domain\OrderStatus;
use App\Modules\Orders\Domain\OrderType;
use App\Modules\Orders\Repositories\OrderRepositoryInterface;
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
        private RefundService $refunder,
        private StockService $stock,
        private CustomerService $customers,
        private ApprovalService $approvals,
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
     *     sold_at?: ?string,
     *     discount?: ?array<string, mixed>,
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
            $itemsTotal = array_sum(array_column($lines, 'line_total_minor'));
            $discount = $this->counterDiscount($cashier, $command['discount'] ?? null, $itemsTotal, isset($command['payments']));
            $priced = $this->pricer->totals($itemsTotal, $discount['type'] ?? null, $discount['value'] ?? null, $restaurant);
            $totals = $priced['totals'];
            $tableId = $this->resolveTable($type, $command['dining_table_id'] ?? null);

            // A sale made offline keeps the time it was rung up (checked by the controller).
            $now = isset($command['sold_at']) ? new \DateTimeImmutable((string) $command['sold_at'], new \DateTimeZone('UTC')) : $this->clock->now();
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
                'discount_type' => $discount['type'] ?? null,
                'discount_value' => $discount['value'] ?? null,
                'discount_minor' => $priced['discount'],
                'discount_reason' => $discount['reason'] ?? null,
                'guests' => $command['guests'] ?? null,
                'idempotency_key' => $command['idempotency_key'],
                'cashier_id' => $cashier->id,
                'placed_at' => $at,
            ] + ($payment === null ? [] : $payment + [
                'shift_id' => $command['shift_id'] ?? null,
                'paid_at' => $at,
                'paid_by' => $cashier->id,
            ]), $lines);

            if ($discount !== null) {
                $this->audit->log('order.discounted', 'order', $id, [
                    'type' => $discount['type'], 'value' => $discount['value'], 'amount' => $priced['discount'],
                    'reason' => $discount['reason'], 'by' => $cashier->id, 'approved_by' => $discount['approved_by'],
                ]);
            }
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
            if (! $order->status->canTransitionTo(OrderStatus::Cancelled)) {
                throw new DomainException('orders.invalid_transition');
            }
            $refund = $order->isPaid ? $this->refunder->refundRemaining($order, $reason, $by, $refundShiftId) : null;
            $cancelled = $this->transition($order, OrderStatus::Cancelled, $by->id, $reason);

            $this->audit->log($refund !== null ? 'order.refunded' : 'order.cancelled', 'order', $order->id, [
                'number' => $order->displayNumber(),
                'date' => $order->businessDate,
                'total' => $order->totalMinor,
                'reason' => $reason,
            ] + ($refund !== null ? ['refund' => $refund['id'], 'amount' => $refund['total']] : []));

            return $cancelled;
        });
    }

    /**
     * Refund some lines (and quantities) of a paid order. When nothing is left
     * the order is cancelled, like a full refund.
     *
     * @param array<int, int> $quantities order item id => quantity
     * @return array{order: Order, refund_id: int}
     */
    public function refundItems(int $id, array $quantities, ?string $method, User $by, string $reason, ?int $refundShiftId = null): array
    {
        return $this->db->transaction(function () use ($id, $quantities, $method, $by, $reason, $refundShiftId): array {
            $order = $this->orders->find($id, true) ?? throw new NotFoundException();
            $refund = $this->refunder->refundLines($order, $quantities, $method, $reason, $by, $refundShiftId);
            if ($refund['full']) {
                $this->transition($order, OrderStatus::Cancelled, $by->id, $reason);
            }
            $this->audit->log('order.refunded_items', 'order', $order->id, [
                'number' => $order->displayNumber(),
                'date' => $order->businessDate,
                'refund' => $refund['id'],
                'amount' => $refund['total'],
                'reason' => $reason,
            ]);

            return ['order' => $this->orders->find($order->id) ?? throw new NotFoundException(), 'refund_id' => $refund['id']];
        });
    }

    /**
     * A discount sent with a counter sale (one request, so it also works for
     * sales queued offline). Same rules as on a ticket: the permission, or a
     * manager's PIN approval, checked here on the server.
     *
     * @param array<string, mixed>|null $discount {type, value, reason?, approval?}
     * @return array{type: string, value: int, reason: ?string, approved_by: int}|null
     */
    private function counterDiscount(User $cashier, ?array $discount, int $itemsTotal, bool $paying): ?array
    {
        if ($discount === null || empty($discount['type'])) {
            return null;
        }
        if (! $paying) {
            throw new DomainException('orders.discount_invalid', [], 'discount');
        }
        $type = (string) $discount['type'];
        $value = (int) ($discount['value'] ?? 0);
        if (! in_array($type, ['percent', 'amount'], true) || $value < 1
            || ($type === 'percent' && $value > TicketService::MAX_DISCOUNT_PERCENT_BPS)) {
            throw new DomainException('orders.discount_invalid', [], 'discount');
        }
        if ($type === 'amount' && $value > $itemsTotal) {
            throw new DomainException('orders.discount_too_large', [], 'discount');
        }
        $approval = isset($discount['approval']) && is_array($discount['approval']) ? $discount['approval'] : null;
        $approver = $this->approvals->authorize($cashier, Permission::ORDERS_DISCOUNT, $approval);

        return ['type' => $type, 'value' => $value, 'reason' => isset($discount['reason']) ? (string) $discount['reason'] : null, 'approved_by' => $approver->id];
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
