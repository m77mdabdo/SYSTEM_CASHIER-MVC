<?php

declare(strict_types=1);

namespace App\Core;

use Closure;
use ReflectionClass;
use ReflectionNamedType;
use RuntimeException;

/**
 * Small dependency-injection container with constructor autowiring.
 *
 * Interfaces are bound to implementations in Application::registerServices();
 * concrete classes are built automatically from their constructor types.
 */
final class Container
{
    /** @var array<string, Closure(Container): mixed> */
    private array $factories = [];

    /** @var array<string, true> */
    private array $shared = [];

    /** @var array<string, mixed> */
    private array $instances = [];

    /** @var array<string, true> */
    private array $resolving = [];

    /**
     * @param Closure(Container): mixed|string|null $concrete
     */
    public function bind(string $id, Closure|string|null $concrete = null, bool $shared = false): void
    {
        $concrete ??= $id;
        $this->factories[$id] = $concrete instanceof Closure
            ? $concrete
            : fn (Container $c) => $c->build($concrete);

        unset($this->instances[$id]);
        if ($shared) {
            $this->shared[$id] = true;
        }
    }

    /**
     * @param Closure(Container): mixed|string|null $concrete
     */
    public function singleton(string $id, Closure|string|null $concrete = null): void
    {
        $this->bind($id, $concrete, true);
    }

    public function instance(string $id, mixed $value): void
    {
        $this->instances[$id] = $value;
    }

    /** True when an instance or factory was registered (no autowiring fallback). */
    public function bound(string $id): bool
    {
        return array_key_exists($id, $this->instances) || isset($this->factories[$id]);
    }

    public function has(string $id): bool
    {
        return isset($this->instances[$id]) || isset($this->factories[$id]) || class_exists($id);
    }

    /**
     * @template T of object
     * @param class-string<T>|string $id
     * @return ($id is class-string<T> ? T : mixed)
     */
    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }

        if (isset($this->resolving[$id])) {
            throw new RuntimeException("Circular dependency while resolving [{$id}].");
        }

        $this->resolving[$id] = true;
        try {
            $object = isset($this->factories[$id]) ? ($this->factories[$id])($this) : $this->build($id);
        } finally {
            unset($this->resolving[$id]);
        }

        if (isset($this->shared[$id])) {
            $this->instances[$id] = $object;
        }

        return $object;
    }

    private function build(string $class): object
    {
        if (! class_exists($class)) {
            throw new RuntimeException("Cannot resolve [{$class}]: no binding and not a class.");
        }

        $reflection = new ReflectionClass($class);
        if (! $reflection->isInstantiable()) {
            throw new RuntimeException("Cannot instantiate [{$class}]; bind an implementation first.");
        }

        $constructor = $reflection->getConstructor();
        if ($constructor === null) {
            return new $class();
        }

        $arguments = [];
        foreach ($constructor->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && ! $type->isBuiltin()) {
                $arguments[] = $this->get($type->getName());
                continue;
            }
            if ($parameter->isDefaultValueAvailable()) {
                $arguments[] = $parameter->getDefaultValue();
                continue;
            }
            throw new RuntimeException("Cannot autowire parameter \${$parameter->getName()} of [{$class}].");
        }

        return $reflection->newInstanceArgs($arguments);
    }
}
