<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\DependencyInjection\Compiler;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\DependencyInjection\Compiler\TranslationCodePathsPass;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\Translation\Command\TranslationDebugCommand;
use Symfony\Component\Translation\Command\TranslationExtractCommand;

#[Group('default')]
final class TranslationCodePathsPassTest extends TestCase
{
    /**
     * @return iterable<string, array{string, class-string, int, int}>
     */
    public static function provideCommands(): iterable
    {
        yield 'extract' => ['console.command.translation_extract', TranslationExtractCommand::class, 7, 8];
        yield 'debug' => ['console.command.translation_debug', TranslationDebugCommand::class, 6, 7];
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('provideCommands')]
    public function testLegacyAndPluginDirectoriesAreAddedToTheCodePathsOnly(
        string $serviceId,
        string $class,
        int $translationPathsIndex,
        int $codePathsIndex
    ): void {
        $arguments = array_fill(0, 10, null);
        $arguments[$translationPathsIndex] = ['/translations'];
        $arguments[$codePathsIndex] = ['/src'];
        $container = new ContainerBuilder();
        $container->setDefinition($serviceId, new Definition($class, $arguments));

        new TranslationCodePathsPass()->process($container);

        $definition = $container->getDefinition($serviceId);
        $this->assertSame(['/translations'], $definition->getArgument($translationPathsIndex));
        $this->assertSame([
            '/src',
            '%kernel.project_dir%/inc',
            '%kernel.project_dir%/plugins',
            '%kernel.project_dir%/templates',
        ], $definition->getArgument($codePathsIndex));
    }

    public function testCommandWithoutCodePathsIsRejected(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition('console.command.translation_extract', new Definition(stdClass::class));

        $this->expectException(LogicException::class);

        new TranslationCodePathsPass()->process($container);
    }
}
