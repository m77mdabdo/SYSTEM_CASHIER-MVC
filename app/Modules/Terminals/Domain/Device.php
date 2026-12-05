<?php

declare(strict_types=1);

namespace App\Modules\Terminals\Domain;

/** A browser paired to a restaurant (a counter tablet, a kitchen screen). */
final class Device
{
    public function __construct(
        public readonly int $id,
        public readonly int $restaurantId,
        public readonly ?int $registerId,
        public readonly string $name,
        public readonly string $createdAt,
        public readonly ?string $lastSeenAt,
        public readonly ?string $registerName = null,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['restaurant_id'],
            $row['register_id'] !== null ? (int) $row['register_id'] : null,
            (string) $row['name'],
            (string) $row['created_at'],
            $row['last_seen_at'] !== null ? (string) $row['last_seen_at'] : null,
            isset($row['register_name']) ? (string) $row['register_name'] : null,
        );
    }
}
