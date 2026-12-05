<?php

declare(strict_types=1);

use App\Core\Http\Router;
use App\Modules\Shifts\Http\ShiftController;
use App\Modules\Shifts\Http\ShiftReportController;
use App\Modules\Users\Domain\Permission;

return static function (Router $router): void {
    $router->group(['prefix' => 'shift', 'middleware' => ['auth', 'can:' . Permission::POS_USE]], function (Router $router): void {
        $router->get('/', [ShiftController::class, 'show'], 'shift');
        $router->post('/open', [ShiftController::class, 'open'], 'shift.open');
        $router->post('/cash', [ShiftController::class, 'move'], 'shift.cash');
        $router->post('/close', [ShiftController::class, 'close'], 'shift.close');
    });

    $router->group(['prefix' => 'shifts', 'middleware' => ['auth', 'can:' . Permission::REPORTS_VIEW]], function (Router $router): void {
        $router->get('/', [ShiftReportController::class, 'index'], 'shifts.index');
        $router->get('/{id}', [ShiftReportController::class, 'show'], 'shifts.show');
    });
};
