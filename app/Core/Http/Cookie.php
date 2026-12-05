<?php

declare(strict_types=1);

namespace App\Core\Http;

/** A Set-Cookie instruction. HttpOnly and SameSite=Lax by default. */
final class Cookie
{
    public function __construct(
        public readonly string $name,
        public readonly string $value,
        public readonly int $expires = 0,
        public readonly string $path = '/',
        public readonly bool $secure = false,
        public readonly bool $httpOnly = true,
        public readonly string $sameSite = 'Lax',
    ) {
    }

    /** A cookie that tells the browser to drop an existing one. */
    public static function forget(string $name, string $path = '/', bool $secure = false): self
    {
        return new self($name, '', 1, $path, $secure);
    }

    /** @return array{expires: int, path: string, secure: bool, httponly: bool, samesite: string} */
    public function options(): array
    {
        return [
            'expires' => $this->expires,
            'path' => $this->path,
            'secure' => $this->secure,
            'httponly' => $this->httpOnly,
            'samesite' => $this->sameSite,
        ];
    }
}
