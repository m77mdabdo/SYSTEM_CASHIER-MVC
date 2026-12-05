<?php

declare(strict_types=1);

use App\Core\Http\Router;
use App\Modules\Tables\Http\DiningTableController;
use App\Modules\Users\Domain\Permission;

return static function (Router $router): void {
    $router->group(['prefix' => 'tables', 'middleware' => ['auth', 'can:' . Permission::TABLES_MANAGE]], function (Router $router): void {
        $router->get('/', [DiningTableController::class, 'index'], 'tables.index');
        $router->post('/', [DiningTableController::class, 'store'], 'tables.store');
        $router->get('/{id}/edit', [DiningTableController::class, 'edit'], 'tables.edit');
        $router->post('/{id}', [DiningTableController::class, 'update'], 'tables.update');
        $router->post('/{id}/delete', [DiningTableController::class, 'destroy'], 'tables.destroy');
    });
};
