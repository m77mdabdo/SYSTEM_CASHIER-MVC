<?php

declare(strict_types=1);

namespace App\Core\Http;

final class JsonResponse extends Response
{
    /** @param array<string, string> $headers */
    public function __construct(mixed $data = [], int $status = 200, array $headers = [])
    {
        parent::__construct(
            (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            $status,
            ['Content-Type' => 'application/json; charset=UTF-8'] + $headers,
        );
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        return (array) json_decode($this->content, true);
    }
}
