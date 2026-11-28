<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * User admin: house owner, invitations (join a house, or create one's own), who invited whom,
 * password reset requests. Each existing house gets its oldest habitant as owner.
 */
final class Version20261128120000 extends AbstractMigration
{
    // MariaDB commits implicitly on every schema change: no wrapping transaction
    public function isTransactional(): bool
    {
        return false;
    }

    public function getDescription(): string
    {
        return 'House owner, invitations, inviter of each account, password reset requests';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migration can only be executed safely on MySQL/MariaDB.');

        $this->addSql('CREATE TABLE invitation (id INT AUTO_INCREMENT NOT NULL, kind VARCHAR(10) NOT NULL, email VARCHAR(180) NOT NULL, token_hash VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, accepted_at DATETIME DEFAULT NULL, house_id INT DEFAULT NULL, invited_by_id INT DEFAULT NULL, accepted_by_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_F11D61A2B3BC57DA (token_hash), INDEX IDX_F11D61A26BB74515 (house_id), INDEX IDX_F11D61A2A7B4A7E3 (invited_by_id), INDEX IDX_F11D61A220F699D9 (accepted_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE reset_password_request (id INT AUTO_INCREMENT NOT NULL, selector VARCHAR(20) NOT NULL, hashed_token VARCHAR(100) NOT NULL, requested_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, user_id INT NOT NULL, INDEX IDX_7CE748AA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE invitation ADD CONSTRAINT FK_F11D61A26BB74515 FOREIGN KEY (house_id) REFERENCES house (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE invitation ADD CONSTRAINT FK_F11D61A2A7B4A7E3 FOREIGN KEY (invited_by_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE invitation ADD CONSTRAINT FK_F11D61A220F699D9 FOREIGN KEY (accepted_by_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE reset_password_request ADD CONSTRAINT FK_7CE748AA76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE house ADD owner_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE house ADD CONSTRAINT FK_67D5399D7E3C61F9 FOREIGN KEY (owner_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_67D5399D7E3C61F9 ON house (owner_id)');
        $this->addSql('ALTER TABLE user ADD invited_by_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE user ADD CONSTRAINT FK_8D93D649A7B4A7E3 FOREIGN KEY (invited_by_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_8D93D649A7B4A7E3 ON user (invited_by_id)');

        // Oldest habitant (lowest id) owns the house
        $this->addSql('UPDATE house h SET h.owner_id = (SELECT MIN(u.id) FROM user u WHERE u.house_id = h.id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user DROP FOREIGN KEY FK_8D93D649A7B4A7E3');
        $this->addSql('DROP INDEX IDX_8D93D649A7B4A7E3 ON user');
        $this->addSql('ALTER TABLE user DROP invited_by_id');
        $this->addSql('ALTER TABLE invitation DROP FOREIGN KEY FK_F11D61A26BB74515');
        $this->addSql('ALTER TABLE invitation DROP FOREIGN KEY FK_F11D61A2A7B4A7E3');
        $this->addSql('ALTER TABLE invitation DROP FOREIGN KEY FK_F11D61A220F699D9');
        $this->addSql('ALTER TABLE reset_password_request DROP FOREIGN KEY FK_7CE748AA76ED395');
        $this->addSql('ALTER TABLE house DROP FOREIGN KEY FK_67D5399D7E3C61F9');
        $this->addSql('DROP INDEX IDX_67D5399D7E3C61F9 ON house');
        $this->addSql('ALTER TABLE house DROP owner_id');
        $this->addSql('DROP TABLE invitation');
        $this->addSql('DROP TABLE reset_password_request');
    }
}
