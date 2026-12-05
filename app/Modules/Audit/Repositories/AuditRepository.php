<?php

declare(strict_types=1);

namespace App\Modules\Audit\Repositories;

use App\Core\Database\Connection;
use App\Core\Support\Paginator;
use App\Modules\Tenancy\TenantContext;

final class AuditRepository
{
    public function __construct(private Connection $db, private TenantContext $tenant)
    {
    }

    /** @return Paginator<array<string, mixed>> */
    public function paginate(int $page, int $perPage = 30): Paginator
    {
        $total = (int) $this->db->scalar('SELECT COUNT(*) FROM audit_logs WHERE restaurant_id = ?', [$this->tenant->id()]);
        $rows = $this->db->select(
            'SELECT a.*, u.name AS user_name
             FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
             WHERE a.restaurant_id = ?
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT ? OFFSET ?',
            [$this->tenant->id(), $perPage, Paginator::offset($page, $perPage)],
        );

        return new Paginator($rows, $total, $page, $perPage);
    }
}
