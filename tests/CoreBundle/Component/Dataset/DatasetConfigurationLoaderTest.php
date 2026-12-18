<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Dataset;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfigurationLoader;
use Runalyze\Dataset\Keys;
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
            [1, Keys::DISTANCE, 3, 1, 'color: red', 0],
            [1, Keys::DURATION, 1, 1, '', 1],
            [1, Keys::PACE, 2, 0, '', 1],
            [2, Keys::TITLE, 1, 1, '', 1],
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
        $this->assertTrue($configuration->exists(Keys::DURATION));
        $this->assertTrue($configuration->exists(Keys::PACE));
        $this->assertTrue($configuration->exists(Keys::DISTANCE));
        $this->assertFalse($configuration->exists(Keys::TITLE));
        $this->assertFalse($configuration->exists(-1));
        $this->assertTrue($configuration->isActive(Keys::DURATION));
        $this->assertTrue($configuration->isActive(Keys::DISTANCE));
        $this->assertFalse($configuration->isActive(Keys::PACE));
        $this->assertSame('', $configuration->getStyle(Keys::DURATION));
        $this->assertSame('', $configuration->getStyle(Keys::PACE));
        $this->assertSame(1, $configuration->getPrivacy(Keys::DURATION));
        $this->assertSame(1, $configuration->getPrivacy(Keys::PACE));
        $this->assertSame([Keys::DURATION, Keys::PACE, Keys::DISTANCE], $configuration->allKeys());
        $this->assertSame([Keys::DURATION, Keys::DISTANCE], $configuration->activeKeys());
        $this->assertSame('color: red', $configuration->getStyle(Keys::DISTANCE));
        $this->assertSame(0, $configuration->getPrivacy(Keys::DISTANCE));
        $this->assertSame([Keys::DURATION], $this->loader->load(1, isShared: true)->activeKeys());
        $this->assertSame([Keys::TITLE], $this->loader->load(2)->allKeys());

        $configuration->activateAllKeys();
        $this->assertSame($configuration->allKeys(), $configuration->activeKeys());
        $this->assertTrue($configuration->isActive(Keys::PACE));
        $configuration->deactivateAllKeys();
        $this->assertFalse($configuration->isActive(Keys::PACE));
    }

    public function testUnknownKeyCannotBeReadForPrivacy(): void
    {
        $configuration = $this->loader->load(1);

        $this->expectException(InvalidArgumentException::class);
        $configuration->getPrivacy(Keys::TITLE);
    }

    public function testUnknownKeyCannotBeReadForActiveState(): void
    {
        $configuration = $this->loader->load(1);

        $this->expectException(InvalidArgumentException::class);
        $configuration->isActive(Keys::TITLE);
    }

    public function testUnknownKeyCannotBeReadForStyle(): void
    {
        $configuration = $this->loader->load(1);

        $this->expectException(InvalidArgumentException::class);
        $configuration->getStyle(Keys::TITLE);
    }

    public function testMissingConfigurationUsesDefaultsOnlyWhenRequested(): void
    {
        $configuration = $this->loader->load(3);
        $this->assertTrue($configuration->isDefault());
        $this->assertFalse($configuration->isEmpty());
        $this->assertContains(Keys::DURATION, $configuration->activeKeys());
        $this->assertContains(Keys::VO2MAX_VALUE, $configuration->allKeys());

        $empty = $this->loader->load(3, false);
        $this->assertFalse($empty->isDefault());
        $this->assertTrue($empty->isEmpty());
        $this->assertSame([], $empty->allKeys());
        $this->assertSame([], $empty->activeKeys());
    }
}
