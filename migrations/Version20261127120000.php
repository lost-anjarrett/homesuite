<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Symfony 7.4 / DBAL 4: the "array" type is gone, user.roles becomes JSON.
 * Existing serialized PHP arrays are converted row by row before the column type changes.
 */
final class Version20261127120000 extends AbstractMigration
{
    // MariaDB commits implicitly on every schema change: no wrapping transaction
    public function isTransactional(): bool
    {
        return false;
    }

    public function getDescription(): string
    {
        return 'Convert user.roles from serialized PHP array to JSON';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migration can only be executed safely on MySQL.');

        foreach ($this->connection->fetchAllAssociative('SELECT id, roles FROM user') as $row) {
            $this->addSql('UPDATE user SET roles = ? WHERE id = ?', [self::toJson((string) $row['roles']), (int) $row['id']]);
        }
        $this->addSql('ALTER TABLE user CHANGE roles roles JSON NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migration can only be executed safely on MySQL.');

        $this->addSql("ALTER TABLE user CHANGE roles roles LONGTEXT NOT NULL COMMENT '(DC2Type:array)'");
        foreach ($this->connection->fetchAllAssociative('SELECT id, roles FROM user') as $row) {
            $roles = json_decode((string) $row['roles'], true) ?: [];
            $this->addSql('UPDATE user SET roles = ? WHERE id = ?', [serialize(array_values($roles)), (int) $row['id']]);
        }
    }

    private static function toJson(string $stored): string
    {
        // Already JSON (e.g. "[]" or '["ROLE_ADMIN"]')
        $decoded = json_decode($stored, true);
        if (\is_array($decoded)) {
            return json_encode(array_values($decoded), \JSON_THROW_ON_ERROR);
        }

        $roles = @unserialize($stored, ['allowed_classes' => false]);

        return json_encode(\is_array($roles) ? array_values(array_filter($roles, 'is_string')) : [], \JSON_THROW_ON_ERROR);
    }
}
