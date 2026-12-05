<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

final class TooManyRequestsException extends HttpException
{
    public function __construct(private int $retryAfter, string $message = 'Too Many Requests')
    {
        parent::__construct(429, $message, ['Retry-After' => (string) $retryAfter]);
    }

    public function retryAfter(): int
    {
        return $this->retryAfter;
    }
}
