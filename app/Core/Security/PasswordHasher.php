<?php

declare(strict_types=1);

namespace App\Core\Security;

final class PasswordHasher
{
    /** Hash checked when the user does not exist, so response timing does not reveal it. */
    private static ?string $dummyHash = null;

    public function hash(string $password): string
    {
        return password_hash($password, $this->algorithm());
    }

    public function verify(string $password, ?string $hash): bool
    {
        if ($hash === null) {
            password_verify($password, self::$dummyHash ??= $this->hash(bin2hex(random_bytes(8))));

            return false;
        }

        return password_verify($password, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, $this->algorithm());
    }

    private function algorithm(): string
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    }
}
