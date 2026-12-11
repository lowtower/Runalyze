<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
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

    public function isTransactional(): bool
    {
        // MariaDB implicitly commits table DDL.
        return false;
    }

    public function up(Schema $schema): void
    {
        $installation = Table::editor()
            ->setQuotedName($this->DatabasePrefix . 'installation')
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setNotNull(true)->create(),
                Column::editor()->setUnquotedName('pending')->setTypeName(Types::BOOLEAN)->setNotNull(true)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setOptions([
                'engine' => 'InnoDB',
            ])
            ->create();

        foreach ($this->platform->getCreateTableSQL($installation) as $sql) {
            $this->addSql($sql);
        }
    }

    public function down(Schema $schema): void
    {
        $tableName = $this->connection->quoteSingleIdentifier($this->DatabasePrefix . 'installation');
        $this->addSql($this->platform->getDropTableSQL($tableName));
    }
}
