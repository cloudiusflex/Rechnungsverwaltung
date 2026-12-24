<?php

namespace App\Security;

use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Kennt genau einen Benutzer: den PostgreSQL-Benutzer aus DATABASE_URL.
 *
 * @implements UserProviderInterface<PostgresBenutzer>
 */
final class PostgresBenutzerProvider implements UserProviderInterface
{
    public function __construct(private readonly PostgresAnmeldung $anmeldung)
    {
    }

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        if ($identifier !== $this->anmeldung->benutzername()) {
            throw new UserNotFoundException();
        }

        return new PostgresBenutzer($identifier);
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof PostgresBenutzer) {
            throw new UnsupportedUserException();
        }

        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return PostgresBenutzer::class === $class;
    }
}
