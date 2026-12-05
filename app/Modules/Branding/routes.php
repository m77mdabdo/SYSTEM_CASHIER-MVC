<?php

declare(strict_types=1);

use App\Core\Http\Router;
use App\Modules\Branding\Http\BrandController;

return static function (Router $router): void {
    $router->get('/brand/{id}.css', [BrandController::class, 'css'], 'brand.css');
    $router->get('/brand/{id}/logo', [BrandController::class, 'logo'], 'brand.logo');
};
