<?php

declare(strict_types=1);

use App\Core\Http\Router;
use App\Modules\Auth\Http\LoginController;
use App\Modules\Auth\Http\PasswordResetController;

return static function (Router $router): void {
    $router->group(['middleware' => ['guest']], function (Router $router): void {
        $router->get('/', [LoginController::class, 'home'], 'home');
        $router->get('/login', [LoginController::class, 'show'], 'login');
        $router->post('/login', [LoginController::class, 'store'], 'login.store');
        $router->get('/forgot-password', [PasswordResetController::class, 'create'], 'password.forgot');
        $router->post('/forgot-password', [PasswordResetController::class, 'store'], 'password.email');
        $router->get('/reset-password/{token}', [PasswordResetController::class, 'edit'], 'password.reset');
        $router->post('/reset-password/{token}', [PasswordResetController::class, 'update'], 'password.update');
    });

    $router->post('/logout', [LoginController::class, 'destroy'], 'logout');
};
