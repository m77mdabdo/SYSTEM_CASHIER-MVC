<?php

declare(strict_types=1);

use App\Core\Http\Router;
use App\Modules\Orders\Http\OrderController;
use App\Modules\Orders\Http\PosController;
use App\Modules\Orders\Http\ReceiptController;
use App\Modules\Users\Domain\Permission;

return static function (Router $router): void {
    $router->group(['middleware' => ['auth']], function (Router $router): void {
        $router->group(['middleware' => ['can:' . Permission::POS_USE]], function (Router $router): void {
            $router->get('/pos', [PosController::class, 'index'], 'pos');
            $router->post('/pos/orders', [PosController::class, 'store'], 'pos.orders.store');
            $router->post('/orders/{id}/complete', [OrderController::class, 'complete'], 'orders.complete');
        });

        $router->group(['middleware' => ['can:' . Permission::ORDERS_VIEW]], function (Router $router): void {
            $router->get('/orders', [OrderController::class, 'index'], 'orders.index');
            $router->get('/orders/{id}', [OrderController::class, 'show'], 'orders.show');
            $router->get('/orders/{id}/receipt', [ReceiptController::class, 'show'], 'orders.receipt');
        });

        $router->post('/orders/{id}/cancel', [OrderController::class, 'cancel'], 'orders.cancel')
            ->middleware[] = 'can:' . Permission::ORDERS_CANCEL;
    });
};
