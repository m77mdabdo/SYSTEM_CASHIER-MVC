<?php

declare(strict_types=1);

namespace App\Modules\Shifts\Domain;

final class CashMovement
{
    public function __construct(
        public readonly int $id,
        public readonly string $type,
        public readonly int $amountMinor,
        public readonly string $reason,
        public readonly string $userName,
        public readonly string $createdAt,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (string) $row['type'],
            (int) $row['amount_minor'],
            (string) $row['reason'],
            (string) $row['user_name'],
            (string) $row['created_at'],
        );
    }

    public function isIn(): bool
    {
        return $this->type === 'in';
    }
}
