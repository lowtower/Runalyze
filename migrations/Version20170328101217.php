<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

class Version20170328101217 extends AbstractMigration
{
    public function __construct(
        Connection $connection,
        LoggerInterface $logger,
        private readonly string $DatabasePrefix
    ) {
        parent::__construct($connection, $logger);
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceEnum::KILOMETER_PER_HOUR . ' WHERE `speed`="km/h"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceEnum::MILES_PER_HOUR . ' WHERE `speed`="mph"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceEnum::SECONDS_PER_KILOMETER . ' WHERE `speed`="min/km"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceEnum::SECONDS_PER_MILE . ' WHERE `speed`="min/mi"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceEnum::METER_PER_SECOND . ' WHERE `speed`="m/s"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceEnum::SECONDS_PER_100M . ' WHERE `speed`="min/100m"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceEnum::SECONDS_PER_100Y . ' WHERE `speed`="min/100y"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceEnum::SECONDS_PER_500M . ' WHERE `speed`="min/500m"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceEnum::SECONDS_PER_500Y . ' WHERE `speed`="min/500y"');

        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceEnum::SECONDS_PER_KILOMETER . ' WHERE `speed` NOT IN ("0","1","2","3","4","5","6","7","8")');
        $this->addSql('ALTER TABLE `' . $this->DatabasePrefix . 'sport` MODIFY `speed` tinyint unsigned NOT NULL DEFAULT 6');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `' . $this->DatabasePrefix . 'sport` MODIFY `speed` varchar(10) NOT NULL DEFAULT "min/km"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`="km/h" WHERE `speed`="' . PaceEnum::KILOMETER_PER_HOUR . '"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`="mph" WHERE `speed`="' . PaceEnum::MILES_PER_HOUR . '"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`="min/km" WHERE `speed`="' . PaceEnum::SECONDS_PER_KILOMETER . '"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`="min/mi" WHERE `speed`="' . PaceEnum::SECONDS_PER_MILE . '"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`="m/s" WHERE `speed`="' . PaceEnum::METER_PER_SECOND . '"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`="min/100m" WHERE `speed`="' . PaceEnum::SECONDS_PER_100M . '"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`="min/100y" WHERE `speed`="' . PaceEnum::SECONDS_PER_100Y . '"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`="min/500m" WHERE `speed`="' . PaceEnum::SECONDS_PER_500M . '"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`="min/500y" WHERE `speed`="' . PaceEnum::SECONDS_PER_500Y . '"');
    }
}
