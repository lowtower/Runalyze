<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\LoggerInterface;

final class Version20261228230000 extends AbstractMigration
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
        return 'Delete the setting for the axis of the laps chart, which does not exist anymore.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DELETE FROM `' . $this->DatabasePrefix . "conf` WHERE `category` = 'activity-view' AND `key` = 'TRAINING_PLOT_SPLITS_ZERO'");
    }

    public function down(Schema $schema): void
    {
        // Previous versions use their default value if the setting is missing.
    }
}
