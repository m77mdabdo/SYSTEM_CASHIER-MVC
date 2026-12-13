<?php

declare(strict_types=1);

use App\Core\Http\Router;
use App\Modules\Customers\Http\CustomerController;
use App\Modules\Users\Domain\Permission;

return static function (Router $router): void {
    $router->get('/pos/customers', [CustomerController::class, 'lookup'], 'pos.customers')
        ->middleware = ['auth', 'can:' . Permission::POS_USE];

    $router->group(['prefix' => 'customers', 'middleware' => ['auth', 'can:' . Permission::CUSTOMERS_MANAGE]], function (Router $router): void {
        $router->get('/', [CustomerController::class, 'index'], 'customers.index');
        $router->get('/{id}', [CustomerController::class, 'show'], 'customers.show');
        $router->post('/{id}', [CustomerController::class, 'update'], 'customers.update');
    });
};
