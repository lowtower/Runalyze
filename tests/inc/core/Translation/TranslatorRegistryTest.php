<?php

declare(strict_types=1);

namespace Runalyze\Tests\Translation;

use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Translation\LegacyTranslationScope;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Component\Finder\Finder;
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

    public function testModernProductionCodeDoesNotReferenceRegistry(): void
    {
        $root = dirname(__DIR__, 4);
        $files = new Finder()
            ->files()
            ->in([$root . '/src', $root . '/plugins'])
            ->name('*.php')
            ->contains('/\bTranslatorRegistry\b/');

        $this->assertSame([], array_keys(iterator_to_array($files)), 'Modern production code must use dependency injection instead of the legacy translator registry.');
    }

    public function testHasReturnsFalseWithoutRegistration(): void
    {
        TranslatorRegistry::reset();

        $this->assertFalse(TranslatorRegistry::has());
    }

    public function testTranslatorThrowsWithoutRegistration(): void
    {
        TranslatorRegistry::reset();

        $this->expectException(\LogicException::class);

        TranslatorRegistry::translator();
    }

    public function testResetReleasesRegisteredTranslatorAndAllowsNewRegistration(): void
    {
        $firstTranslator = new FakeTranslator();
        TranslatorRegistry::set($firstTranslator);

        TranslatorRegistry::reset();
        $this->assertFalse(TranslatorRegistry::has());

        $secondTranslator = new FakeTranslator();
        TranslatorRegistry::set($secondTranslator);

        $this->assertSame($secondTranslator, TranslatorRegistry::translator());
        $this->assertNotSame($firstTranslator, TranslatorRegistry::translator());
    }

    public function testScopedTranslatorIsReleasedWhenNoTranslatorWasPreviouslyRegistered(): void
    {
        TranslatorRegistry::reset();
        $translator = new FakeTranslator();
        $scope = new LegacyTranslationScope();

        $result = $scope->run(function () use ($translator): string {
            $this->assertSame($translator, TranslatorRegistry::translator());

            return 'rendered';
        }, $translator);

        $this->assertSame('rendered', $result);
        $this->assertFalse(TranslatorRegistry::has());
    }

    public function testSetRegistersTranslator(): void
    {
        $translator = new FakeTranslator();

        TranslatorRegistry::set($translator);

        $this->assertTrue(TranslatorRegistry::has());
        $this->assertSame($translator, TranslatorRegistry::translator());
    }
}
