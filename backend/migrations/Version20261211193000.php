<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211193000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'GPS-only stripping became full metadata stripping: rename the marker and reset it so every photo gets the new pass';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE photo RENAME COLUMN gps_stripped_at TO metadata_stripped_at');
        $this->addSql('UPDATE photo SET metadata_stripped_at = NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE photo RENAME COLUMN metadata_stripped_at TO gps_stripped_at');
    }
}
