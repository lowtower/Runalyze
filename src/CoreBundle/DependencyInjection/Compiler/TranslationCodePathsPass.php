<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class TranslationCodePathsPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        $additionalPaths = [
            '%kernel.project_dir%/inc',
            '%kernel.project_dir%/plugins',
            '%kernel.project_dir%/templates',
        ];

        foreach ([
            'console.command.translation_extract' => 7,
            'console.command.translation_debug' => 6,
        ] as $serviceId => $argumentIndex) {
            if (! $container->hasDefinition($serviceId)) {
                continue;
            }

            $definition = $container->getDefinition($serviceId);
            $paths = $definition->getArgument($argumentIndex);
            assert(is_array($paths));

            $definition->replaceArgument($argumentIndex, array_values(array_unique(array_merge($paths, $additionalPaths))));
        }
    }
}
