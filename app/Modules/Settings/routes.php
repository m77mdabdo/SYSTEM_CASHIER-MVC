<?php

declare(strict_types=1);

use App\Core\Http\Router;
use App\Modules\Settings\Http\SettingsController;
use App\Modules\Users\Domain\Permission;

return static function (Router $router): void {
    $router->group(['prefix' => 'settings', 'middleware' => ['auth', 'can:' . Permission::SETTINGS_MANAGE]], function (Router $router): void {
        $router->get('/', [SettingsController::class, 'edit'], 'settings');
        $router->post('/', [SettingsController::class, 'update'], 'settings.update');
        $router->post('/brand', [SettingsController::class, 'brand'], 'settings.brand');
    });
};
