<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * DoctrineBundle has no option for this ORM setting, which is required by ORM 4.
 *
 * @see https://github.com/doctrine/orm/pull/12780
 */
final class SchemaEditorApiPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition('doctrine.orm.default_configuration')) {
            $container->getDefinition('doctrine.orm.default_configuration')
                ->addMethodCall('setUseSchemaEditorApi', [true]);
        }
    }
}
