<?php

declare(strict_types=1);

namespace Runalyze\Tests\Translation;

use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class TranslatorRegistryTest extends \PHPUnit\Framework\TestCase
{
    protected ?TranslatorInterface $originalTranslator = null;

    protected function setUp(): void
    {
        $registry = new \ReflectionClass(TranslatorRegistry::class);
        $property = $registry->getProperty('translator');
        $this->originalTranslator = $property->getValue();
    }

    protected function tearDown(): void
    {
        $registry = new \ReflectionClass(TranslatorRegistry::class);
        $property = $registry->getProperty('translator');
        $property->setValue(null, $this->originalTranslator);
    }

    public function testHasReturnsFalseWithoutRegistration(): void
    {
        $registry = new \ReflectionClass(TranslatorRegistry::class);
        $property = $registry->getProperty('translator');
        $property->setValue(null, null);

        $this->assertFalse(TranslatorRegistry::has());
    }

    public function testTranslatorThrowsWithoutRegistration(): void
    {
        $registry = new \ReflectionClass(TranslatorRegistry::class);
        $property = $registry->getProperty('translator');
        $property->setValue(null, null);

        $this->expectException(\LogicException::class);

        TranslatorRegistry::translator();
    }

    public function testSetRegistersTranslator(): void
    {
        $translator = new FakeTranslator();

        TranslatorRegistry::set($translator);

        $this->assertTrue(TranslatorRegistry::has());
        $this->assertSame($translator, TranslatorRegistry::translator());
    }
}
