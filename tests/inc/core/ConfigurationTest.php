<?php

declare(strict_types=1);

namespace Runalyze;

use DB;
use PDO;
use PDOStatement;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
final class ConfigurationTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var \PDO
     */
    protected $PDO;

    protected function setUp(): void
    {
        $this->PDO = DB::getInstance();
        $this->PDO->exec('DELETE FROM `' . PREFIX . 'conf`');
    }

    protected function tearDown(): void
    {
        $this->PDO->exec('DELETE FROM `' . PREFIX . 'conf`');
    }

    public function testThatResettingRequiresAccountId(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Configuration::loadAll(null);
        Configuration::resetConfiguration();
    }

    public function testInvalidAccountId(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Configuration::resetConfiguration('foo');
    }

    public function testReadOnlyConfigurationLoadsValuesWithoutChangingStoredSettings(): void
    {
        $insert = $this->PDO->prepare('INSERT INTO `' . PREFIX . 'conf` (`accountid`, `category`, `key`, `value`) VALUES (1, "data", ?, ?)');
        $insert->execute(['HF_MAX', '182']);
        $insert->execute(['OLD_DATA_SETTING', '1']);

        $settings = $this->PDO->prepare('SELECT `key`, `value` FROM `' . PREFIX . 'conf` WHERE `accountid` = 1 AND `category` = "data" ORDER BY `key`');
        try {
            Configuration::loadAll(1, readOnly: true);

            $this->assertSame(182, Configuration::Data()->HRmax());
            Configuration::Data()->updateHRmax(190);

            $this->assertSame([
                'HF_MAX' => '182',
                'OLD_DATA_SETTING' => '1',
            ], $this->readSettings($settings));

            Configuration::loadAll(1);
            Configuration::Data()->updateHRmax(191);

            $rows = $this->readSettings($settings);
            $this->assertSame('191', $rows['HF_MAX']);
            $this->assertArrayHasKey('HF_REST', $rows);
            $this->assertArrayNotHasKey('OLD_DATA_SETTING', $rows);
        } finally {
            Configuration::loadAll(null);
        }
    }

    /**
     * @return array<string, string>
     * @phpstan-impure
     */
    private function readSettings(PDOStatement $settings): array
    {
        $settings->execute();

        return $settings->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function testResetConfiguration(): void
    {
        Configuration::loadAll(0);
        Configuration::loadAll(1);

        $this->PDO->exec('UPDATE `' . PREFIX . 'conf` SET `value`="12345" WHERE `key`="PLZ" AND `accountid`=0');
        $this->PDO->exec('UPDATE `' . PREFIX . 'conf` SET `value`="42" WHERE `key`="VO2MAX_FORM" AND `accountid`=0');
        $this->PDO->exec('UPDATE `' . PREFIX . 'conf` SET `value`="56789" WHERE `key`="PLZ" AND `accountid`=1');

        Configuration::loadAll(0);

        $this->assertEquals('12345', Configuration::ActivityForm()->weatherLocation());
        $this->assertEquals('42', Configuration::Data()->vo2maxShape());

        Configuration::resetConfiguration(0);
        Configuration::loadAll(0);

        $this->assertSame('', Configuration::ActivityForm()->weatherLocation());
        $this->assertEquals('42', Configuration::Data()->vo2maxShape());

        Configuration::loadAll(1);

        $this->assertEquals('56789', Configuration::ActivityForm()->weatherLocation());
    }
}
