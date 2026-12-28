<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Exception\IrreversibleMigration;
use Psr\Log\LoggerInterface;

final class Version20261227180000 extends AbstractMigration
{
    /**
     * Each table with its text columns. CONVERT TO would change them to a larger type if it is not repeated.
     */
    private const array TABLES = [
        'account' => [],
        'account_access_event' => [],
        'account_api_token' => [],
        'account_two_factor' => [],
        'activity_equipment' => [],
        'activity_tag' => [],
        'conf' => [],
        'dataset' => [],
        'equipment' => ['`notes` TINYTEXT NOT NULL'],
        'equipment_sport' => [],
        'equipment_to_sport' => [],
        'equipment_type' => [],
        'hrv' => [],
        'installation' => [],
        'migration_versions' => [],
        'notification' => ['`data` TINYTEXT NOT NULL'],
        'plugin' => [],
        'plugin_conf' => [],
        'raceresult' => [],
        'route' => [],
        'sport' => [],
        'swimdata' => [],
        'tag' => [],
        'trackdata' => ['`pauses` TEXT'],
        'training' => [
            '`route` TEXT',
            '`splits` MEDIUMTEXT',
            '`title` TEXT',
            '`partner` TEXT',
            '`notes` TEXT',
            '`creator_details` TINYTEXT',
        ],
        'type' => [],
        'user' => ['`notes` TEXT'],
        'weathercache' => [],
    ];

    /**
     * MariaDB stores JSON as text with a binary collation, which CONVERT TO replaces.
     */
    private const array JSON_COLUMNS = [
        'sport' => ['`pace_zones` JSON DEFAULT NULL'],
        'training' => ['`splits_additional` JSON DEFAULT NULL', '`pace_goal` JSON DEFAULT NULL'],
    ];

    public function __construct(
        Connection $connection,
        LoggerInterface $logger,
        private readonly string $DatabasePrefix,
    ) {
        parent::__construct($connection, $logger);
    }

    public function getDescription(): string
    {
        return 'Convert all tables to utf8mb4, so that texts can contain emojis.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        foreach (self::TABLES as $table => $textColumns) {
            $this->convert($this->DatabasePrefix . $table, $textColumns);
        }

        $this->convert('messenger_messages');

        foreach (self::JSON_COLUMNS as $table => $columns) {
            $this->addSql('ALTER TABLE `' . $this->DatabasePrefix . $table . '` MODIFY ' . implode(', MODIFY ', $columns));
        }
    }

    /**
     * @throws IrreversibleMigration always
     */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Texts with emojis cannot be stored in the previous character set.');
    }

    /**
     * @param list<string> $textColumns
     */
    private function convert(string $table, array $textColumns = []): void
    {
        $this->addSql(implode(', MODIFY ', [
            'ALTER TABLE `' . $table . '` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci',
            ...$textColumns,
        ]));
    }
}
