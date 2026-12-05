<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain;

final class Modifier
{
    public function __construct(
        public readonly int $id,
        public readonly int $groupId,
        public readonly string $name,
        public readonly int $priceMinor,
        public readonly bool $isAvailable,
        public readonly int $sortOrder,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['modifier_group_id'],
            (string) $row['name'],
            (int) $row['price_minor'],
            (bool) $row['is_available'],
            (int) $row['sort_order'],
        );
    }
}
