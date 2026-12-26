<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Dataset;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfigurationLoader;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetKey;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('requiresSqlite')]
final class DatasetConfigurationLoaderTest extends TestCase
{
    private Connection $connection;

    private DatasetConfigurationLoader $loader;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $this->connection->executeStatement('CREATE TABLE custom_dataset (accountid INTEGER, keyid INTEGER, position INTEGER, active INTEGER, style TEXT, privacy INTEGER)');
        foreach ([
            [1, DatasetKey::Distance->value, 3, 1, 'color: red', 0],
            [1, DatasetKey::Duration->value, 1, 1, '', 1],
            [1, DatasetKey::Pace->value, 2, 0, '', 1],
            [2, DatasetKey::Title->value, 1, 1, '', 1],
        ] as $row) {
            $this->connection->executeStatement('INSERT INTO custom_dataset VALUES (?, ?, ?, ?, ?, ?)', $row);
        }

        $this->loader = new DatasetConfigurationLoader($this->connection, new FakeTranslator(), 'custom_');
    }

    protected function tearDown(): void
    {
        $this->connection->close();
    }

    public function testAccountConfigurationPreservesOrderAndVisibility(): void
    {
        $configuration = $this->loader->load(1);

        $this->assertFalse($configuration->isEmpty());
        $this->assertFalse($configuration->isDefault());
        $this->assertTrue($configuration->exists(DatasetKey::Duration));
        $this->assertTrue($configuration->exists(DatasetKey::Pace));
        $this->assertTrue($configuration->exists(DatasetKey::Distance));
        $this->assertFalse($configuration->exists(DatasetKey::Title));
        $this->assertTrue($configuration->isActive(DatasetKey::Duration));
        $this->assertTrue($configuration->isActive(DatasetKey::Distance));
        $this->assertFalse($configuration->isActive(DatasetKey::Pace));
        $this->assertSame('', $configuration->getStyle(DatasetKey::Duration));
        $this->assertSame('', $configuration->getStyle(DatasetKey::Pace));
        $this->assertSame(1, $configuration->data()[DatasetKey::Duration->value]['privacy']);
        $this->assertSame(1, $configuration->data()[DatasetKey::Pace->value]['privacy']);
        $this->assertSame([DatasetKey::Duration, DatasetKey::Pace, DatasetKey::Distance], $configuration->allKeys());
        $this->assertSame([DatasetKey::Duration, DatasetKey::Distance], $configuration->activeKeys());
        $this->assertSame('color: red', $configuration->getStyle(DatasetKey::Distance));
        $this->assertSame(0, $configuration->data()[DatasetKey::Distance->value]['privacy']);
        $this->assertSame([DatasetKey::Duration], $this->loader->load(1, isShared: true)->activeKeys());
        $this->assertSame([DatasetKey::Title], $this->loader->load(2)->allKeys());

        $configuration->activateAllKeys();
        $this->assertSame($configuration->allKeys(), $configuration->activeKeys());
        $this->assertTrue($configuration->isActive(DatasetKey::Pace));
        $configuration->deactivateAllKeys();
        $this->assertFalse($configuration->isActive(DatasetKey::Pace));
    }

    public function testUnknownKeyCannotBeReadForActiveState(): void
    {
        $configuration = $this->loader->load(1);

        $this->expectException(InvalidArgumentException::class);
        $configuration->isActive(DatasetKey::Title);
    }

    public function testUnknownKeyCannotBeReadForStyle(): void
    {
        $configuration = $this->loader->load(1);

        $this->expectException(InvalidArgumentException::class);
        $configuration->getStyle(DatasetKey::Title);
    }

    public function testMissingConfigurationUsesDefaultsOnlyWhenRequested(): void
    {
        $configuration = $this->loader->load(3);
        $this->assertTrue($configuration->isDefault());
        $this->assertFalse($configuration->isEmpty());
        $this->assertContains(DatasetKey::Duration, $configuration->activeKeys());
        $this->assertContains(DatasetKey::VO2maxValue, $configuration->allKeys());

        $empty = $this->loader->load(3, false);
        $this->assertFalse($empty->isDefault());
        $this->assertTrue($empty->isEmpty());
        $this->assertSame([], $empty->allKeys());
        $this->assertSame([], $empty->activeKeys());
    }
}
