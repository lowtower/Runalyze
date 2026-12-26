<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Exception\IrreversibleMigration;
use Psr\Log\LoggerInterface;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;

final class Version20261222120000 extends AbstractMigration
{
    private const array PACE_UNITS_BY_LABEL = [
        'min/km' => PaceUnit::SecondsPerKilometer->value,
        'min/mi' => PaceUnit::SecondsPerMile->value,
        'min/500m' => PaceUnit::SecondsPer500m->value,
        'min/500y' => PaceUnit::SecondsPer500y->value,
        'min/100m' => PaceUnit::SecondsPer100m->value,
        'min/100y' => PaceUnit::SecondsPer100y->value,
        'km/h' => PaceUnit::KilometerPerHour->value,
        'mph' => PaceUnit::MilesPerHour->value,
        'm/s' => PaceUnit::MeterPerSecond->value,
    ];

    public function __construct(
        Connection $connection,
        LoggerInterface $logger,
        private readonly string $DatabasePrefix
    ) {
        parent::__construct($connection, $logger);
    }

    public function getDescription(): string
    {
        return 'Align the schema of databases created by the installer with that of upgraded databases.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function preUp(Schema $schema): void
    {
        $duplicates = $this->connection->fetchFirstColumn(sprintf(
            'SELECT CONCAT(\'account \', `accountid`, \': \', GROUP_CONCAT(`name` ORDER BY `id` SEPARATOR \', \'))
                FROM %s
                WHERE `internal_sport_id` IS NOT NULL
                GROUP BY `accountid`, `internal_sport_id`
                HAVING COUNT(*) > 1',
            $this->table('sport')
        ));

        $this->abortIf(
            $duplicates !== [],
            'These sports share the same internal sport. Remove the internal sport from all but one of them and run the migration again. ' . implode('; ', $duplicates)
        );

        $invalidSplits = $this->connection->fetchFirstColumn(sprintf(
            'SELECT `id` FROM %s WHERE `splits_additional` != \'\' AND JSON_VALID(`splits_additional`) = 0',
            $this->table('training')
        ));

        $this->abortIf(
            $invalidSplits !== [],
            'The additional splits of these activities are not valid JSON: ' . implode(', ', $invalidSplits)
        );
    }

    public function up(Schema $schema): void
    {
        $this->alignSport();
        $this->alignDataset();
        $this->alignTraining();
        $this->alignEquipmentToSport();

        $this->addSql('ALTER TABLE ' . $this->table('user') . ' MODIFY `time` INT UNSIGNED NOT NULL');
    }

    /**
     * @throws IrreversibleMigration always, since both previous variants of the schema result in the same one
     */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('It is unknown which variant of the schema existed before.');
    }

    private function alignSport(): void
    {
        $table = $this->table('sport');

        foreach (self::PACE_UNITS_BY_LABEL as $label => $paceUnit) {
            $this->addSql('UPDATE ' . $table . ' SET `speed` = \'' . $paceUnit . '\' WHERE CONCAT(`speed`, \'\') = \'' . $label . '\'');
        }

        $this->addSql('ALTER TABLE ' . $table . '
            MODIFY `speed` TINYINT UNSIGNED NOT NULL DEFAULT 6,
            MODIFY `default_privacy` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1');

        if (! in_array('unique_internal_id', $this->indexesOf('sport'), true)) {
            $this->addSql('ALTER TABLE ' . $table . ' ADD UNIQUE KEY `unique_internal_id` (`accountid`, `internal_sport_id`)');
        }
    }

    private function alignDataset(): void
    {
        $table = $this->table('dataset');

        $this->addSql('ALTER TABLE ' . $table . ' MODIFY `privacy` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1');

        if (in_array('unique_key', $this->indexesOf('dataset'), true)) {
            $this->addSql('ALTER TABLE ' . $table . ' DROP INDEX `unique_key`');
        }
    }

    private function alignTraining(): void
    {
        $table = $this->table('training');

        $this->addSql('UPDATE ' . $table . ' SET `splits_additional` = NULL WHERE `splits_additional` = \'\'');
        $this->addSql('ALTER TABLE ' . $table . '
            MODIFY `avg_impact_gs_left` DOUBLE DEFAULT NULL,
            MODIFY `avg_impact_gs_right` DOUBLE DEFAULT NULL,
            MODIFY `avg_braking_gs_left` DOUBLE DEFAULT NULL,
            MODIFY `avg_braking_gs_right` DOUBLE DEFAULT NULL,
            MODIFY `avg_pronation_excursion_left` DOUBLE DEFAULT NULL,
            MODIFY `avg_pronation_excursion_right` DOUBLE DEFAULT NULL,
            MODIFY `splits_additional` JSON DEFAULT NULL');
    }

    private function alignEquipmentToSport(): void
    {
        $table = $this->table('equipment_to_sport');

        foreach ($this->foreignKeysOf('equipment_to_sport') as $foreignKey) {
            $this->addSql('ALTER TABLE ' . $table . ' DROP FOREIGN KEY `' . $foreignKey . '`');
        }

        $changes = ['DROP PRIMARY KEY'];

        foreach ($this->indexesOf('equipment_to_sport') as $index) {
            if ($index !== 'PRIMARY') {
                $changes[] = 'DROP INDEX `' . $index . '`';
            }
        }

        $changes[] = 'ADD PRIMARY KEY (`equipment_id`, `sportid`)';
        $changes[] = 'ADD KEY `sportid` (`sportid`)';

        $this->addSql('ALTER TABLE ' . $table . ' ' . implode(', ', $changes));
        $this->addSql('ALTER TABLE ' . $table . '
            ADD CONSTRAINT `' . $this->DatabasePrefix . 'equipment_to_sport_ibfk_1` FOREIGN KEY (`sportid`) REFERENCES ' . $this->table('sport') . ' (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            ADD CONSTRAINT `' . $this->DatabasePrefix . 'equipment_to_sport_ibfk_2` FOREIGN KEY (`equipment_id`) REFERENCES ' . $this->table('equipment') . ' (`id`) ON DELETE CASCADE ON UPDATE CASCADE');
    }

    private function table(string $name): string
    {
        return '`' . $this->DatabasePrefix . $name . '`';
    }

    /**
     * @return list<string>
     */
    private function indexesOf(string $table): array
    {
        return array_map(strval(...), $this->connection->fetchFirstColumn(
            'SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$this->DatabasePrefix . $table]
        ));
    }

    /**
     * @return list<string>
     */
    private function foreignKeysOf(string $table): array
    {
        return array_map(strval(...), $this->connection->fetchFirstColumn(
            'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_TYPE = \'FOREIGN KEY\'',
            [$this->DatabasePrefix . $table]
        ));
    }
}
