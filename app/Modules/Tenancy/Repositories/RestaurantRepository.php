<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Repositories;

use App\Core\Database\Connection;
use App\Modules\Tenancy\Domain\Restaurant;

final class RestaurantRepository
{
    private const UPDATABLE = [
        'name', 'vat_number', 'phone', 'address', 'currency', 'tax_rate_bps',
        'prices_include_tax', 'timezone', 'locale', 'receipt_footer', 'accent_color', 'logo_path', 'day_cutoff_hour',
        'receipt_width', 'auto_print',
    ];

    public function __construct(private Connection $db)
    {
    }

    public function find(int $id): ?Restaurant
    {
        $row = $this->db->selectOne('SELECT * FROM restaurants WHERE id = ?', [$id]);

        return $row === null ? null : Restaurant::fromRow($row);
    }

    public function slugExists(string $slug): bool
    {
        return $this->db->scalar('SELECT 1 FROM restaurants WHERE slug = ?', [$slug]) !== null;
    }

    /** @param array{name: string, slug: string, locale: string, timezone?: string} $data */
    public function create(array $data): int
    {
        return $this->db->insert(
            'INSERT INTO restaurants (name, slug, locale, timezone) VALUES (?, ?, ?, ?)',
            [$data['name'], $data['slug'], $data['locale'], $data['timezone'] ?? 'Asia/Riyadh'],
        );
    }

    /** @param array<string, mixed> $data only keys in UPDATABLE are written */
    public function update(int $id, array $data): void
    {
        $data = array_intersect_key($data, array_flip(self::UPDATABLE));
        if ($data === []) {
            return;
        }

        $sets = implode(', ', array_map(static fn (string $column): string => "{$column} = ?", array_keys($data)));
        $this->db->execute("UPDATE restaurants SET {$sets} WHERE id = ?", [...array_values($data), $id]);
    }

    /** Invalidate cached brand stylesheets and logos (their URLs carry this version). */
    public function bumpBrandVersion(int $id): void
    {
        $this->db->execute('UPDATE restaurants SET brand_version = brand_version + 1 WHERE id = ?', [$id]);
    }

    /** Signal kitchen screens that something changed (see ADR-0004). */
    public function bumpKitchenVersion(int $id): void
    {
        $this->db->execute('UPDATE restaurants SET kitchen_version = kitchen_version + 1 WHERE id = ?', [$id]);
    }

    public function kitchenVersion(int $id): int
    {
        return (int) $this->db->scalar('SELECT kitchen_version FROM restaurants WHERE id = ?', [$id]);
    }
}
