<?php

declare(strict_types=1);

namespace Runalyze;

use DB;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use Runalyze\Tests\Fake\FakeTranslator;
use RuntimeException;
use Symfony\Contracts\Translation\TranslatorInterface;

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

    public function testResetDiscardsCachedAccountValuesAndRebuildsTranslatedCategories(): void
    {
        $insert = $this->pdo->prepare('INSERT INTO `' . PREFIX . 'conf` (`accountid`, `category`, `key`, `value`) VALUES (1, "data", ?, ?)');
        $insert->execute(['HF_MAX', '182']);

        $firstTranslator = $this->createStub(TranslatorInterface::class);
        $firstTranslator->method('trans')->willReturnCallback(static fn (string $id): string => 'first-' . $id);

        $secondTranslator = $this->createStub(TranslatorInterface::class);
        $secondTranslator->method('trans')->willReturnCallback(static fn (string $id): string => 'second-' . $id);

        Configuration::loadAll($firstTranslator, 1, true);
        $firstData = Configuration::Data($firstTranslator);
        $firstGeneral = Configuration::General($firstTranslator);
        $this->assertSame(182, $firstData->HRmax());
        $this->assertSame('first-Monday', $firstGeneral->weekStart()->valueAsLongString());

        $firstData->updateHRmax(190);
        $this->assertSame($firstData, Configuration::Data($firstTranslator));
        $this->assertSame(190, Configuration::Data($firstTranslator)->HRmax());

        Configuration::reset();
        $secondData = Configuration::Data($secondTranslator);
        $secondGeneral = Configuration::General($secondTranslator);
        $this->assertNotSame($firstData, $secondData);
        $this->assertNotSame($firstGeneral, $secondGeneral);
        $this->assertSame(200, $secondData->HRmax());
        $this->assertSame('second-Monday', $secondGeneral->weekStart()->valueAsLongString());

        $secondData->updateHRmax(195);
        Configuration::loadAll($secondTranslator, 1, true);
        $this->assertSame(182, Configuration::Data($secondTranslator)->HRmax());
        $this->assertSame('second-Monday', Configuration::General($secondTranslator)->weekStart()->valueAsLongString());
    }

    public function testFailedInitializationDiscardsPreviousAndPartiallyLoadedConfiguration(): void
    {
        $insert = $this->pdo->prepare('INSERT INTO `' . PREFIX . 'conf` (`accountid`, `category`, `key`, `value`) VALUES (1, "data", ?, ?)');
        $insert->execute(['HF_MAX', '182']);

        Configuration::loadAll($this->translator, 1, true);
        $previousData = Configuration::Data($this->translator);
        $this->assertSame(182, $previousData->HRmax());

        $failingTranslator = $this->createStub(TranslatorInterface::class);
        $failingTranslator->method('trans')->willThrowException(new RuntimeException('Translation failed'));

        try {
            Configuration::loadAll($failingTranslator, 1, true);
            $this->fail('Configuration initialization should have failed.');
        } catch (RuntimeException $runtimeException) {
            $this->assertSame('Translation failed', $runtimeException->getMessage());
        }

        $currentData = Configuration::Data($this->translator);
        $this->assertNotSame($previousData, $currentData);
        $this->assertSame(200, $currentData->HRmax());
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
