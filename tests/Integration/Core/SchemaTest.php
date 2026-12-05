<?php

declare(strict_types=1);

namespace Tests\Integration\Core;

use App\Core\Database\Migrator;
use Tests\DatabaseTestCase;

final class SchemaTest extends DatabaseTestCase
{
    public function test_migrations_are_idempotent(): void
    {
        $this->assertSame([], $this->make(Migrator::class)->migrate());
    }

    public function test_every_business_table_is_keyed_by_restaurant(): void
    {
        $tables = ['users', 'categories', 'menu_items', 'dining_tables', 'orders', 'order_items', 'audit_logs', 'order_counters'];

        foreach ($tables as $table) {
            $column = $this->db->selectOne(
                'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, 'restaurant_id'],
            );
            $this->assertNotNull($column, "{$table} must have restaurant_id");
        }
    }

    public function test_hot_query_indexes_lead_with_restaurant_id(): void
    {
        $indexes = [
            'orders' => 'orders_restaurant_status_placed_index',
            'menu_items' => 'menu_items_restaurant_category_index',
            'categories' => 'categories_restaurant_active_sort_index',
            'audit_logs' => 'audit_logs_restaurant_created_index',
        ];

        foreach ($indexes as $table => $index) {
            $first = $this->db->scalar(
                'SELECT COLUMN_NAME FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? AND SEQ_IN_INDEX = 1',
                [$table, $index],
            );
            $this->assertSame('restaurant_id', $first, "{$table}.{$index}");
        }
    }

    public function test_money_columns_are_integers(): void
    {
        $types = $this->db->select(
            "SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME LIKE '%\\_minor'",
        );

        $this->assertNotEmpty($types);
        foreach ($types as $row) {
            $this->assertSame('int', $row['DATA_TYPE'], $row['COLUMN_NAME']);
        }
    }

    public function test_transactions_roll_back_on_failure(): void
    {
        try {
            $this->db->transaction(function ($db): void {
                $db->insert("INSERT INTO restaurants (name, slug) VALUES ('A', 'a')");
                throw new \RuntimeException('boom');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM restaurants'));
    }
}
