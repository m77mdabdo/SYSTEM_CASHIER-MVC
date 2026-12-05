<?php

declare(strict_types=1);

use App\Core\Http\Router;
use App\Modules\Reports\Http\DashboardController;
use App\Modules\Reports\Http\ReportController;
use App\Modules\Users\Domain\Permission;

return static function (Router $router): void {
    $router->group(['middleware' => ['auth']], function (Router $router): void {
        $router->get('/dashboard', [DashboardController::class, 'index'], 'dashboard')
            ->middleware[] = 'can:' . Permission::DASHBOARD_VIEW;

        $router->group(['prefix' => 'reports', 'middleware' => ['can:' . Permission::REPORTS_VIEW]], function (Router $router): void {
            $router->get('/', [ReportController::class, 'index'], 'reports');
            $router->get('/export', [ReportController::class, 'export'], 'reports.export');
        });
    });
};
