<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Core\Database\Connection;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Support\Clock;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Inventory\Domain\Quantity;
use App\Modules\Inventory\Repositories\IngredientRepository;

/**
 * Stock levels move with sales (when an order is paid), returns (a refund
 * before the kitchen started), deliveries, waste and counts. Sales never wait
 * for stock: a level may go below zero, which shows up as a shortage to fix.
 */
final class StockService
{
    public const MANUAL_TYPES = ['purchase', 'waste', 'count'];

    public function __construct(
        private IngredientRepository $ingredients,
        private Connection $db,
        private AuditLogger $audit,
        private Clock $clock,
    ) {
    }

    /** Takes the recipe of every live line of a paid order out of stock. */
    public function consumeOrder(int $orderId, ?int $userId): void
    {
        $at = $this->now();
        $this->db->transaction(function () use ($orderId, $userId, $at): void {
            foreach ($this->ingredients->usageForOrder($orderId) as $ingredientId => $used) {
                $this->ingredients->move($ingredientId, 'sale', -$used, $orderId, null, $userId, $at);
            }
        });
    }

    /** Puts back what an order took (refunded before anything was cooked). */
    public function returnOrder(int $orderId, ?int $userId): void
    {
        $at = $this->now();
        $this->db->transaction(function () use ($orderId, $userId, $at): void {
            foreach ($this->ingredients->takenByOrder($orderId) as $ingredientId => $taken) {
                $this->ingredients->move($ingredientId, 'return', $taken, $orderId, null, $userId, $at);
            }
        });
    }

    /**
     * Puts back what some lines of an order took (a partial refund before cooking).
     *
     * @param list<array{order_item_id: int, quantity: int}> $lines
     */
    public function returnLines(int $orderId, array $lines, ?int $userId): void
    {
        $at = $this->now();
        $this->db->transaction(function () use ($orderId, $lines, $userId, $at): void {
            foreach ($this->ingredients->usageForLines($orderId, $lines) as $ingredientId => $used) {
                $this->ingredients->move($ingredientId, 'return', $used, $orderId, null, $userId, $at);
            }
        });
    }

    /**
     * A delivery (purchase), waste, or a stock count (the counted level replaces the recorded one).
     *
     * @return int the new level
     */
    public function record(int $ingredientId, string $type, int $qtyMilli, ?string $note, int $userId): int
    {
        if (! in_array($type, self::MANUAL_TYPES, true)) {
            throw new DomainException('inventory.invalid_type', [], 'type');
        }
        if ($qtyMilli < 0 || $qtyMilli > Quantity::MAX_MILLI || ($qtyMilli === 0 && $type !== 'count')) {
            throw new DomainException('inventory.invalid_quantity', [], 'quantity');
        }

        return $this->db->transaction(function () use ($ingredientId, $type, $qtyMilli, $note, $userId): int {
            $ingredient = $this->ingredients->find($ingredientId, true) ?? throw new NotFoundException();
            $delta = match ($type) {
                'purchase' => $qtyMilli,
                'waste' => -$qtyMilli,
                default => $qtyMilli - $ingredient->stockMilli,
            };
            $balance = $this->ingredients->move($ingredient->id, $type, $delta, null, $note, $userId, $this->now());
            $this->audit->log('stock.' . $type, 'ingredient', $ingredient->id, [
                'name' => $ingredient->name,
                'change' => Quantity::format($delta) . ' ' . $ingredient->unit,
                'balance' => Quantity::format($balance) . ' ' . $ingredient->unit,
            ] + ($note !== null ? ['note' => $note] : []));

            return $balance;
        });
    }

    private function now(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
