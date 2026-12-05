<?php

declare(strict_types=1);

use App\Core\Container;
use App\Modules\Auth\Services\Auth;

return static function (Container $container): void {
    $container->singleton(Auth::class);
};
