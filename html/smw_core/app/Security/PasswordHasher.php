<?php
declare(strict_types=1);

namespace SMW\Security;

use RuntimeException;

final class PasswordHasher
{
    public function hash(string $plainPassword): string
    {
        if (defined('PASSWORD_ARGON2ID')) {
            $hash = password_hash($plainPassword, PASSWORD_ARGON2ID);
            if (is_string($hash) && $hash !== '') {
                return $hash;
            }
        }

        $hash = password_hash($plainPassword, PASSWORD_BCRYPT, ['cost' => 12]);
        if (!is_string($hash) || $hash === '') {
            throw new RuntimeException('No se ha podido generar el hash de contraseña.');
        }

        return $hash;
    }

    public function verify(string $plainPassword, string $passwordHash): bool
    {
        if ($plainPassword === '' || $passwordHash === '') {
            return false;
        }
        return password_verify($plainPassword, $passwordHash);
    }

    public function needsRehash(string $passwordHash): bool
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_needs_rehash($passwordHash, PASSWORD_ARGON2ID);
        }
        return password_needs_rehash($passwordHash, PASSWORD_BCRYPT, ['cost' => 12]);
    }
}
