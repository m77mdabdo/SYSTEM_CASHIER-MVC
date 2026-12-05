<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\Container;
use App\Core\Database\Connection;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Branding\Services\BrandService;
use App\Modules\Tenancy\Repositories\RestaurantRepository;
use App\Modules\Tenancy\TenantContext;

return static function (Container $container): void {
    $container->bind(BrandService::class, static fn (Container $c) => new BrandService(
        $c->get(RestaurantRepository::class),
        $c->get(TenantContext::class),
        $c->get(AuditLogger::class),
        $c->get(Connection::class),
        $c->get(Application::class)->basePath . '/storage',
    ));
};
