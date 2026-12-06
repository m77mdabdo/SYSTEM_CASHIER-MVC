<?php

declare(strict_types=1);

namespace App\Modules\Orders\Repositories;

use App\Core\Support\Paginator;
use App\Modules\Orders\Domain\Order;
use App\Modules\Orders\Domain\OrderStatus;

interface OrderRepositoryInterface
{
    public function findByIdempotencyKey(string $key): ?Order;

    public function find(int $id, bool $lockForUpdate = false): ?Order;

    /**
     * @param array<string, mixed>                                                                                              $order
     * @param list<array{menu_item_id: int, name: string, unit_price_minor: int, quantity: int, line_total_minor: int, note: ?string, modifiers?: list<array{group: string, name: string, price_minor: int}>, station_id?: ?int}> $items
     */
    public function insert(array $order, array $items): int;

    public function updateStatus(int $id, OrderStatus $status, string $at, ?int $cancelledBy = null, ?string $reason = null): void;

    /**
     * @param array{date?: ?string, status?: ?string, number?: ?int} $filters
     * @return Paginator<Order>
     */
    public function paginate(array $filters, int $page, int $perPage = 25): Paginator;

    /** @return list<Order> open orders with their items, oldest first (kitchen display). */
    public function active(): array;

    /** @return list<Order> unpaid, not cancelled tickets (tables and pickups waiting to pay), oldest first. */
    public function unpaid(): array;

    /**
     * Append a round of lines to an order.
     *
     * @param list<array{menu_item_id: int, name: string, unit_price_minor: int, quantity: int, line_total_minor: int, note: ?string, modifiers?: list<array{group: string, name: string, price_minor: int}>, station_id?: ?int}> $items
     */
    public function addLines(int $orderId, array $items, int $round): void;

    public function voidLine(int $orderId, int $lineId, int $by, string $reason, string $at): bool;

    /**
     * Update columns only if the order is still at the expected version; bumps the version.
     *
     * @param array<string, scalar|null> $columns
     */
    public function updateIfVersion(int $id, int $version, array $columns): bool;
}
