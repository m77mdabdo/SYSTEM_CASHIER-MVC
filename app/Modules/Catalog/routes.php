<?php

declare(strict_types=1);

use App\Core\Http\Router;
use App\Modules\Catalog\Http\CategoryController;
use App\Modules\Catalog\Http\MenuItemController;
use App\Modules\Catalog\Http\ModifierController;
use App\Modules\Catalog\Http\StationController;
use App\Modules\Users\Domain\Permission;

return static function (Router $router): void {
    $router->group(['prefix' => 'catalog', 'middleware' => ['auth', 'can:' . Permission::CATALOG_MANAGE]], function (Router $router): void {
        $router->get('/categories', [CategoryController::class, 'index'], 'categories.index');
        $router->post('/categories', [CategoryController::class, 'store'], 'categories.store');
        $router->get('/categories/{id}/edit', [CategoryController::class, 'edit'], 'categories.edit');
        $router->post('/categories/{id}', [CategoryController::class, 'update'], 'categories.update');
        $router->post('/categories/{id}/delete', [CategoryController::class, 'destroy'], 'categories.destroy');

        $router->get('/items', [MenuItemController::class, 'index'], 'items.index');
        $router->get('/items/create', [MenuItemController::class, 'create'], 'items.create');
        $router->post('/items', [MenuItemController::class, 'store'], 'items.store');
        $router->get('/items/{id}/edit', [MenuItemController::class, 'edit'], 'items.edit');
        $router->post('/items/{id}', [MenuItemController::class, 'update'], 'items.update');
        $router->post('/items/{id}/toggle', [MenuItemController::class, 'toggle'], 'items.toggle');
        $router->post('/items/{id}/delete', [MenuItemController::class, 'destroy'], 'items.destroy');

        $router->get('/stations', [StationController::class, 'index'], 'stations.index');
        $router->post('/stations', [StationController::class, 'store'], 'stations.store');
        $router->post('/stations/{id}', [StationController::class, 'update'], 'stations.update');
        $router->post('/stations/{id}/delete', [StationController::class, 'destroy'], 'stations.destroy');

        $router->get('/modifiers', [ModifierController::class, 'index'], 'modifiers.index');
        $router->post('/modifiers', [ModifierController::class, 'storeGroup'], 'modifiers.groups.store');
        $router->post('/modifiers/{id}', [ModifierController::class, 'updateGroup'], 'modifiers.groups.update');
        $router->post('/modifiers/{id}/delete', [ModifierController::class, 'destroyGroup'], 'modifiers.groups.destroy');
        $router->post('/modifiers/{id}/options', [ModifierController::class, 'storeModifier'], 'modifiers.store');
        $router->post('/modifiers/options/{id}', [ModifierController::class, 'updateModifier'], 'modifiers.update');
        $router->post('/modifiers/options/{id}/delete', [ModifierController::class, 'destroyModifier'], 'modifiers.destroy');
    });
};
