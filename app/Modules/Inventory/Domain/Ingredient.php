<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain;

final class Ingredient
{
    public const UNITS = ['g', 'ml', 'pcs'];

    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $unit,
        public readonly int $stockMilli,
        public readonly int $lowMilli,
        public readonly int $costMinor,
        public readonly bool $isActive,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (string) $row['name'],
            (string) $row['unit'],
            (int) $row['stock_milli'],
            (int) $row['low_milli'],
            (int) $row['cost_minor'],
            (bool) $row['is_active'],
        );
    }

    public function isLow(): bool
    {
        return $this->lowMilli > 0 && $this->stockMilli <= $this->lowMilli;
    }

    /** Value of what is on hand. The cost is per kg, per litre or per piece. */
    public function valueMinor(): int
    {
        $milliPerCostUnit = $this->unit === 'pcs' ? 1_000 : 1_000_000;

        return $this->stockMilli > 0 ? intdiv($this->stockMilli * $this->costMinor, $milliPerCostUnit) : 0;
    }
}
