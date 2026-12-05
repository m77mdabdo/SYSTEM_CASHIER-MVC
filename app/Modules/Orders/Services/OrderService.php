<?php

declare(strict_types=1);

namespace App\Modules\Orders\Services;

use App\Core\Database\Connection;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Support\Clock;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Catalog\Repositories\MenuItemRepository;
use App\Modules\Orders\Domain\Order;
use App\Modules\Orders\Domain\OrderStatus;
use App\Modules\Orders\Domain\OrderType;
use App\Modules\Orders\Domain\PaymentMethod;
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
        private MenuItemRepository $menu,
        private DiningTableRepository $tables,
        private RestaurantRepository $restaurants,
        private TenantContext $tenant,
        private PriceCalculator $calculator,
        private OrderNumberGenerator $numbers,
        private AuditLogger $audit,
        private Clock $clock,
    ) {
    }

    /** The order a request with this idempotency key already placed, if any. */
    public function alreadyPlaced(string $idempotencyKey): ?Order
    {
        return $this->orders->findByIdempotencyKey($idempotencyKey);
    }

    /**
     * @param array{
     *     idempotency_key: string,
     *     type: string,
     *     dining_table_id?: ?int,
     *     payment_method: string,
     *     paid_minor?: ?int,
     *     note?: ?string,
     *     shift_id?: ?int,
     *     items: list<array{id: int, qty: int, note?: ?string}>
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
        $method = PaymentMethod::from($command['payment_method']);
        $restaurant = $this->tenant->restaurant();

        try {
            $order = $this->placeInTransaction($cashier, $command, $type, $method, $restaurant);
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
    private function placeInTransaction(User $cashier, array $command, OrderType $type, PaymentMethod $method, Restaurant $restaurant): Order
    {
        return $this->db->transaction(function () use ($cashier, $command, $type, $method, $restaurant): Order {
            $lines = $this->priceLines($command['items']);
            $totals = $this->calculator->calculate($lines, $restaurant->taxRateBps, $restaurant->pricesIncludeTax);

            $tableId = $this->resolveTable($type, $command['dining_table_id'] ?? null);
            [$paid, $change] = $this->settle($method, $totals->total, $command['paid_minor'] ?? null);

            $now = $this->clock->now();
            $businessDate = $restaurant->businessDate($now);

            $id = $this->orders->insert([
                'business_date' => $businessDate,
                'number' => $this->numbers->next($restaurant->id, $businessDate),
                'type' => $type->value,
                'dining_table_id' => $tableId,
                'payment_method' => $method->value,
                'subtotal_minor' => $totals->subtotal,
                'tax_minor' => $totals->tax,
                'total_minor' => $totals->total,
                'paid_minor' => $paid,
                'change_minor' => $change,
                'tax_rate_bps' => $totals->taxRateBps,
                'note' => $command['note'] ?? null,
                'idempotency_key' => $command['idempotency_key'],
                'cashier_id' => $cashier->id,
                'shift_id' => $command['shift_id'] ?? null,
                'placed_at' => $now->format('Y-m-d H:i:s'),
            ], $lines);

            $this->restaurants->bumpKitchenVersion($restaurant->id);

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

    public function cancel(int $id, User $by, string $reason): Order
    {
        return $this->db->transaction(function () use ($id, $by, $reason): Order {
            $order = $this->orders->find($id, true) ?? throw new NotFoundException();
            $cancelled = $this->transition($order, OrderStatus::Cancelled, $by->id, $reason);

            $this->audit->log('order.cancelled', 'order', $order->id, [
                'number' => $order->displayNumber(),
                'date' => $order->businessDate,
                'total' => $order->totalMinor,
                'reason' => $reason,
            ]);

            return $cancelled;
        });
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

    /**
     * Merge duplicate lines, load prices from the database and build snapshots.
     *
     * @param list<array{id: int, qty: int, note?: ?string}> $requested
     * @return list<array{menu_item_id: int, name: string, unit_price_minor: int, quantity: int, line_total_minor: int, note: ?string}>
     */
    private function priceLines(array $requested): array
    {
        $merged = [];
        foreach ($requested as $line) {
            $note = isset($line['note']) && $line['note'] !== '' ? (string) $line['note'] : null;
            $key = $line['id'] . '|' . $note;
            $merged[$key] = ['id' => $line['id'], 'qty' => ($merged[$key]['qty'] ?? 0) + $line['qty'], 'note' => $note];
        }

        $items = $this->menu->findSellable(array_values(array_unique(array_column($merged, 'id'))));

        $lines = [];
        foreach ($merged as $line) {
            $item = $items[$line['id']] ?? throw new DomainException('orders.item_unavailable', [], 'items');
            if ($line['qty'] > 999) {
                throw new DomainException('orders.quantity_too_large', [], 'items');
            }
            $lines[] = [
                'menu_item_id' => $item->id,
                'name' => $item->name,
                'unit_price_minor' => $item->priceMinor,
                'quantity' => $line['qty'],
                'line_total_minor' => $item->priceMinor * $line['qty'],
                'note' => $line['note'],
            ];
        }

        return $lines;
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

    /** @return array{0: int, 1: int} [paid, change] */
    private function settle(PaymentMethod $method, int $total, ?int $tendered): array
    {
        if (! $method->allowsChange()) {
            return [$total, 0];
        }

        $tendered ??= $total;
        if ($tendered < $total) {
            throw new DomainException('orders.insufficient_cash', [], 'paid');
        }
        if ($tendered - $total > 100_000) {
            // More than 1,000 change on one order is almost certainly a typo.
            throw new DomainException('orders.cash_too_high', [], 'paid');
        }

        return [$tendered, $tendered - $total];
    }
}
