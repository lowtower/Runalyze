<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\DependencyInjection\Compiler;

use LogicException;
use ReflectionMethod;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

final class TranslationCodePathsPass implements CompilerPassInterface
{
    private const array COMMANDS = [
        'console.command.translation_extract',
        'console.command.translation_debug',
    ];

    private const array ADDITIONAL_PATHS = [
        '%kernel.project_dir%/inc',
        '%kernel.project_dir%/plugins',
        '%kernel.project_dir%/templates',
    ];

    /**
     * @throws LogicException if a translation command has no argument for code paths
     */
    public function process(ContainerBuilder $container): void
    {
        foreach (self::COMMANDS as $serviceId) {
            if (! $container->hasDefinition($serviceId)) {
                continue;
            }

            $definition = $container->getDefinition($serviceId);
            $argumentIndex = $this->findCodePathsArgument($definition);
            $paths = $definition->getArgument($argumentIndex);
            assert(is_array($paths));

            $definition->replaceArgument($argumentIndex, array_values(array_unique(array_merge($paths, self::ADDITIONAL_PATHS))));
        }
    }

    /**
     * @throws LogicException
     */
    private function findCodePathsArgument(Definition $definition): int
    {
        $class = (string) $definition->getClass();

        if (method_exists($class, '__construct')) {
            foreach (new ReflectionMethod($class, '__construct')->getParameters() as $parameter) {
                if ($parameter->getName() === 'codePaths') {
                    return $parameter->getPosition();
                }
            }
        }

        throw new LogicException(sprintf('"%s" has no constructor argument for code paths.', $class));
    }
}
