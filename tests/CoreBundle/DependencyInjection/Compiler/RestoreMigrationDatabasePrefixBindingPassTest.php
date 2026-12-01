<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\DependencyInjection\Compiler;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Runalyze\Bundle\CoreBundle\DependencyInjection\Compiler\RestoreMigrationDatabasePrefixBindingPass;
use RuntimeException;
use Symfony\Component\DependencyInjection\Argument\BoundArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class RestoreMigrationDatabasePrefixBindingPassTest extends TestCase
{
    public function testUnrelatedServicesAreNotAutoloaded(): void
    {
        $container = new ContainerBuilder();
        $class = 'MissingOptionalDependency\\Visitor';
        $definition = $container->register('optional.service', $class);

        $autoload = static function (string $name) use ($class): void {
            if ($name === $class) {
                throw new RuntimeException('An unrelated service must not be autoloaded.');
            }
        };

        spl_autoload_register($autoload, true, true);

        try {
            new RestoreMigrationDatabasePrefixBindingPass()->process($container);
        } finally {
            spl_autoload_unregister($autoload);
        }

        $this->assertSame([], $definition->getBindings());
    }

    public function testRestoresPrefixBindingForTaggedMigrationsWithoutReplacingExistingBindings(): void
    {
        $container = new ContainerBuilder();
        $connectionBinding = new BoundArgument('existing-connection', false);
        $definition = $container->register('migration.with_prefix', MigrationWithPrefix::class)
            ->addTag('doctrine_migrations.migration')
            ->setBindings([
                Connection::class => $connectionBinding,
            ]);
        $withoutPrefix = $container->register('migration.without_prefix', MigrationWithoutPrefix::class)
            ->addTag('doctrine_migrations.migration');
        $untagged = $container->register('migration.untagged', MigrationWithPrefix::class);

        new RestoreMigrationDatabasePrefixBindingPass()->process($container);

        $bindings = $definition->getBindings();
        $this->assertSame($connectionBinding, $bindings[Connection::class]);
        $this->assertSame('%app.database_prefix%', $bindings['$DatabasePrefix']->getValues()[0]);
        $this->assertSame([], $withoutPrefix->getBindings());
        $this->assertSame([], $untagged->getBindings());
    }
}

final class MigrationWithPrefix extends AbstractMigration
{
    public function __construct(
        Connection $connection,
        LoggerInterface $logger,
        private readonly string $DatabasePrefix
    ) {
        parent::__construct($connection, $logger);
    }

    public function getDescription(): string
    {
        return $this->DatabasePrefix;
    }

    public function up(Schema $schema): void {}
}

final class MigrationWithoutPrefix extends AbstractMigration
{
    public function up(Schema $schema): void {}
}
