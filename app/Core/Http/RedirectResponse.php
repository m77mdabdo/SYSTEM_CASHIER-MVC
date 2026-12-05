<?php

declare(strict_types=1);

namespace App\Core\Http;

final class RedirectResponse extends Response
{
    public function __construct(private string $target, int $status = 302)
    {
        parent::__construct('', $status, ['Location' => $target]);
    }

    public function target(): string
    {
        return $this->target;
    }
}
