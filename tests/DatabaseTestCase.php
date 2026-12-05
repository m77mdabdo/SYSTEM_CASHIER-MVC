<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database\Connection;
use App\Core\Database\Migrator;

/**
 * Integration tests run against a real MariaDB/MySQL database (pos_test).
 * The schema is rebuilt once per run; tables are emptied before each test.
 */
abstract class DatabaseTestCase extends TestCase
{
    private static bool $migrated = false;

    protected Connection $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = $this->make(Connection::class);

        if (! self::$migrated) {
            $this->make(Migrator::class)->fresh();
            self::$migrated = true;
        }

        $pdo = $this->db->pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query("SHOW TABLES")->fetchAll(\PDO::FETCH_COLUMN) as $table) {
            if ($table !== 'migrations') {
                $pdo->exec("TRUNCATE TABLE `{$table}`");
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}
