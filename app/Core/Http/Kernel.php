<?php

declare(strict_types=1);

namespace App\Core\Http;

use App\Core\Container;
use App\Core\Exceptions\Handler;
use Closure;
use ReflectionMethod;
use ReflectionNamedType;
use RuntimeException;
use Throwable;

final class Kernel
{
    /**
     * @param list<class-string<MiddlewareInterface>>          $globalMiddleware run on every request, in order
     * @param array<string, class-string<MiddlewareInterface>> $aliases          route middleware, e.g. "can" => Authorize
     */
    public function __construct(
        private Container $container,
        private Router $router,
        private Handler $handler,
        private array $globalMiddleware = [],
        private array $aliases = [],
    ) {
    }

    public function handle(Request $request): Response
    {
        $this->container->instance(Request::class, $request);

        try {
            $response = $this->pipeline(
                $this->globalMiddleware,
                fn (Request $request): Response => $this->dispatchToRouter($request),
            )($request);
        } catch (Throwable $e) {
            $response = $this->handler->render($request, $e);
        }

        if ($request->isMethod('HEAD')) {
            $response->setContent('');
        }

        return $response;
    }

    private function dispatchToRouter(Request $request): Response
    {
        [$route, $params] = $this->router->match($request);
        $request->setAttribute('route', $route);

        return $this->pipeline(
            $route->middleware,
            fn (Request $request): Response => $this->callAction($route, $params, $request),
        )($request);
    }

    /**
     * Builds an onion of middleware around $destination.
     *
     * @param list<string>               $middleware class names or "alias:param1,param2"
     * @param Closure(Request): Response $destination
     * @return Closure(Request): Response
     */
    private function pipeline(array $middleware, Closure $destination): Closure
    {
        return array_reduce(
            array_reverse($middleware),
            function (Closure $next, string $definition): Closure {
                [$name, $parameters] = array_pad(explode(':', $definition, 2), 2, '');
                $class = $this->aliases[$name] ?? $name;
                $arguments = $parameters === '' ? [] : explode(',', $parameters);

                return function (Request $request) use ($class, $next, $arguments): Response {
                    $instance = $this->container->get($class);
                    if (! $instance instanceof MiddlewareInterface) {
                        throw new RuntimeException("[{$class}] is not a middleware.");
                    }

                    return $instance->handle($request, $next, ...$arguments);
                };
            },
            $destination,
        );
    }

    /** @param array<string, string> $params */
    private function callAction(Route $route, array $params, Request $request): Response
    {
        [$class, $method] = $route->action;
        $controller = $this->container->get($class);

        $arguments = [];
        foreach ((new ReflectionMethod($controller, $method))->getParameters() as $parameter) {
            $type = $parameter->getType();
            $typeName = $type instanceof ReflectionNamedType ? $type->getName() : null;

            if ($typeName === Request::class) {
                $arguments[] = $request;
            } elseif (array_key_exists($parameter->getName(), $params)) {
                $value = $params[$parameter->getName()];
                $arguments[] = $typeName === 'int' ? (int) $value : $value;
            } elseif ($typeName !== null && ! $type->isBuiltin()) {
                $arguments[] = $this->container->get($typeName);
            } elseif ($parameter->isDefaultValueAvailable()) {
                $arguments[] = $parameter->getDefaultValue();
            } else {
                throw new RuntimeException("Unresolvable argument \${$parameter->getName()} for {$class}::{$method}.");
            }
        }

        $response = $controller->{$method}(...$arguments);
        if (! $response instanceof Response) {
            throw new RuntimeException("{$class}::{$method} must return a Response.");
        }

        return $response;
    }
}
