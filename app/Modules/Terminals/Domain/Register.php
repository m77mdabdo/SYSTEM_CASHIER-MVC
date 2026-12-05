<?php

declare(strict_types=1);

namespace App\Modules\Terminals\Domain;

/** A cash drawer. Shifts and cash payments are counted per register. */
final class Register
{
    public function __construct(
        public readonly int $id,
        public readonly int $restaurantId,
        public readonly string $name,
        public readonly bool $isActive,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self((int) $row['id'], (int) $row['restaurant_id'], (string) $row['name'], (bool) $row['is_active']);
    }
}
