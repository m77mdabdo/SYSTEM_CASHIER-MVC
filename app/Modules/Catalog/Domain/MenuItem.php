<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain;

final class MenuItem
{
    public function __construct(
        public readonly int $id,
        public readonly int $categoryId,
        public readonly string $sku,
        public readonly string $name,
        public readonly ?string $description,
        public readonly int $priceMinor,
        public readonly bool $isAvailable,
        public readonly int $sortOrder,
        public readonly ?string $categoryName = null,
        public readonly ?int $stationId = null,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['category_id'],
            (string) $row['sku'],
            (string) $row['name'],
            $row['description'] !== null ? (string) $row['description'] : null,
            (int) $row['price_minor'],
            (bool) $row['is_available'],
            (int) $row['sort_order'],
            isset($row['category_name']) ? (string) $row['category_name'] : null,
            isset($row['station_id']) ? (int) $row['station_id'] : null,
        );
    }
}
