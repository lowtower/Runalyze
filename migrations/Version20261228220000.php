<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\LoggerInterface;

final class Version20261228220000 extends AbstractMigration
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
        return 'Delete the setting for scrolling tables of an activity, which does not exist anymore.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DELETE FROM `' . $this->DatabasePrefix . "conf` WHERE `category` = 'activity-view' AND `key` = 'SHOW_SECTIONS_FULLHEIGHT'");
    }

    public function down(Schema $schema): void
    {
        // Previous versions use their default value if the setting is missing.
    }
}
