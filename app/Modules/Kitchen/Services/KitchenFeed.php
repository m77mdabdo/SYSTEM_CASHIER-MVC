<?php

declare(strict_types=1);

namespace App\Modules\Kitchen\Services;

use App\Core\Support\Clock;
use App\Modules\Orders\Domain\Order;
use App\Modules\Orders\Repositories\OrderRepositoryInterface;
use App\Modules\Tenancy\Repositories\RestaurantRepository;
use App\Modules\Tenancy\TenantContext;

/**
 * Data for kitchen screens. The restaurant's kitchen_version changes in the
 * same transaction as any order change, so an unchanged version means the
 * screen is already up to date (HTTP 304) — see ADR-0004.
 */
final class KitchenFeed
{
    public function __construct(
        private OrderRepositoryInterface $orders,
        private RestaurantRepository $restaurants,
        private TenantContext $tenant,
        private Clock $clock,
    ) {
    }

    public function version(): int
    {
        return $this->restaurants->kitchenVersion($this->tenant->id());
    }

    public static function etag(int $version): string
    {
        return '"k' . $version . '"';
    }

    /** @return array{version: int, server_time: string, orders: list<array<string, mixed>>} */
    public function snapshot(int $version): array
    {
        return [
            'version' => $version,
            'server_time' => $this->clock->now()->format('Y-m-d\TH:i:s\Z'),
            'orders' => array_map(self::present(...), $this->orders->active()),
        ];
    }

    /** @return array<string, mixed> */
    public static function present(Order $order): array
    {
        return [
            'id' => $order->id,
            'number' => $order->displayNumber(),
            'status' => $order->status->value,
            'type' => $order->type->value,
            'table' => $order->tableName,
            'note' => $order->note,
            'placed_at' => str_replace(' ', 'T', $order->placedAt) . 'Z',
            'items' => array_map(static fn (array $i): array => [
                'name' => $i['name'],
                'qty' => $i['quantity'],
                'note' => $i['note'],
            ], $order->items),
        ];
    }
}
