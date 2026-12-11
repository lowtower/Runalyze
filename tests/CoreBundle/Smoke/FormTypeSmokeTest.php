<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Smoke;

use PHPUnit\Framework\Attributes\Group;
use ReflectionClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Form\Extension\DependencyInjection\DependencyInjectionExtension;
use Symfony\Component\Form\FormExtensionInterface;
use Symfony\Component\Form\FormRegistryInterface;
use Symfony\Component\Form\FormTypeInterface;

#[Group('requiresKernel')]
final class FormTypeSmokeTest extends KernelTestCase
{
    public function testAllConcreteFormTypesAreRegisteredInTheContainer(): void
    {
        self::bootKernel();

        $registry = self::getContainer()->get(FormRegistryInterface::class);
        $this->assertInstanceOf(FormRegistryInterface::class, $registry);

        $extension = array_find(
            $registry->getExtensions(),
            static fn (FormExtensionInterface $extension): bool => $extension instanceof DependencyInjectionExtension
        );
        $this->assertInstanceOf(DependencyInjectionExtension::class, $extension);

        $files = new Finder()
            ->files()
            ->in(__DIR__ . '/../../../src/CoreBundle/Form')
            ->name('*.php');

        $count = 0;

        foreach ($files as $file) {
            $class = 'Runalyze\\Bundle\\CoreBundle\\Form\\' . str_replace(DIRECTORY_SEPARATOR, '\\', substr($file->getRelativePathname(), 0, -4));

            if (! is_subclass_of($class, FormTypeInterface::class) || new ReflectionClass($class)->isAbstract()) {
                continue;
            }

            $this->assertTrue($extension->hasType($class), $class);
            $type = $extension->getType($class);
            $this->assertInstanceOf($class, $type);
            $this->assertSame($type, $registry->getType($class)->getInnerType(), $class);
            $this->assertNotSame('', $type->getBlockPrefix(), $class);

            ++$count;
        }

        $this->assertGreaterThan(0, $count);
    }
}
