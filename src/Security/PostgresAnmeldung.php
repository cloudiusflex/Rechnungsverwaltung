<?php

namespace App\Security;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DBALException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/** Prüft ein Passwort, indem es sich damit bei PostgreSQL anmeldet. */
class PostgresAnmeldung
{
    public function __construct(private readonly Connection $connection, private readonly LoggerInterface $logger)
    {
    }

    public function benutzername(): string
    {
        return $this->connection->getParams()['user'] ?? '';
    }

    /** Läuft die Datenbank nicht, sagt das nichts über das Passwort und darf nicht als Fehlversuch zählen. */
    public function stelleErreichbarkeitSicher(): void
    {
        try {
            $this->connection->executeQuery('SELECT 1');
        } catch (DBALException $e) {
            throw new ServiceUnavailableHttpException(60, 'Die Datenbank ist nicht erreichbar.', $e);
        }
    }

    public function pruefe(#[\SensitiveParameter] string $passwort): bool
    {
        // Ohne Passwort würde libpq auf PGPASSWORD oder ~/.pgpass zurückgreifen.
        if ('' === $passwort || str_contains($passwort, "\0") || !$this->verbinde($passwort)) {
            return false;
        }
        // Bei "trust" oder "peer" in pg_hba.conf nimmt PostgreSQL jedes Passwort an.
        if ($this->verbinde(bin2hex(random_bytes(16)))) {
            $this->logger->critical('PostgreSQL prüft das Passwort nicht. Bitte in pg_hba.conf scram-sha-256 einstellen. Die Anmeldung bleibt gesperrt.');

            return false;
        }

        return true;
    }

    protected function verbinde(#[\SensitiveParameter] string $passwort): bool
    {
        $p = $this->connection->getParams();
        $dsn = \sprintf('pgsql:host=%s;port=%d;dbname=%s', $p['host'] ?? '127.0.0.1', $p['port'] ?? 5432, $p['dbname'] ?? '');
        try {
            new \PDO($dsn, $this->benutzername(), $passwort, [\PDO::ATTR_TIMEOUT => 5]);

            return true;
        } catch (\PDOException) {
            return false;
        }
    }
}
