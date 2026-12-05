<?php

declare(strict_types=1);

use App\Core\Container;
use App\Modules\Orders\Repositories\OrderRepository;
use App\Modules\Orders\Repositories\OrderRepositoryInterface;

return static function (Container $container): void {
    $container->bind(OrderRepositoryInterface::class, OrderRepository::class);
};
