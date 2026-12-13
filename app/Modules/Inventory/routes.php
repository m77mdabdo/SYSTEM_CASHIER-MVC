<?php

declare(strict_types=1);

use App\Core\Http\Router;
use App\Modules\Inventory\Http\InventoryController;
use App\Modules\Users\Domain\Permission;

return static function (Router $router): void {
    $router->group(['prefix' => 'inventory', 'middleware' => ['auth', 'can:' . Permission::INVENTORY_MANAGE]], function (Router $router): void {
        $router->get('/', [InventoryController::class, 'index'], 'inventory.index');
        $router->post('/', [InventoryController::class, 'store'], 'inventory.store');
        $router->get('/recipes/{id}', [InventoryController::class, 'recipe'], 'inventory.recipe');
        $router->post('/recipes/{id}', [InventoryController::class, 'saveRecipeLine'], 'inventory.recipe.save');
        $router->post('/recipes/{id}/lines/{ingredientId}/delete', [InventoryController::class, 'removeRecipeLine'], 'inventory.recipe.remove');
        $router->get('/modifiers/{id}', [InventoryController::class, 'modifierRecipe'], 'inventory.modifier');
        $router->post('/modifiers/{id}', [InventoryController::class, 'saveModifierRecipeLine'], 'inventory.modifier.save');
        $router->post('/modifiers/{id}/lines/{ingredientId}/delete', [InventoryController::class, 'removeModifierRecipeLine'], 'inventory.modifier.remove');
        $router->get('/{id}', [InventoryController::class, 'show'], 'inventory.show');
        $router->post('/{id}', [InventoryController::class, 'update'], 'inventory.update');
        $router->post('/{id}/move', [InventoryController::class, 'move'], 'inventory.move');
        $router->post('/{id}/delete', [InventoryController::class, 'destroy'], 'inventory.destroy');
    });
};
