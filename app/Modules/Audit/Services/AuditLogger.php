<?php

declare(strict_types=1);

namespace App\Modules\Audit\Services;

use App\Core\Container;
use App\Core\Database\Connection;
use App\Core\Http\Request;
use App\Core\Support\Clock;
use App\Modules\Auth\Services\Auth;
use App\Modules\Tenancy\TenantContext;

/** Append-only trail of sensitive actions (cancellations, role changes, settings). */
final class AuditLogger
{
    public function __construct(
        private Connection $db,
        private TenantContext $tenant,
        private Auth $auth,
        private Clock $clock,
        private Container $container,
    ) {
    }

    /** @param array<string, scalar|null> $meta */
    public function log(string $action, string $subjectType, ?int $subjectId, array $meta = []): void
    {
        $request = $this->container->bound(Request::class) ? $this->container->get(Request::class) : null;

        $this->db->insert(
            'INSERT INTO audit_logs (restaurant_id, user_id, action, subject_type, subject_id, meta, ip, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $this->tenant->id(),
                $this->auth->id(),
                $action,
                $subjectType,
                $subjectId,
                $meta === [] ? null : json_encode($meta, JSON_UNESCAPED_UNICODE),
                $request instanceof Request ? $request->ip() : null,
                $this->clock->now()->format('Y-m-d H:i:s'),
            ],
        );
    }
}
