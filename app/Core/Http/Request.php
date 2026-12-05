<?php

declare(strict_types=1);

namespace App\Core\Http;

final class Request
{
    /** @var array<string, mixed> */
    private array $attributes = [];

    /** @var array<string, mixed>|null */
    private ?array $json = null;

    /** @var array<string, UploadedFile> */
    private array $files = [];

    /**
     * @param array<string, mixed>  $query
     * @param array<string, mixed>  $body
     * @param array<string, string> $headers lower-cased names
     * @param array<string, string> $cookies
     * @param array<string, mixed>  $server
     */
    public function __construct(
        private string $method,
        private string $path,
        private array $query = [],
        private array $body = [],
        private array $headers = [],
        private array $cookies = [],
        private array $server = [],
        private string $content = '',
    ) {
        $this->method = strtoupper($method);
        $this->path = '/' . trim($path, '/');
    }

    public static function fromGlobals(string $basePath = ''): self
    {
        $uri = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $uri = rawurldecode($uri);
        if ($basePath !== '' && str_starts_with($uri, $basePath)) {
            $uri = substr($uri, strlen($basePath));
        }
        if (str_starts_with($uri, '/index.php')) {
            $uri = substr($uri, strlen('/index.php'));
        }

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = (string) $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }

        $request = new self(
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            $uri,
            $_GET,
            $_POST,
            $headers,
            $_COOKIE,
            $_SERVER,
            (string) file_get_contents('php://input'),
        );
        foreach ($_FILES as $name => $file) {
            if (is_array($file) && ! is_array($file['name'] ?? null)) {
                $uploaded = UploadedFile::fromArray($file);
                if ($uploaded !== null) {
                    $request->files[(string) $name] = $uploaded;
                }
            }
        }

        return $request;
    }

    /**
     * Build a request for tests.
     *
     * @param array<string, mixed>  $data
     * @param array<string, string> $headers
     */
    public static function create(string $method, string $uri, array $data = [], array $headers = [], ?string $json = null): self
    {
        $path = (string) parse_url($uri, PHP_URL_PATH);
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $headers = array_change_key_case($headers, CASE_LOWER);
        if ($json !== null) {
            $headers['content-type'] = 'application/json';
        }
        $isRead = in_array(strtoupper($method), ['GET', 'HEAD'], true);

        return new self(
            $method,
            $path,
            $isRead ? array_merge($query, $data) : $query,
            $isRead ? [] : $data,
            $headers,
            [],
            ['REMOTE_ADDR' => '127.0.0.1'],
            $json ?? '',
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isMethod(string $method): bool
    {
        return $this->method === strtoupper($method);
    }

    public function isReadOnly(): bool
    {
        return in_array($this->method, ['GET', 'HEAD', 'OPTIONS'], true);
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return array_replace($this->query, $this->body, $this->json());
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    /** @return array<string, mixed> */
    public function json(): array
    {
        if ($this->json === null) {
            $this->json = [];
            if ($this->isJson() && $this->content !== '') {
                $decoded = json_decode($this->content, true);
                $this->json = is_array($decoded) ? $decoded : [];
            }
        }

        return $this->json;
    }

    public function isJson(): bool
    {
        return str_contains($this->header('content-type', ''), 'json');
    }

    public function wantsJson(): bool
    {
        return str_contains($this->header('accept', ''), 'json')
            || $this->isJson()
            || $this->header('x-requested-with') === 'XMLHttpRequest';
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function cookie(string $name): ?string
    {
        return $this->cookies[$name] ?? null;
    }

    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function userAgent(): string
    {
        return substr((string) $this->header('user-agent', ''), 0, 255);
    }

    public function isSecure(): bool
    {
        $https = $this->server['HTTPS'] ?? '';

        return ($https !== '' && $https !== 'off') || $this->header('x-forwarded-proto') === 'https';
    }

    public function referer(): ?string
    {
        return $this->header('referer');
    }

    public function file(string $name): ?UploadedFile
    {
        return $this->files[$name] ?? null;
    }

    public function withFile(string $name, UploadedFile $file): self
    {
        $this->files[$name] = $file;

        return $this;
    }

    /** @param array<string, string> $cookies */
    public function withCookies(array $cookies): self
    {
        $this->cookies = $cookies + $this->cookies;

        return $this;
    }

    public function setAttribute(string $key, mixed $value): void
    {
        $this->attributes[$key] = $value;
    }

    public function attribute(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }
}
