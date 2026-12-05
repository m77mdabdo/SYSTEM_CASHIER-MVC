<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

/** CSRF token missing or invalid (HTTP 419 "Page Expired"). */
final class TokenMismatchException extends HttpException
{
    public function __construct()
    {
        parent::__construct(419, 'Page Expired');
    }
}
