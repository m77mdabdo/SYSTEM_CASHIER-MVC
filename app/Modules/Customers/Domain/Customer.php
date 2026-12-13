<?php

declare(strict_types=1);

namespace App\Modules\Customers\Domain;

final class Customer
{
    public function __construct(
        public readonly int $id,
        public readonly ?string $name,
        public readonly string $phone,
        public readonly ?string $notes,
        public readonly string $createdAt,
        public readonly int $visits = 0,
        public readonly int $spentMinor = 0,
        public readonly ?string $lastVisit = null,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            $row['name'] !== null ? (string) $row['name'] : null,
            (string) $row['phone'],
            $row['notes'] !== null ? (string) $row['notes'] : null,
            (string) $row['created_at'],
            (int) ($row['visits'] ?? 0),
            (int) ($row['spent'] ?? 0),
            isset($row['last_visit']) ? (string) $row['last_visit'] : null,
        );
    }
}
