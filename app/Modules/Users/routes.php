<?php

declare(strict_types=1);

use App\Core\Http\Router;
use App\Modules\Users\Domain\Permission;
use App\Modules\Users\Http\ProfileController;
use App\Modules\Users\Http\StaffController;

return static function (Router $router): void {
    $router->group(['prefix' => 'profile', 'middleware' => ['auth']], function (Router $router): void {
        $router->get('/', [ProfileController::class, 'show'], 'profile');
        $router->post('/', [ProfileController::class, 'update'], 'profile.update');
        $router->post('/password', [ProfileController::class, 'password'], 'profile.password');
        $router->post('/pin', [ProfileController::class, 'pin'], 'profile.pin');
        $router->post('/pin/delete', [ProfileController::class, 'removePin'], 'profile.pin.remove');
    });

    $router->group(['prefix' => 'staff', 'middleware' => ['auth', 'can:' . Permission::USERS_MANAGE]], function (Router $router): void {
        $router->get('/', [StaffController::class, 'index'], 'staff.index');
        $router->get('/create', [StaffController::class, 'create'], 'staff.create');
        $router->post('/', [StaffController::class, 'store'], 'staff.store');
        $router->get('/{id}/edit', [StaffController::class, 'edit'], 'staff.edit');
        $router->post('/{id}', [StaffController::class, 'update'], 'staff.update');
    });
};
