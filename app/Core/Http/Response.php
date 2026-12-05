<?php

declare(strict_types=1);

namespace App\Core\Http;

class Response
{
    /** @var array<string, string> */
    protected array $headers = [];

    /** @var array<string, Cookie> */
    protected array $cookies = [];

    /** @param array<string, string> $headers */
    public function __construct(protected string $content = '', protected int $status = 200, array $headers = [])
    {
        foreach ($headers as $name => $value) {
            $this->setHeader($name, $value);
        }
        if (! $this->hasHeader('Content-Type')) {
            $this->setHeader('Content-Type', 'text/html; charset=UTF-8');
        }
    }

    public function status(): int
    {
        return $this->status;
    }

    public function setStatus(int $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function content(): string
    {
        return $this->content;
    }

    public function setContent(string $content): static
    {
        $this->content = $content;

        return $this;
    }

    public function setHeader(string $name, string $value): static
    {
        $this->headers[strtolower($name)] = $value;

        return $this;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function hasHeader(string $name): bool
    {
        return isset($this->headers[strtolower($name)]);
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function withCookie(Cookie $cookie): static
    {
        $this->cookies[$cookie->name] = $cookie;

        return $this;
    }

    public function cookie(string $name): ?Cookie
    {
        return $this->cookies[$name] ?? null;
    }

    public function send(): void
    {
        if (! headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header(ucwords($name, '-') . ': ' . $value, true);
            }
            foreach ($this->cookies as $cookie) {
                setcookie($cookie->name, $cookie->value, $cookie->options());
            }
        }

        if ($this->status !== 304) {
            echo $this->content;
        }
    }
}
