<?php

declare(strict_types=1);

namespace App\Modules\Tables\Domain;

final class DiningTable
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly int $seats,
        public readonly bool $isActive,
        public readonly int $sortOrder,
        public readonly int $openOrders = 0,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (string) $row['name'],
            (int) $row['seats'],
            (bool) $row['is_active'],
            (int) $row['sort_order'],
            (int) ($row['open_orders'] ?? 0),
        );
    }
}
