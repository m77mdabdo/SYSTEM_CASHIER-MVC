<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Http\Request;
use App\Core\Session\Session;

final class Csrf
{
    public function __construct(private Session $session)
    {
    }

    public function token(): string
    {
        return $this->session->token();
    }

    public function isValid(Request $request): bool
    {
        $sent = $request->input('_token') ?? $request->header('x-csrf-token');

        return is_string($sent) && $sent !== '' && hash_equals($this->session->token(), $sent);
    }
}
