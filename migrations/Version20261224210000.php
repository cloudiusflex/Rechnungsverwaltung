<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Konto der Erstattung am Antrag festhalten';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE antrag ADD erstattungskonto VARCHAR(34) DEFAULT NULL');
        $this->addSql('UPDATE antrag a SET erstattungskonto = k.kontonummer FROM kostentraeger k WHERE k.id = a.kostentraeger_id AND a.erklaerungsdatum IS NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE antrag DROP erstattungskonto');
    }
}
