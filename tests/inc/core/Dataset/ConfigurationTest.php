<?php

declare(strict_types=1);

namespace Runalyze\Dataset;

use PDO;

#[\PHPUnit\Framework\Attributes\Group('requiresSqlite')]
final class ConfigurationTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var \PDO
     */
    protected $PDO;

    /**
     * @var \Runalyze\Dataset\Configuration
     */
    protected $Configuration;

    protected function setUp(): void
    {
        $this->PDO = new PDO('sqlite::memory:');
        $this->PDO->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->PDO->exec('CREATE TEMP TABLE `' . PREFIX . 'dataset` ( `accountid` INTEGER, `keyid` INTEGER, `position` INTEGER, `active` INTEGER, `style` VARCHAR(10), `privacy` INTEGER )');
        $this->PDO->exec('INSERT INTO `' . PREFIX . 'dataset` VALUES(0, 1, 7, 1, "", 0)');
        $this->PDO->exec('INSERT INTO `' . PREFIX . 'dataset` VALUES(0, 2, 2, 1, "test", 1)');
        $this->PDO->exec('INSERT INTO `' . PREFIX . 'dataset` VALUES(0, 3, 9, 0, "", 0)');
        $this->PDO->exec('INSERT INTO `' . PREFIX . 'dataset` VALUES(1, 4, 3, 1, "", 0)');

        $this->Configuration = new Configuration($this->PDO, 0);
    }

    protected function tearDown(): void
    {
        $this->PDO->exec('DROP TABLE `' . PREFIX . 'dataset`');
    }

    public function testEmptiness(): void
    {
        $this->assertFalse($this->Configuration->isEmpty());

        $empty = new Configuration($this->PDO, 2, false);
        $this->assertTrue($empty->isEmpty());
        $this->assertSame([], $empty->allKeys());
        $this->assertSame([], $empty->activeKeys());
    }

    public function testSharedConfigurationHidesPrivateKeys(): void
    {
        $shared = new Configuration($this->PDO, 0, isShared: true);

        $this->assertSame([2], $shared->activeKeys());
    }

    public function testInvalidKeyForPrivacy(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->Configuration->getPrivacy(5);
    }

    public function testFallbackToDefault(): void
    {
        $this->assertFalse(new Configuration($this->PDO, 42)->isEmpty());
    }

    public function testExistance(): void
    {
        $this->assertFalse($this->Configuration->exists(0));
        $this->assertTrue($this->Configuration->exists(1));
        $this->assertTrue($this->Configuration->exists(2));
        $this->assertTrue($this->Configuration->exists(3));
        $this->assertFalse($this->Configuration->exists(4));
        $this->assertFalse($this->Configuration->exists(5));
    }

    public function testInvalidKeyForActive(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->Configuration->isActive(5);
    }

    public function testInvalidKeyForStyle(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->Configuration->getStyle(5);
    }

    public function testAllKeys(): void
    {
        $this->assertEquals(
            [2, 1, 3],
            $this->Configuration->allKeys()
        );
    }

    public function testActiveKeys(): void
    {
        $this->assertEquals(
            [2, 1],
            $this->Configuration->activeKeys()
        );
    }

    public function testKeySpecificMethods(): void
    {
        $this->assertEquals(true, $this->Configuration->isActive(1));
        $this->assertEquals(true, $this->Configuration->isActive(2));
        $this->assertEquals(false, $this->Configuration->isActive(3));

        $this->assertEquals('', $this->Configuration->getStyle(1));
        $this->assertEquals('test', $this->Configuration->getStyle(2));
        $this->assertEquals('', $this->Configuration->getStyle(3));

        $this->assertEquals(0, $this->Configuration->getPrivacy(1));
        $this->assertEquals(1, $this->Configuration->getPrivacy(2));
    }
}
