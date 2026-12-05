<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Database\Connection;
use App\Core\Database\Migrator;
use App\Modules\Auth\Services\AuthService;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Users\Domain\User;
use Tests\Support\Factory;

/**
 * Integration tests run against a real MariaDB/MySQL database (pos_test).
 * The schema is rebuilt once per run; tables are emptied before each test.
 */
abstract class DatabaseTestCase extends TestCase
{
    private static bool $migrated = false;

    protected Connection $db;

    protected Factory $factory;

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

        $this->factory = $this->make(Factory::class);
    }

    /** Sign the user in for the next requests (and resolve the tenant for direct service calls). */
    protected function actingAs(User $user): User
    {
        $this->session()->put(AuthService::SESSION_KEY, $user->id);
        $this->make(\App\Modules\Auth\Services\Auth::class)->setUser($user);
        $restaurant = $this->make(\App\Modules\Tenancy\Repositories\RestaurantRepository::class)->find($user->restaurantId);
        $this->make(TenantContext::class)->set($restaurant ?? throw new \LogicException());

        return $user;
    }
}
