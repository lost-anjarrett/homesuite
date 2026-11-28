<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261128091000 extends AbstractMigration
{
    // MariaDB commits implicitly on every schema change: no wrapping transaction
    public function isTransactional(): bool
    {
        return false;
    }

    public function getDescription(): string
    {
        return 'Interface language per user (French by default)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migration can only be executed safely on MySQL/MariaDB.');

        $this->addSql("ALTER TABLE user ADD locale VARCHAR(5) DEFAULT 'fr' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user DROP locale');
    }
}
