<?php

declare(strict_types=1);

namespace App\Modules\Orders\Services;

use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Support\Clock;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Orders\Domain\Order;
use App\Modules\Orders\Domain\OrderStatus;
use App\Modules\Orders\Repositories\RefundRepository;
use App\Modules\Shifts\Repositories\ShiftRepository;
use App\Modules\Users\Domain\User;

/**
 * Money back for a paid order, whole or by line and quantity.
 *
 * A line's refund is its share of what the customer paid: the line total
 * scaled by total ÷ items total, so a discount and VAT apply to it as they
 * did on the invoice. The refund that empties the order takes whatever is
 * left, so the refunds of an order always add up to exactly its total.
 * Cash comes from the drawer of the refunding shift and must be there.
 * Call inside a transaction with the order row locked.
 */
final class RefundService
{
    public function __construct(
        private RefundRepository $refunds,
        private ShiftRepository $shifts,
        private StockService $stock,
        private Clock $clock,
    ) {
    }

    /**
     * @param array<int, int> $quantities order item id => quantity to refund
     * @param ?string $method "cash" or "card" first; the rest goes to the other tender. Null: as paid.
     * @return array{id: int, full: bool, total: int}
     */
    public function refundLines(Order $order, array $quantities, ?string $method, string $reason, User $by, ?int $shiftId): array
    {
        $this->assertRefundable($order);
        $remaining = [];
        foreach ($order->liveItems() as $item) {
            $remaining[$item['id']] = $item;
        }

        $lines = [];
        $amount = 0;
        foreach ($quantities as $itemId => $qty) {
            if ($qty <= 0) {
                continue;
            }
            $item = $remaining[$itemId] ?? throw new DomainException('orders.refund_unknown_line', [], 'lines');
            if ($qty > $item['quantity'] - $item['refunded_qty']) {
                throw new DomainException('orders.refund_too_many', ['name' => $item['name']], 'lines');
            }
            $share = $this->share($order, $item['line_total_minor'], $qty, $item['quantity']);
            $lines[] = ['order_item_id' => $item['id'], 'quantity' => $qty, 'amount_minor' => $share, 'menu_item_id' => $item['menu_item_id']];
            $amount += $share;
        }
        if ($lines === []) {
            throw new DomainException('orders.refund_nothing', [], 'lines');
        }

        // Emptying the order? Then this refund is the rest of the money.
        $left = 0;
        foreach ($remaining as $id => $item) {
            $left += $item['quantity'] - $item['refunded_qty'] - ($quantities[$id] ?? 0);
        }
        $full = $left === 0;
        if ($full) {
            $amount = $order->totalMinor - $order->refundedMinor;
        }
        $amount = min($amount, $order->totalMinor - $order->refundedMinor);

        [$cash, $card] = $this->split($order, $amount, $method);
        $tax = $full
            ? $order->taxMinor - $order->refundedTaxMinor
            : ($order->totalMinor > 0 ? intdiv($amount * $order->taxMinor * 2 + $order->totalMinor, $order->totalMinor * 2) : 0);

        return $this->record($order, $cash, $card, $tax, $full, $lines, $reason, $by, $shiftId);
    }

    /**
     * Everything not refunded yet, back the way it was paid.
     *
     * @return array{id: int, full: bool, total: int}
     */
    public function refundRemaining(Order $order, string $reason, User $by, ?int $shiftId): array
    {
        $this->assertRefundable($order);
        $lines = [];
        $shares = 0;
        foreach ($order->liveItems() as $item) {
            $qty = $item['quantity'] - $item['refunded_qty'];
            if ($qty > 0) {
                $share = $this->share($order, $item['line_total_minor'], $qty, $item['quantity']);
                $lines[] = ['order_item_id' => $item['id'], 'quantity' => $qty, 'amount_minor' => $share, 'menu_item_id' => $item['menu_item_id']];
                $shares += $share;
            }
        }
        $cash = $order->cashMinor - $order->refundedCashMinor;
        $card = $order->cardMinor - $order->refundedCardMinor;

        return $this->record($order, $cash, $card, $order->taxMinor - $order->refundedTaxMinor, true, $lines, $reason, $by, $shiftId);
    }

    /** The order's own shift, if the refunding device has none and that shift is still open. */
    public function fallbackShift(Order $order, ?int $shiftId): ?int
    {
        if ($shiftId !== null) {
            return $shiftId;
        }
        $shift = $order->shiftId !== null ? $this->shifts->find($order->shiftId) : null;

        return $shift?->isOpen() === true ? $shift->id : null;
    }

    private function assertRefundable(Order $order): void
    {
        if (! $order->isPaid || $order->status === OrderStatus::Cancelled || $order->refundedMinor >= $order->totalMinor) {
            throw new DomainException('orders.refund_not_possible');
        }
    }

    /** What the customer paid for $qty of a line: its total scaled by the order's total ÷ items total, rounded half up. */
    private function share(Order $order, int $lineTotal, int $qty, int $lineQty): int
    {
        $itemsTotal = $order->itemsTotalMinor > 0 ? $order->itemsTotalMinor : $order->totalMinor;
        if ($itemsTotal <= 0 || $lineQty <= 0) {
            return 0;
        }
        // Float keeps large menus from overflowing; amounts stay far below 2^53.
        return (int) round($lineTotal * $qty * $order->totalMinor / ($lineQty * $itemsTotal));
    }

    /** @return array{0: int, 1: int} cash, card within what each tender has left */
    private function split(Order $order, int $amount, ?string $method): array
    {
        $cashLeft = $order->cashMinor - $order->refundedCashMinor;
        $cardLeft = $order->cardMinor - $order->refundedCardMinor;
        $method ??= $cashLeft > 0 ? 'cash' : 'card';
        if ($method === 'cash') {
            $cash = min($amount, $cashLeft);
            $card = min($amount - $cash, $cardLeft);
        } else {
            $card = min($amount, $cardLeft);
            $cash = min($amount - $card, $cashLeft);
        }
        if ($cash + $card !== $amount) {
            throw new DomainException('orders.refund_exceeds_paid');
        }

        return [$cash, $card];
    }

    /**
     * @param list<array{order_item_id: int, quantity: int, amount_minor: int, menu_item_id: ?int}> $lines
     * @return array{id: int, full: bool, total: int}
     */
    private function record(Order $order, int $cash, int $card, int $tax, bool $full, array $lines, string $reason, User $by, ?int $shiftId): array
    {
        $shiftId = $this->fallbackShift($order, $shiftId);
        if ($shiftId !== null && $cash > 0) {
            $this->assertDrawerCovers($shiftId, $cash);
        }
        $now = $this->clock->now()->format('Y-m-d H:i:s');
        $id = $this->refunds->insert(
            $order->id,
            $shiftId,
            ['cash' => $cash, 'card' => $card, 'tax' => max(0, $tax), 'full' => $full],
            array_map(static fn (array $l): array => ['order_item_id' => $l['order_item_id'], 'quantity' => $l['quantity'], 'amount_minor' => $l['amount_minor']], $lines),
            $reason,
            $by->id,
            $now,
        );

        // Nothing was cooked yet, so the ingredients go back on the shelf.
        if ($order->status === OrderStatus::Pending) {
            $full
                ? $this->stock->returnOrder($order->id, $by->id)
                : $this->stock->returnLines($order->id, array_map(static fn (array $l): array => ['order_item_id' => $l['order_item_id'], 'quantity' => $l['quantity']], $lines), $by->id);
        }

        return ['id' => $id, 'full' => $full, 'total' => $cash + $card];
    }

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
}
