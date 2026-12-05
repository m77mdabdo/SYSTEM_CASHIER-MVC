<?php

declare(strict_types=1);

use App\Core\Container;
use App\Modules\Tenancy\TenantContext;

return static function (Container $container): void {
    $container->singleton(TenantContext::class);
};
