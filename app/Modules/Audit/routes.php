<?php

declare(strict_types=1);

use App\Core\Http\Router;
use App\Modules\Audit\Http\AuditController;
use App\Modules\Users\Domain\Permission;

return static function (Router $router): void {
    $router->get('/audit', [AuditController::class, 'index'], 'audit.index')
        ->middleware = ['auth', 'can:' . Permission::AUDIT_VIEW];
};
