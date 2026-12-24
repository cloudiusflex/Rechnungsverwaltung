<?php

namespace App\Security;

use Symfony\Component\Security\Core\User\UserInterface;

final class PostgresBenutzer implements UserInterface
{
    public function __construct(private readonly string $name)
    {
    }

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function getUserIdentifier(): string
    {
        return $this->name;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }
}
