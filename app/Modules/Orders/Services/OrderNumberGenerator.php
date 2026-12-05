<?php

declare(strict_types=1);

namespace App\Modules\Orders\Services;

use App\Core\Database\Connection;

/**
 * Allocates the next daily order number per restaurant in one atomic
 * statement (no SELECT-then-INSERT race). Must run inside the order
 * transaction so the counter row stays locked until commit.
 */
final class OrderNumberGenerator
{
    public function __construct(private Connection $db)
    {
    }

    public function next(int $restaurantId, string $businessDate): int
    {
        $this->db->execute(
            'INSERT INTO order_counters (restaurant_id, business_date, last_number)
             VALUES (?, ?, LAST_INSERT_ID(1))
             ON DUPLICATE KEY UPDATE last_number = LAST_INSERT_ID(last_number + 1)',
            [$restaurantId, $businessDate],
        );

        return (int) $this->db->scalar('SELECT LAST_INSERT_ID()');
    }
}
