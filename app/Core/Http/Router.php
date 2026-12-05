<?php

declare(strict_types=1);

namespace App\Core\Http;

use App\Core\Exceptions\HttpException;
use App\Core\Exceptions\NotFoundException;
use RuntimeException;

final class Router
{
    /** @var list<Route> */
    private array $routes = [];

    /** @var array<string, Route> */
    private array $named = [];

    /** @var list<array{prefix: string, middleware: list<string>}> */
    private array $groupStack = [];

    /** @param array{0: class-string, 1: string} $action */
    public function get(string $uri, array $action, ?string $name = null): Route
    {
        return $this->add('GET', $uri, $action, $name);
    }

    /** @param array{0: class-string, 1: string} $action */
    public function post(string $uri, array $action, ?string $name = null): Route
    {
        return $this->add('POST', $uri, $action, $name);
    }

    /**
     * @param array{prefix?: string, middleware?: list<string>} $attributes
     * @param callable(Router): void                            $routes
     */
    public function group(array $attributes, callable $routes): void
    {
        $this->groupStack[] = [
            'prefix' => trim($attributes['prefix'] ?? '', '/'),
            'middleware' => $attributes['middleware'] ?? [],
        ];
        try {
            $routes($this);
        } finally {
            array_pop($this->groupStack);
        }
    }

    /** @return array{0: Route, 1: array<string, string>} */
    public function match(Request $request): array
    {
        $method = $request->method() === 'HEAD' ? 'GET' : $request->method();
        $allowed = [];

        foreach ($this->routes as $route) {
            $params = $route->match($request->path());
            if ($params === null) {
                continue;
            }
            if ($route->method === $method) {
                return [$route, $params];
            }
            $allowed[] = $route->method;
        }

        if ($allowed !== []) {
            throw new HttpException(405, 'Method Not Allowed', ['Allow' => implode(', ', array_unique($allowed))]);
        }

        throw new NotFoundException();
    }

    /** @param array<string, string|int> $params */
    public function url(string $name, array $params = []): string
    {
        if (! isset($this->named[$name])) {
            throw new RuntimeException("Route [{$name}] is not defined.");
        }

        return $this->named[$name]->url($params);
    }

    /** @return list<Route> */
    public function routes(): array
    {
        return $this->routes;
    }

    /** @param array{0: class-string, 1: string} $action */
    private function add(string $method, string $uri, array $action, ?string $name): Route
    {
        $prefix = implode('/', array_filter(array_column($this->groupStack, 'prefix')));
        $middleware = array_merge(...array_column($this->groupStack, 'middleware') ?: [[]]);
        $path = '/' . trim($prefix . '/' . trim($uri, '/'), '/');

        $route = new Route($method, $path, $action, array_values($middleware), $name);
        $this->routes[] = $route;
        if ($name !== null) {
            $this->named[$name] = $route;
        }

        return $route;
    }
}
