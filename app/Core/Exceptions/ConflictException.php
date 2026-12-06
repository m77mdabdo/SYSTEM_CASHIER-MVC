<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

/** The record changed since the client loaded it (optimistic locking): reload and retry. */
final class ConflictException extends HttpException
{
    public function __construct(string $message = '')
    {
        parent::__construct(409, $message);
    }
}
