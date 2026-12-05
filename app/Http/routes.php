<?php

declare(strict_types=1);

use App\Core\Http\Router;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\LocaleController;

return static function (Router $router): void {
    $router->get('/health', [HealthController::class, 'show'], 'health');
    $router->post('/locale', [LocaleController::class, 'update'], 'locale.update');
};
