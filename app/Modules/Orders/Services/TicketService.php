<?php

declare(strict_types=1);

namespace App\Modules\Orders\Services;

use App\Core\Database\Connection;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Support\Clock;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Auth\Services\ApprovalService;
use App\Modules\Orders\Domain\Order;
use App\Modules\Orders\Domain\OrderStatus;
use App\Modules\Orders\Repositories\OrderRepositoryInterface;
use App\Modules\Tenancy\Repositories\RestaurantRepository;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Users\Domain\Permission;
use App\Modules\Users\Domain\User;

/**
 * An open ticket between "sent to the kitchen" and "paid": add rounds, void
 * lines, discount, settle. Every change carries the version the client saw;
 * if another device changed the ticket meanwhile the request gets a 409.
 */
final class TicketService
{
    public const MAX_DISCOUNT_PERCENT_BPS = 10000;

    public function __construct(
        private OrderRepositoryInterface $orders,
        private LinePricer $pricer,
        private PaymentSettler $settler,
        private ApprovalService $approvals,
        private RestaurantRepository $restaurants,
        private TenantContext $tenant,
        private AuditLogger $audit,
        private Connection $db,
        private Clock $clock,
        private StockService $stock,
    ) {
    }

    /** @param list<array{id: int, qty: int, note?: ?string, modifiers?: list<int>}> $items */
    public function addItems(int $orderId, int $version, array $items): Order
    {
        return $this->change($orderId, $version, function (Order $order) use ($items): array {
            $lines = $this->pricer->price($items);
            $this->orders->addLines($order->id, $lines, $order->nextRound());
            $added = array_sum(array_column($lines, 'line_total_minor'));

            // New food for a table that was already served or waiting: the kitchen starts again.
            $columns = $this->totals($order, $this->liveItemsTotal($order) + $added);
            if ($order->status !== OrderStatus::Pending) {
                $columns['status'] = OrderStatus::Pending->value;
            }

            return $columns;
        });
    }

    /** @param array{user_id?: mixed, pin?: mixed}|null $approval */
    public function voidLine(int $orderId, int $version, int $lineId, string $reason, User $by, ?array $approval): Order
    {
        $approver = $this->approvals->authorize($by, Permission::ORDERS_CANCEL, $approval);

        return $this->change($orderId, $version, function (Order $order) use ($lineId, $reason, $approver, $by): array {
            $line = null;
            foreach ($order->items as $item) {
                if ($item['id'] === $lineId && ! $item['voided']) {
                    $line = $item;
                }
            }
            if ($line === null) {
                throw new NotFoundException();
            }
            if (count($order->liveItems()) === 1) {
                throw new DomainException('orders.void_last_line');
            }
            $this->orders->voidLine($order->id, $lineId, $approver->id, $reason, $this->now());
            $this->audit->log('order.line_voided', 'order', $order->id, [
                'number' => $order->displayNumber(), 'item' => $line['name'], 'quantity' => $line['quantity'],
                'amount' => $line['line_total_minor'], 'reason' => $reason, 'by' => $by->id, 'approved_by' => $approver->id,
            ]);

            return $this->totals($order, $this->liveItemsTotal($order) - $line['line_total_minor']);
        });
    }

    /**
     * @param 'amount'|'percent'|null                  $type  null removes the discount
     * @param int                                      $value minor units, or basis points for a percent
     * @param array{user_id?: mixed, pin?: mixed}|null $approval
     */
    public function discount(int $orderId, int $version, ?string $type, int $value, ?string $reason, User $by, ?array $approval): Order
    {
        if ($type === 'percent' && ($value < 1 || $value > self::MAX_DISCOUNT_PERCENT_BPS)) {
            throw new DomainException('orders.discount_invalid', [], 'value');
        }
        if ($type === 'amount' && $value < 1) {
            throw new DomainException('orders.discount_invalid', [], 'value');
        }
        $approver = $type === null ? $by : $this->approvals->authorize($by, Permission::ORDERS_DISCOUNT, $approval);

        return $this->change($orderId, $version, function (Order $order) use ($type, $value, $reason, $approver, $by): array {
            if ($type === 'amount' && $value > $this->liveItemsTotal($order)) {
                throw new DomainException('orders.discount_too_large', [], 'value');
            }
            $columns = $this->totals($order, $this->liveItemsTotal($order), $type, $type === null ? null : $value);
            $columns['discount_type'] = $type;
            $columns['discount_value'] = $type === null ? null : $value;
            $columns['discount_reason'] = $type === null ? null : $reason;
            $this->audit->log($type === null ? 'order.discount_removed' : 'order.discounted', 'order', $order->id, [
                'number' => $order->displayNumber(), 'type' => $type, 'value' => $value,
                'amount' => $columns['discount_minor'], 'reason' => $reason, 'by' => $by->id, 'approved_by' => $approver->id,
            ]);

            return $columns;
        });
    }

    /** @param list<array{method: string, amount_minor: ?int}> $tenders */
    public function pay(int $orderId, int $version, array $tenders, User $by, ?int $shiftId): Order
    {
        return $this->db->transaction(function () use ($orderId, $version, $tenders, $by, $shiftId): Order {
            $order = $this->change($orderId, $version, function (Order $order) use ($tenders, $by, $shiftId): array {
                return $this->settler->settle($order->totalMinor, $tenders) + [
                    'payment_status' => 'paid',
                    'paid_at' => $this->now(),
                    'paid_by' => $by->id,
                    'shift_id' => $shiftId,
                ];
            }, bumpKitchen: false);
            $this->stock->consumeOrder($order->id, $by->id);

            return $order;
        });
    }

    /**
     * Load, check, apply and save in one transaction with the version guard.
     *
     * @param callable(Order): array<string, scalar|null> $apply
     */
    private function change(int $orderId, int $version, callable $apply, bool $bumpKitchen = true): Order
    {
        return $this->db->transaction(function () use ($orderId, $version, $apply, $bumpKitchen): Order {
            $order = $this->orders->find($orderId, true) ?? throw new NotFoundException();
            if (! $order->isEditable()) {
                throw new DomainException($order->isPaid ? 'orders.already_paid' : 'orders.invalid_transition');
            }
            if ($order->version !== $version) {
                throw new ConflictException();
            }
            if (! $this->orders->updateIfVersion($order->id, $version, $apply($order))) {
                throw new ConflictException();
            }
            if ($bumpKitchen) {
                $this->restaurants->bumpKitchenVersion($this->tenant->id());
            }

            return $this->orders->find($order->id) ?? throw new NotFoundException();
        });
    }

    /** @return array<string, int> */
    private function totals(Order $order, int $itemsTotal, ?string $type = 'keep', ?int $value = null): array
    {
        if ($type === 'keep') {
            $type = $order->discountType;
            $value = $order->discountValue;
        }
        $priced = $this->pricer->totals($itemsTotal, $type, $value, $this->tenant->restaurant());

        return [
            'items_total_minor' => $priced['items_total'],
            'discount_minor' => $priced['discount'],
            'subtotal_minor' => $priced['totals']->subtotal,
            'tax_minor' => $priced['totals']->tax,
            'total_minor' => $priced['totals']->total,
        ];
    }

    private function liveItemsTotal(Order $order): int
    {
        return array_sum(array_column($order->liveItems(), 'line_total_minor'));
    }

    private function now(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
