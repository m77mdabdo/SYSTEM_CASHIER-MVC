<?php

declare(strict_types=1);

use App\Core\Http\Router;
use App\Modules\Kitchen\Http\KitchenController;
use App\Modules\Users\Domain\Permission;

return static function (Router $router): void {
    $router->group(['prefix' => 'kitchen', 'middleware' => ['auth', 'can:' . Permission::KITCHEN_VIEW]], function (Router $router): void {
        $router->get('/', [KitchenController::class, 'index'], 'kitchen');
        $router->get('/feed', [KitchenController::class, 'feed'], 'kitchen.feed');
        $router->post('/orders/{id}/advance', [KitchenController::class, 'advance'], 'kitchen.advance')
            ->middleware[] = 'can:' . Permission::KITCHEN_UPDATE;
    });
};
