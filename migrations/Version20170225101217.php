<?php

declare(strict_types=1);

namespace Runalyze\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

class Version20170225101217 extends AbstractMigration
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
        $this->addSql('DELETE FROM `' . $this->DatabasePrefix . 'plugin_conf` WHERE `config`="show_trainingpaces" OR `config`="show_jd_intensity" OR `config`="model-jd" OR `config`="model-cpp" OR `config`="model-steffny" OR `config`="model-cameron"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'plugin_conf` SET `config`="show_vo2max" WHERE `config`="show_vdot"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'plugin_conf` SET `value`="vo2max" WHERE `config`="model" AND `value`="jd"');

        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'conf` SET `category`="vo2max" WHERE `category`="vdot"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'conf` SET `key`=REPLACE(`key`, "VDOT_", "VO2MAX_") WHERE SUBSTR(`key`, 1, 5) = "VDOT_"');

        $this->addSql('DELETE FROM `' . $this->DatabasePrefix . 'dataset` WHERE `keyid`=18');

        $this->addSql('ALTER TABLE `' . $this->DatabasePrefix . 'training` DROP `jd_intensity`, CHANGE `vdot` `vo2max` DECIMAL(5,2) UNSIGNED NULL DEFAULT NULL, CHANGE `vdot_by_time` `vo2max_by_time` DECIMAL(5,2) UNSIGNED NULL DEFAULT NULL, CHANGE `vdot_with_elevation` `vo2max_with_elevation` DECIMAL(5,2) UNSIGNED NULL DEFAULT NULL, CHANGE `use_vdot` `use_vo2max` TINYINT(1) UNSIGNED NOT NULL DEFAULT "1", CHANGE `fit_vdot_estimate` `fit_vo2max_estimate` DECIMAL(4,2) UNSIGNED NULL DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'plugin_conf` SET `config`="show_vdot" WHERE `config`="show_vo2max"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'plugin_conf` SET `value`="jd" WHERE `config`="model" AND `value`="vo2max"');

        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'conf` SET `category`="vdot" WHERE `category`="vo2max"');
        $this->addSql('UPDATE `' . $this->DatabasePrefix . 'conf` SET `key`=REPLACE(`key`, "VO2MAX_", "VDOT_") WHERE SUBSTR(`key`, 1, 7) = "VO2MAX_"');

        $this->addSql('ALTER TABLE `' . $this->DatabasePrefix . 'training` ADD `jd_intensity` SMALLINT(4) UNSIGNED DEFAULT NULL, CHANGE `vo2max` `vdot` DECIMAL(5,2) UNSIGNED NULL DEFAULT NULL, CHANGE `vo2max_by_time` `vdot_by_time` DECIMAL(5,2) UNSIGNED NULL DEFAULT NULL, CHANGE `vo2max_with_elevation` `vdot_with_elevation` DECIMAL(5,2) UNSIGNED NULL DEFAULT NULL, CHANGE `use_vo2max` `use_vdot` TINYINT(1) UNSIGNED NOT NULL DEFAULT "1", CHANGE `fit_vo2max_estimate` `fit_vdot_estimate` DECIMAL(4,2) UNSIGNED NULL DEFAULT NULL');
    }
}
