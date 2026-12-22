<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Smoke;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\DependencyFactory;
use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;
use Runalyze\Migrations\Version20161224173160;
use Runalyze\Migrations\Version20170615090403;
use Runalyze\Migrations\Version20171104230424;
use Runalyze\Migrations\Version20171217215801;
use Runalyze\Migrations\Version20180113231353;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('requiresKernel')]
final class MigrationServiceSmokeTest extends KernelTestCase
{
    public function testHistoricalDataMigrationsCanBeCreatedByDoctrine(): void
    {
        $dependencyFactory = self::getContainer()->get('doctrine.migrations.dependency_factory');
        $this->assertInstanceOf(DependencyFactory::class, $dependencyFactory);
        $factory = $dependencyFactory->getMigrationFactory();

        $prefix = self::getContainer()->getParameter('app.database_prefix');

        foreach ([Version20161224173160::class, Version20170615090403::class, Version20171104230424::class] as $migrationClass) {
            $migration = $factory->createVersion($migrationClass);
            $this->assertInstanceOf($migrationClass, $migration);
            $this->assertSame($prefix, new ReflectionProperty($migrationClass, 'DatabasePrefix')->getValue($migration));
        }
    }

    public function testHistoricalNoOpDownMethodsDoNotQueueSql(): void
    {
        $dependencyFactory = self::getContainer()->get('doctrine.migrations.dependency_factory');
        $this->assertInstanceOf(DependencyFactory::class, $dependencyFactory);
        $factory = $dependencyFactory->getMigrationFactory();

        $privacyMigration = $factory->createVersion(Version20171217215801::class);
        $powerMigration = $factory->createVersion(Version20180113231353::class);

        $privacyMigration->down(new Schema());
        $powerMigration->down(new Schema());

        $this->assertSame([], $privacyMigration->getSql());
        $this->assertSame([], $powerMigration->getSql());
    }
}
