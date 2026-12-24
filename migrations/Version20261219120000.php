<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\LoggerInterface;

final class Version20261219120000 extends AbstractMigration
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
        return 'Add account suspension state, authentication versions and access audit events.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'ALTER TABLE `' . $this->DatabasePrefix . 'account` '
            . 'ADD `suspended` TINYINT(1) NOT NULL DEFAULT \'0\', '
            . 'ADD `authentication_version` INT UNSIGNED NOT NULL DEFAULT \'0\''
        );
        $this->addSql(
            'CREATE TABLE `' . $this->DatabasePrefix . 'account_access_event` (
                `id` INT UNSIGNED AUTO_INCREMENT NOT NULL,
                `account_id` INT UNSIGNED NOT NULL,
                `actor_id` INT UNSIGNED NOT NULL,
                `action` VARCHAR(20) NOT NULL,
                `created_at` INT UNSIGNED NOT NULL,
                INDEX IDX_account_access_event_account (account_id, created_at),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8 COLLATE utf8_unicode_ci ENGINE = InnoDB'
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE `' . $this->DatabasePrefix . 'account_access_event`');
        $this->addSql(
            'ALTER TABLE `' . $this->DatabasePrefix . 'account` '
            . 'DROP `suspended`, DROP `authentication_version`'
        );
    }
}
