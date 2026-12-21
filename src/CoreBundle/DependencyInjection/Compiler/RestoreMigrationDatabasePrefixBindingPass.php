<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\DependencyInjection\Compiler;

use Doctrine\Migrations\AbstractMigration;
use ReflectionClass;
use ReflectionMethod;
use ReflectionParameter;
use Symfony\Component\DependencyInjection\Argument\BoundArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class RestoreMigrationDatabasePrefixBindingPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        foreach ($container->findTaggedServiceIds('doctrine_migrations.migration') as $id => $attributes) {
            $definition = $container->getDefinition($id);
            $class = $definition->getClass();

            if ($class === null || ! is_a($class, AbstractMigration::class, true)) {
                continue;
            }

            if (! $this->constructorDeclaresDatabasePrefix($class)) {
                continue;
            }

            $definition->setBindings($definition->getBindings() + [
                '$DatabasePrefix' => new BoundArgument('%app.database_prefix%', false),
            ]);
        }
    }

    /**
     * @param class-string $class
     */
    private function constructorDeclaresDatabasePrefix(string $class): bool
    {
        $constructor = new ReflectionClass($class)->getConstructor();

        if (! $constructor instanceof ReflectionMethod) {
            return false;
        }

        return array_any($constructor->getParameters(), fn (ReflectionParameter $parameter): bool => $parameter->getName() === 'DatabasePrefix');
    }
}
