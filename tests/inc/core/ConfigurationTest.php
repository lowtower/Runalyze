<?php

declare(strict_types=1);

namespace Runalyze;

use DB;
use InvalidArgumentException;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use Runalyze\Tests\Fake\FakeTranslator;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
final class ConfigurationTest extends TestCase
{
    private PDO $pdo;

    private FakeTranslator $translator;

    protected function setUp(): void
    {
        $this->pdo = DB::getInstance();
        $this->translator = new FakeTranslator();
        $this->pdo->exec('DELETE FROM `' . PREFIX . 'conf`');
    }

    protected function tearDown(): void
    {
        $this->pdo->exec('DELETE FROM `' . PREFIX . 'conf`');
        Configuration::loadAll($this->translator, null);
    }

    public function testThatResettingRequiresAccountId(): void
    {
        Configuration::loadAll($this->translator, null);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Configuration does not know any accountid.');
        Configuration::resetConfiguration($this->translator);
    }

    public function testInvalidAccountId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Invalid accountid: foo');
        Configuration::resetConfiguration($this->translator, 'foo');
    }

    public function testReadOnlyConfigurationLoadsValuesWithoutChangingStoredSettings(): void
    {
        $insert = $this->pdo->prepare('INSERT INTO `' . PREFIX . 'conf` (`accountid`, `category`, `key`, `value`) VALUES (1, "data", ?, ?)');
        $insert->execute(['HF_MAX', '182']);
        $insert->execute(['OLD_DATA_SETTING', '1']);

        $settings = $this->pdo->prepare('SELECT `key`, `value` FROM `' . PREFIX . 'conf` WHERE `accountid` = 1 AND `category` = "data" ORDER BY `key`');
        try {
            Configuration::loadAll($this->translator, 1, true);

            $this->assertSame(182, Configuration::Data($this->translator)->HRmax());
            Configuration::Data($this->translator)->updateHRmax(190);

            $this->assertSame([
                'HF_MAX' => '182',
                'OLD_DATA_SETTING' => '1',
            ], $this->readSettings($settings));

            Configuration::loadAll($this->translator, 1);
            Configuration::Data($this->translator)->updateHRmax(191);

            $rows = $this->readSettings($settings);
            $this->assertSame('191', $rows['HF_MAX']);
            $this->assertArrayHasKey('HF_REST', $rows);
            $this->assertArrayNotHasKey('OLD_DATA_SETTING', $rows);
        } finally {
            Configuration::loadAll($this->translator, null);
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
        Configuration::loadAll($this->translator, 0);
        Configuration::loadAll($this->translator, 1);

        $this->pdo->exec('UPDATE `' . PREFIX . 'conf` SET `value`="12345" WHERE `key`="PLZ" AND `accountid`=0');
        $this->pdo->exec('UPDATE `' . PREFIX . 'conf` SET `value`="42" WHERE `key`="VO2MAX_FORM" AND `accountid`=0');
        $this->pdo->exec('UPDATE `' . PREFIX . 'conf` SET `value`="56789" WHERE `key`="PLZ" AND `accountid`=1');

        Configuration::loadAll($this->translator, 0);

        $this->assertSame('12345', Configuration::ActivityForm($this->translator)->weatherLocation());
        $this->assertEqualsWithDelta(42.0, Configuration::Data($this->translator)->vo2maxShape(), PHP_FLOAT_EPSILON);

        Configuration::resetConfiguration($this->translator, 0);

        $this->assertSame('', Configuration::ActivityForm($this->translator)->weatherLocation());
        $this->assertEqualsWithDelta(42.0, Configuration::Data($this->translator)->vo2maxShape(), PHP_FLOAT_EPSILON);

        Configuration::loadAll($this->translator, 0);

        $this->assertSame('', Configuration::ActivityForm($this->translator)->weatherLocation());
        $this->assertEqualsWithDelta(42.0, Configuration::Data($this->translator)->vo2maxShape(), PHP_FLOAT_EPSILON);

        Configuration::loadAll($this->translator, 1);

        $this->assertSame('56789', Configuration::ActivityForm($this->translator)->weatherLocation());
    }

    public function testResetConfigurationForCurrentAccount(): void
    {
        Configuration::loadAll($this->translator, 0);

        $this->pdo->exec('UPDATE `' . PREFIX . 'conf` SET `value`="12345" WHERE `key`="PLZ" AND `accountid`=0');
        Configuration::loadAll($this->translator, 0);

        $this->assertSame('12345', Configuration::ActivityForm($this->translator)->weatherLocation());

        $settings = $this->pdo->prepare('SELECT `key`, `value` FROM `' . PREFIX . 'conf` WHERE `accountid` = 0 AND `category` = "activity-form" AND `key` = "PLZ"');
        $this->assertSame('12345', $this->readSettings($settings)['PLZ']);

        Configuration::resetConfiguration($this->translator);

        $this->assertSame('', Configuration::ActivityForm($this->translator)->weatherLocation());
        $this->assertSame('', $this->readSettings($settings)['PLZ']);

        Configuration::loadAll($this->translator, 0);

        $this->assertSame('', Configuration::ActivityForm($this->translator)->weatherLocation());
        $this->assertSame('', $this->readSettings($settings)['PLZ']);
    }

    public function testResetConfigurationForDifferentAccountPreservesCurrentAccount(): void
    {
        Configuration::loadAll($this->translator, 0);
        Configuration::loadAll($this->translator, 1);

        $this->pdo->exec('UPDATE `' . PREFIX . 'conf` SET `value`="12345" WHERE `key`="PLZ" AND `accountid`=0');
        $this->pdo->exec('UPDATE `' . PREFIX . 'conf` SET `value`="56789" WHERE `key`="PLZ" AND `accountid`=1');

        Configuration::loadAll($this->translator, 1);
        $currentConfiguration = Configuration::ActivityForm($this->translator);

        Configuration::resetConfiguration($this->translator, 0);

        $this->assertSame($currentConfiguration, Configuration::ActivityForm($this->translator));
        $this->assertSame('56789', Configuration::ActivityForm($this->translator)->weatherLocation());

        Configuration::loadAll($this->translator, 0);

        $this->assertSame('', Configuration::ActivityForm($this->translator)->weatherLocation());
    }

    public function testResetConfigurationPreservesReadOnlyLoading(): void
    {
        Configuration::loadAll($this->translator, 0);
        $this->pdo->exec('UPDATE `' . PREFIX . 'conf` SET `value`="12345" WHERE `key`="PLZ" AND `accountid`=0');
        $this->pdo->exec('UPDATE `' . PREFIX . 'conf` SET `value`="182" WHERE `key`="HF_MAX" AND `accountid`=0');

        Configuration::loadAll($this->translator, 0, true);

        Configuration::resetConfiguration($this->translator, '0');

        $this->assertSame('', Configuration::ActivityForm($this->translator)->weatherLocation());
        $this->assertSame(182, Configuration::Data($this->translator)->HRmax());

        Configuration::Data($this->translator)->updateHRmax(190);

        $settings = $this->pdo->prepare('SELECT `key`, `value` FROM `' . PREFIX . 'conf` WHERE `accountid` = 0 AND `key` IN ("PLZ", "HF_MAX")');
        $this->assertSame(['HF_MAX' => '182'], $this->readSettings($settings));
    }
}
