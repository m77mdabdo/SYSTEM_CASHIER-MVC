<?php

declare(strict_types=1);

use App\Core\Http\Router;
use App\Modules\Tenancy\Http\OnboardingController;

return static function (Router $router): void {
    $router->group(['middleware' => ['guest']], function (Router $router): void {
        $router->get('/register', [OnboardingController::class, 'show'], 'register');
        $router->post('/register', [OnboardingController::class, 'store'], 'register.store');
    });
};
