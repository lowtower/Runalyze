<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\LoggerInterface;

final class Version20270101170000 extends AbstractMigration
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
        return 'Remove the best efforts without grade adjusted times. The database cleanup calculates them again.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DELETE FROM `' . $this->DatabasePrefix . 'best_effort`');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM `' . $this->DatabasePrefix . 'best_effort` WHERE `type` = ?', ['adjusted']);
    }
}
