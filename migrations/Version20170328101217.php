<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\LoggerInterface;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;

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
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceUnit::KilometerPerHour->value . ' WHERE `speed`="km/h"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceUnit::MilesPerHour->value . ' WHERE `speed`="mph"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceUnit::SecondsPerKilometer->value . ' WHERE `speed`="min/km"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceUnit::SecondsPerMile->value . ' WHERE `speed`="min/mi"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceUnit::MeterPerSecond->value . ' WHERE `speed`="m/s"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceUnit::SecondsPer100m->value . ' WHERE `speed`="min/100m"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceUnit::SecondsPer100y->value . ' WHERE `speed`="min/100y"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceUnit::SecondsPer500m->value . ' WHERE `speed`="min/500m"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceUnit::SecondsPer500y->value . ' WHERE `speed`="min/500y"');

        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`=' . PaceUnit::SecondsPerKilometer->value . ' WHERE `speed` NOT IN ("0","1","2","3","4","5","6","7","8")');
        $this->addSql('ALTER TABLE `' . $this->DatabasePrefix . 'sport` MODIFY `speed` tinyint unsigned NOT NULL DEFAULT 6');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `' . $this->DatabasePrefix . 'sport` MODIFY `speed` varchar(10) NOT NULL DEFAULT "min/km"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`="km/h" WHERE `speed`="' . PaceUnit::KilometerPerHour->value . '"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`="mph" WHERE `speed`="' . PaceUnit::MilesPerHour->value . '"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`="min/km" WHERE `speed`="' . PaceUnit::SecondsPerKilometer->value . '"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`="min/mi" WHERE `speed`="' . PaceUnit::SecondsPerMile->value . '"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`="m/s" WHERE `speed`="' . PaceUnit::MeterPerSecond->value . '"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`="min/100m" WHERE `speed`="' . PaceUnit::SecondsPer100m->value . '"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`="min/100y" WHERE `speed`="' . PaceUnit::SecondsPer100y->value . '"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`="min/500m" WHERE `speed`="' . PaceUnit::SecondsPer500m->value . '"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'sport` SET `speed`="min/500y" WHERE `speed`="' . PaceUnit::SecondsPer500y->value . '"');
    }
}
