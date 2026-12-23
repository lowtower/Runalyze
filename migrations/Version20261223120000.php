<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\LoggerInterface;

final class Version20261223120000 extends AbstractMigration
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
        return 'Add optional two-factor authentication and API tokens of accounts.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE `' . $this->DatabasePrefix . 'account_two_factor` (
                `account_id` INT UNSIGNED NOT NULL,
                `secret` VARCHAR(255) NOT NULL,
                `recovery_code_hashes` LONGTEXT NOT NULL,
                `last_used_timestep` INT UNSIGNED NOT NULL,
                `enabled_at` INT UNSIGNED NOT NULL,
                PRIMARY KEY (`account_id`),
                CONSTRAINT `FK_account_two_factor_account` FOREIGN KEY (`account_id`)
                    REFERENCES `' . $this->DatabasePrefix . 'account` (`id`) ON DELETE CASCADE
            ) DEFAULT CHARACTER SET utf8 COLLATE utf8_unicode_ci ENGINE = InnoDB'
        );
        $this->addSql(
            'CREATE TABLE `' . $this->DatabasePrefix . 'account_api_token` (
                `id` INT UNSIGNED AUTO_INCREMENT NOT NULL,
                `account_id` INT UNSIGNED NOT NULL,
                `name` VARCHAR(100) NOT NULL,
                `token_hash` VARCHAR(64) NOT NULL,
                `created_at` INT UNSIGNED NOT NULL,
                `last_used_at` INT UNSIGNED DEFAULT NULL,
                UNIQUE INDEX `UNIQ_account_api_token_hash` (`token_hash`),
                INDEX `IDX_account_api_token_account` (`account_id`),
                PRIMARY KEY (`id`),
                CONSTRAINT `FK_account_api_token_account` FOREIGN KEY (`account_id`)
                    REFERENCES `' . $this->DatabasePrefix . 'account` (`id`) ON DELETE CASCADE
            ) DEFAULT CHARACTER SET utf8 COLLATE utf8_unicode_ci ENGINE = InnoDB'
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE `' . $this->DatabasePrefix . 'account_api_token`');
        $this->addSql('DROP TABLE `' . $this->DatabasePrefix . 'account_two_factor`');
    }
}
