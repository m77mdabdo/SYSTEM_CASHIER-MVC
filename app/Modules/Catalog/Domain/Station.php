<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain;

/** A kitchen station (grill, cold, drinks). Categories route their items to one. */
final class Station
{
    public function __construct(public readonly int $id, public readonly string $name, public readonly int $sortOrder)
    {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self((int) $row['id'], (string) $row['name'], (int) $row['sort_order']);
    }
}
