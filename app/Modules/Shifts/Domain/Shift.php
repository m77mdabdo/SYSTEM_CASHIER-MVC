<?php

declare(strict_types=1);

namespace App\Modules\Shifts\Domain;

final class Shift
{
    public function __construct(
        public readonly int $id,
        public readonly int $restaurantId,
        public readonly int $registerId,
        public readonly string $registerName,
        public readonly string $businessDate,
        public readonly int $openedBy,
        public readonly string $openedByName,
        public readonly string $openedAt,
        public readonly int $openingFloatMinor,
        public readonly ?int $closedBy,
        public readonly ?string $closedByName,
        public readonly ?string $closedAt,
        public readonly ?int $expectedCashMinor,
        public readonly ?int $countedCashMinor,
        public readonly ?string $closeNote,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        $int = static fn (string $key): ?int => $row[$key] !== null ? (int) $row[$key] : null;

        return new self(
            (int) $row['id'],
            (int) $row['restaurant_id'],
            (int) $row['register_id'],
            (string) $row['register_name'],
            (string) $row['business_date'],
            (int) $row['opened_by'],
            (string) $row['opened_by_name'],
            (string) $row['opened_at'],
            (int) $row['opening_float_minor'],
            $int('closed_by'),
            $row['closed_by_name'] !== null ? (string) $row['closed_by_name'] : null,
            $row['closed_at'] !== null ? (string) $row['closed_at'] : null,
            $int('expected_cash_minor'),
            $int('counted_cash_minor'),
            $row['close_note'] !== null ? (string) $row['close_note'] : null,
        );
    }

    public function isOpen(): bool
    {
        return $this->closedAt === null;
    }

    /** Counted minus expected: positive is over, negative is short. Null while open. */
    public function differenceMinor(): ?int
    {
        return $this->countedCashMinor !== null && $this->expectedCashMinor !== null
            ? $this->countedCashMinor - $this->expectedCashMinor
            : null;
    }
}
