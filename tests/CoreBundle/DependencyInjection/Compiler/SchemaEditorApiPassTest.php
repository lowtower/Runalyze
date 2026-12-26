<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\DependencyInjection\Compiler;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\DependencyInjection\Compiler\SchemaEditorApiPass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

#[Group('requiresKernel')]
final class SchemaEditorApiPassTest extends KernelTestCase
{
    public function testEntityManagerUsesTheSchemaEditorApi(): void
    {
        $configuration = self::getContainer()->get(EntityManagerInterface::class)->getConfiguration();

        $this->assertTrue($configuration->getUseSchemaEditorApi());
    }

    public function testSchemaEditorApiIsEnabledInTheOrmConfiguration(): void
    {
        $container = new ContainerBuilder();
        $configuration = $container->register('doctrine.orm.default_configuration');

        new SchemaEditorApiPass()->process($container);

        $this->assertSame([['setUseSchemaEditorApi', [true]]], $configuration->getMethodCalls());
    }

    public function testContainerWithoutDoctrineIsNotChanged(): void
    {
        $container = new ContainerBuilder();
        $serviceIds = $container->getServiceIds();

        new SchemaEditorApiPass()->process($container);

        $this->assertSame($serviceIds, $container->getServiceIds());
    }
}
