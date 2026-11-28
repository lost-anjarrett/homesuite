<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Freezers get racks.
 *
 * Until now each "freezer" was used as one rack of a real freezer. Every existing freezer becomes a rack
 * WITH THE SAME ID, so freezer_item rows keep pointing at the right place (freezer_id is renamed rack_id).
 * Each house gets one new freezer holding its racks, in creation order.
 */
final class Version20261128090000 extends AbstractMigration
{
    // MariaDB commits implicitly on every schema change: no wrapping transaction
    public function isTransactional(): bool
    {
        return false;
    }

    public function getDescription(): string
    {
        return 'Split freezers into freezer > racks, existing freezers become racks';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'Migration can only be executed safely on MySQL/MariaDB.');

        $this->addSql('CREATE TABLE rack (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, position SMALLINT NOT NULL, date_creation DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, date_update DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, freezer_id INT NOT NULL, INDEX IDX_3DD796A83FE9820 (freezer_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE rack ADD CONSTRAINT FK_3DD796A83FE9820 FOREIGN KEY (freezer_id) REFERENCES freezer (id)');

        // Old freezers, read now: they become the racks
        $oldFreezers = $this->connection->fetchAllAssociative('SELECT id, house_id, name, date_creation, date_update FROM freezer ORDER BY house_id, id');
        $maxOldId = (int) $this->connection->fetchOne('SELECT COALESCE(MAX(id), 0) FROM freezer');

        $newFreezerIdByHouse = [];
        $positionByHouse = [];
        foreach ($oldFreezers as $old) {
            $houseId = (int) $old['house_id'];
            if (!isset($newFreezerIdByHouse[$houseId])) {
                $newFreezerIdByHouse[$houseId] = $maxOldId + \count($newFreezerIdByHouse) + 1;
                $positionByHouse[$houseId] = 0;
                $this->addSql(
                    'INSERT INTO freezer (id, house_id, name, date_creation, date_update) VALUES (?, ?, ?, ?, ?)',
                    [$newFreezerIdByHouse[$houseId], $houseId, 'Congélateur', $old['date_creation'], $old['date_update']],
                );
            }
            $this->addSql(
                'INSERT INTO rack (id, freezer_id, name, position, date_creation, date_update) VALUES (?, ?, ?, ?, ?, ?)',
                [(int) $old['id'], $newFreezerIdByHouse[$houseId], $old['name'], $positionByHouse[$houseId]++, $old['date_creation'], $old['date_update']],
            );
        }

        // Items: freezer_id (old freezer = new rack, same id) becomes rack_id
        $this->addSql('ALTER TABLE freezer_item DROP FOREIGN KEY `FK_1D260FA23FE9820`');
        $this->addSql('DROP INDEX IDX_1D260FA23FE9820 ON freezer_item');
        $this->addSql('ALTER TABLE freezer_item CHANGE freezer_id rack_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE freezer_item ADD CONSTRAINT FK_1D260FA28E86A33E FOREIGN KEY (rack_id) REFERENCES rack (id)');
        $this->addSql('CREATE INDEX IDX_1D260FA28E86A33E ON freezer_item (rack_id)');

        // The old freezer rows now live on as racks
        $this->addSql('DELETE FROM freezer WHERE id <= ?', [$maxOldId]);
    }

    public function down(Schema $schema): void
    {
        // Racks created after this migration have no freezer to go back to: restore the backup instead.
        $this->throwIrreversibleMigrationException('Restore the database backup taken before the upgrade.');
    }
}
