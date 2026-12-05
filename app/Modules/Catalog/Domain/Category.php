<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain;

final class Category
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly int $sortOrder,
        public readonly bool $isActive,
        public readonly int $itemsCount = 0,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (string) $row['name'],
            (int) $row['sort_order'],
            (bool) $row['is_active'],
            (int) ($row['items_count'] ?? 0),
        );
    }
}
