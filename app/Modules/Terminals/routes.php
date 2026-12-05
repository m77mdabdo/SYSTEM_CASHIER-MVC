<?php

declare(strict_types=1);

use App\Core\Http\Router;
use App\Modules\Terminals\Http\DeviceController;
use App\Modules\Terminals\Http\LockController;
use App\Modules\Users\Domain\Permission;

return static function (Router $router): void {
    $router->group(['middleware' => ['guest']], function (Router $router): void {
        $router->get('/lock', [LockController::class, 'show'], 'lock');
        $router->post('/lock', [LockController::class, 'store'], 'lock.store');
    });
    $router->post('/lock/now', [LockController::class, 'lock'], 'lock.now');

    $router->group(['prefix' => 'devices', 'middleware' => ['auth', 'can:' . Permission::DEVICES_MANAGE]], function (Router $router): void {
        $router->get('/', [DeviceController::class, 'index'], 'devices.index');
        $router->post('/pair', [DeviceController::class, 'pair'], 'devices.pair');
        $router->post('/registers', [DeviceController::class, 'storeRegister'], 'registers.store');
        $router->post('/registers/{id}', [DeviceController::class, 'updateRegister'], 'registers.update');
        $router->post('/{id}', [DeviceController::class, 'update'], 'devices.update');
        $router->post('/{id}/revoke', [DeviceController::class, 'revoke'], 'devices.revoke');
    });
};
