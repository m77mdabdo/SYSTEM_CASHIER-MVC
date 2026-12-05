<?php

declare(strict_types=1);

use App\Core\Http\Router;
use App\Modules\Auth\Http\LoginController;

return static function (Router $router): void {
    $router->group(['middleware' => ['guest']], function (Router $router): void {
        $router->get('/', [LoginController::class, 'home'], 'home');
        $router->get('/login', [LoginController::class, 'show'], 'login');
        $router->post('/login', [LoginController::class, 'store'], 'login.store');
    });

    $router->post('/logout', [LoginController::class, 'destroy'], 'logout');
};
