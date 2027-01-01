<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\LoggerInterface;

final class Version20270101190000 extends AbstractMigration
{
    public function __construct(
        Connection $connection,
        LoggerInterface $logger,
        private readonly string $DatabasePrefix,
    ) {
        parent::__construct($connection, $logger);
    }

    public function getDescription(): string
    {
        return 'Add the two heart rate thresholds of sports and the time of activities at each heart rate.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `' . $this->DatabasePrefix . 'sport` ADD `first_threshold` TINYINT UNSIGNED DEFAULT NULL AFTER `season_start`, ADD `second_threshold` TINYINT UNSIGNED DEFAULT NULL AFTER `first_threshold`');
        $this->addSql('CREATE TABLE `' . $this->DatabasePrefix . 'heart_rate_distribution` (
            `activity_id` INT UNSIGNED NOT NULL,
            `seconds` JSON NOT NULL,
            `accountid` INT UNSIGNED NOT NULL,
            PRIMARY KEY (`activity_id`),
            KEY `accountid` (`accountid`),
            CONSTRAINT `' . $this->DatabasePrefix . 'heart_rate_distribution_ibfk_1` FOREIGN KEY (`accountid`) REFERENCES `' . $this->DatabasePrefix . 'account` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `' . $this->DatabasePrefix . 'heart_rate_distribution_ibfk_2` FOREIGN KEY (`activity_id`) REFERENCES `' . $this->DatabasePrefix . 'training` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE `' . $this->DatabasePrefix . 'heart_rate_distribution`');
        $this->addSql('ALTER TABLE `' . $this->DatabasePrefix . 'sport` DROP `first_threshold`, DROP `second_threshold`');
    }
}
