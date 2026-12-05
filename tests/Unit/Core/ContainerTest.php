<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Container;
use App\Core\Support\Clock;
use App\Core\Support\FrozenClock;
use App\Core\Support\SystemClock;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ContainerTest extends TestCase
{
    public function test_it_autowires_constructor_dependencies(): void
    {
        $container = new Container();
        $container->bind(Clock::class, FrozenClock::class);

        $service = $container->get(ServiceWithClock::class);

        $this->assertInstanceOf(FrozenClock::class, $service->clock);
    }

    public function test_singletons_are_shared_and_binds_are_not(): void
    {
        $container = new Container();
        $container->singleton(Clock::class, SystemClock::class);
        $container->bind(ServiceWithClock::class);

        $this->assertSame($container->get(Clock::class), $container->get(Clock::class));
        $this->assertNotSame($container->get(ServiceWithClock::class), $container->get(ServiceWithClock::class));
    }

    public function test_unbound_interfaces_fail_loudly(): void
    {
        $this->expectException(RuntimeException::class);
        (new Container())->get(Clock::class);
    }
}

final class ServiceWithClock
{
    public function __construct(public readonly Clock $clock)
    {
    }
}
