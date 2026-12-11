<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\LoggerInterface;

final class Version20261211180000 extends AbstractMigration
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
        return 'Record first administrator setup for fresh installations.';
    }

    public function up(Schema $schema): void
    {
        $installation = $schema->createTable($this->DatabasePrefix . 'installation');
        $installation->addColumn('id', Types::INTEGER);
        $installation->addColumn('pending', Types::BOOLEAN);
        $installation->setPrimaryKey(['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable($this->DatabasePrefix . 'installation');
    }
}
