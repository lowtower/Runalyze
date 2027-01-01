<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\LoggerInterface;

final class Version20270101150000 extends AbstractMigration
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
        return 'Add the best efforts of activities, which the database cleanup calculates for existing activities.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE `' . $this->DatabasePrefix . 'best_effort` (
            `activity_id` INT UNSIGNED NOT NULL,
            `type` VARCHAR(10) NOT NULL,
            `length` INT UNSIGNED NOT NULL,
            `value` DECIMAL(10, 2) UNSIGNED NOT NULL,
            `accountid` INT UNSIGNED NOT NULL,
            PRIMARY KEY (`activity_id`, `type`, `length`),
            KEY `account_type_length` (`accountid`, `type`, `length`),
            CONSTRAINT `' . $this->DatabasePrefix . 'best_effort_ibfk_1` FOREIGN KEY (`accountid`) REFERENCES `' . $this->DatabasePrefix . 'account` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `' . $this->DatabasePrefix . 'best_effort_ibfk_2` FOREIGN KEY (`activity_id`) REFERENCES `' . $this->DatabasePrefix . 'training` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE `' . $this->DatabasePrefix . 'best_effort`');
    }
}
