<?php

declare(strict_types=1);

use App\Core\Http\Router;
use App\Modules\Orders\Http\OrderController;
use App\Modules\Orders\Http\PosController;
use App\Modules\Orders\Http\ReceiptController;
use App\Modules\Orders\Http\TicketController;
use App\Modules\Users\Domain\Permission;

return static function (Router $router): void {
    $router->group(['middleware' => ['auth']], function (Router $router): void {
        $router->group(['middleware' => ['can:' . Permission::POS_USE]], function (Router $router): void {
            $router->get('/pos', [PosController::class, 'index'], 'pos');
            $router->post('/pos/orders', [PosController::class, 'store'], 'pos.orders.store');
            $router->get('/pos/tickets', [TicketController::class, 'index'], 'pos.tickets');
            $router->get('/pos/tickets/{id}', [TicketController::class, 'show'], 'pos.tickets.show');
            $router->post('/pos/tickets/{id}/items', [TicketController::class, 'addItems'], 'pos.tickets.items');
            $router->post('/pos/tickets/{id}/lines/{lineId}/void', [TicketController::class, 'voidLine'], 'pos.tickets.void');
            $router->post('/pos/tickets/{id}/discount', [TicketController::class, 'discount'], 'pos.tickets.discount');
            $router->post('/pos/tickets/{id}/pay', [TicketController::class, 'pay'], 'pos.tickets.pay');
            $router->get('/pos/approvers', [TicketController::class, 'approvers'], 'pos.approvers');
            $router->post('/pos/drawer', [PosController::class, 'drawer'], 'pos.drawer');
            $router->post('/orders/{id}/complete', [OrderController::class, 'complete'], 'orders.complete');
        });

        $router->group(['middleware' => ['can:' . Permission::ORDERS_VIEW]], function (Router $router): void {
            $router->get('/orders', [OrderController::class, 'index'], 'orders.index');
            $router->get('/orders/{id}', [OrderController::class, 'show'], 'orders.show');
            $router->get('/orders/{id}/receipt', [ReceiptController::class, 'show'], 'orders.receipt');
            $router->get('/orders/{id}/receipt.json', [ReceiptController::class, 'data'], 'orders.receipt.data');
        });

        $router->post('/orders/{id}/cancel', [OrderController::class, 'cancel'], 'orders.cancel')
            ->middleware[] = 'can:' . Permission::ORDERS_CANCEL;
        $router->get('/orders/{id}/refund', [OrderController::class, 'refundForm'], 'orders.refund.form')
            ->middleware[] = 'can:' . Permission::ORDERS_CANCEL;
        $router->post('/orders/{id}/refund', [OrderController::class, 'refund'], 'orders.refund')
            ->middleware[] = 'can:' . Permission::ORDERS_CANCEL;
        $router->get('/refunds/{id}/receipt', [OrderController::class, 'creditNote'], 'refunds.receipt')
            ->middleware[] = 'can:' . Permission::ORDERS_VIEW;
    });
};
