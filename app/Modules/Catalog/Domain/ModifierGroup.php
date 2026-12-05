<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain;

/** "Size" (pick exactly 1), "Extras" (pick up to 3), "Without" (any). */
final class ModifierGroup
{
    /** @param list<Modifier> $modifiers */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly int $minSelect,
        public readonly int $maxSelect,
        public readonly int $sortOrder,
        public readonly array $modifiers = [],
    ) {
    }

    /**
     * @param array<string, mixed> $row
     * @param list<Modifier>       $modifiers
     */
    public static function fromRow(array $row, array $modifiers = []): self
    {
        return new self((int) $row['id'], (string) $row['name'], (int) $row['min_select'], (int) $row['max_select'], (int) $row['sort_order'], $modifiers);
    }

    public function isRequired(): bool
    {
        return $this->minSelect > 0;
    }

    /** @return list<Modifier> */
    public function available(): array
    {
        return array_values(array_filter($this->modifiers, static fn (Modifier $m): bool => $m->isAvailable));
    }
}
