<?php

declare(strict_types=1);

namespace App\Modules\Users\Domain;

use App\Core\Config;
use App\Core\Exceptions\DomainException;

/**
 * On the public demo everyone signs in with the same demo logins, so nobody may
 * change their password, PIN, email, role or status: one visitor could lock out the rest.
 */
final class DemoAccount
{
    public const DOMAIN = '@demo.test';

    public function __construct(private Config $config)
    {
    }

    public function isLocked(string $email): bool
    {
        return (bool) $this->config->get('app.demo') && str_ends_with(strtolower($email), self::DOMAIN);
    }

    public function guard(string $email, ?string $field = null): void
    {
        if ($this->isLocked($email)) {
            throw new DomainException('profile.demo_locked', [], $field);
        }
    }
}
