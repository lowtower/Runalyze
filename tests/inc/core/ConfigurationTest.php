<?php

declare(strict_types=1);

namespace Runalyze;

use DB;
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
}
