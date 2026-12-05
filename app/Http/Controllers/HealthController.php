<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Database\Connection;
use App\Core\Http\JsonResponse;
use Throwable;

/** Load-balancer health check: 200 when the database answers, 503 otherwise. */
final class HealthController
{
    public function __construct(private Connection $db)
    {
    }

    public function show(): JsonResponse
    {
        try {
            $this->db->scalar('SELECT 1');
        } catch (Throwable) {
            return new JsonResponse(['status' => 'unavailable'], 503);
        }

        return new JsonResponse(['status' => 'ok']);
    }
}
