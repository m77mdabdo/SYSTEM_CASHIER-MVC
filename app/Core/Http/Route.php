<?php

declare(strict_types=1);

namespace App\Core\Http;

final class Route
{
    private string $regex;

    /** @var list<string> */
    private array $parameterNames = [];

    /**
     * @param array{0: class-string, 1: string} $action
     * @param list<string>                      $middleware
     */
    public function __construct(
        public readonly string $method,
        public readonly string $uri,
        public readonly array $action,
        public array $middleware = [],
        public ?string $name = null,
    ) {
        $this->regex = $this->compile($uri);
    }

    /** @return array<string, string>|null */
    public function match(string $path): ?array
    {
        if (preg_match($this->regex, $path, $matches) !== 1) {
            return null;
        }

        $params = [];
        foreach ($this->parameterNames as $name) {
            $params[$name] = $matches[$name];
        }

        return $params;
    }

    /** @param array<string, string|int> $params */
    public function url(array $params = []): string
    {
        return (string) preg_replace_callback(
            '/\{(\w+)(?::[^}]+)?\}/',
            static fn (array $m): string => rawurlencode((string) ($params[$m[1]] ?? '')),
            $this->uri,
        );
    }

    private function compile(string $uri): string
    {
        $parts = preg_split('/(\{\w+(?::[^}]+)?\})/', $uri, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $pattern = '';
        foreach ($parts as $part) {
            if (preg_match('/^\{(\w+)(?::([^}]+))?\}$/', $part, $m) === 1) {
                $this->parameterNames[] = $m[1];
                // Parameters named *id are numeric by default.
                $default = str_ends_with($m[1], 'id') ? '\d+' : '[^/]+';
                $pattern .= '(?P<' . $m[1] . '>' . ($m[2] ?? $default) . ')';
            } else {
                $pattern .= preg_quote($part, '#');
            }
        }

        return '#^' . $pattern . '$#u';
    }
}
