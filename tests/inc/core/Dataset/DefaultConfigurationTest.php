<?php

declare(strict_types=1);

namespace Runalyze\Dataset;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class DefaultConfigurationTest extends TestCase
{
    public function testDefaultConfigurationIsRecognizedAsDefault(): void
    {
        $configuration = new DefaultConfiguration(new FakeTranslator());

        $this->assertTrue($configuration->isDefault());
    }

    public function testThatAllKeysFromEnumAppearInDefaultConfiguration(): void
    {
        $allKeys = new DefaultConfiguration(new FakeTranslator())->allKeys();

        foreach (Keys::getEnum() as $key) {
            $this->assertContains($key, $allKeys, 'Key ' . $key . ' is missing in default dataset config.');
        }
    }

    public function testThatAllKeysFromDefaultConfigurationAreValid(): void
    {
        $DefaultConfiguration = new DefaultConfiguration(new FakeTranslator());

        foreach ($DefaultConfiguration->allKeys() as $key) {
            $this->assertTrue(Keys::isValidValue($key), 'Key ' . $key . ' is invalid.');
        }
    }
}
